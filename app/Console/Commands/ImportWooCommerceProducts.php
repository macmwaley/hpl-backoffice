<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Masterminds\HTML5;
use Throwable;

/**
 * Deployment prep: seeds the Product Catalogue from HPL's own live
 * WooCommerce shop, since there's no separate wholesale price list — the
 * client confirmed the website's listed prices are what to use as-is.
 *
 * Two data sources, tried in order (per-run, not per-product — whichever
 * responds for page 1 is used for the whole run):
 *   1. The WooCommerce Store API (usually public/unauthenticated on a live
 *      site) — clean structured JSON, so this is always tried first.
 *   2. A best-effort HTML scrape of the shop page, for a site where the
 *      Store API route is disabled/blocked. Built against this store's
 *      actual WoodMart-theme markup (wd-entities-title/wd-product-cats/
 *      wd-product-sku/.price), not guessed from the general WooCommerce
 *      pattern — verified against a real fetched page before writing this,
 *      not assumed.
 *
 * Idempotent by design, since this is meant to be re-run (e.g. once the
 * Samsung store at samsungbrandstore.co.ke is added as a second source):
 * products are matched by SKU (model) when the source has one, by exact
 * name otherwise, and existing rows are updated rather than duplicated.
 *
 * Variant-priced products (phones/tablets sold with "Select options" —
 * WooCommerce's own price_range reports these as a genuine min/max spread,
 * not a single price) are deliberately skipped, not imported with a
 * guessed price — flagged in the summary for manual review instead, per
 * the explicit instruction not to guess a single unit_price for them.
 */
class ImportWooCommerceProducts extends Command
{
    protected $signature = 'products:import-woocommerce
        {--base-url=https://housewifesparadise.com : Store base URL, no trailing slash}
        {--per-page=100 : Products per Store API page}
        {--dry-run : Report what would happen without writing to the database}';

    protected $description = 'Import the product catalogue from a live WooCommerce store (Store API first, HTML shop-page scrape as a fallback)';

    /**
     * Brands with no dedicated WooCommerce "brand" taxonomy term on this
     * site (confirmed by inspecting the live product data, not assumed) —
     * these are only ever recoverable from the product name/category text.
     * Canonical casing here is what gets written to the catalogue.
     *
     * @var list<string>
     */
    private const KNOWN_BRANDS = ['Samsung', 'LG', 'SCL', 'Midea', 'Sencor', 'Tefal', 'TCL', 'Berklays', 'Moulinex', 'Krups'];

    /**
     * Coarse fallback buckets, only reached when a product has zero
     * categories at all — the site's own category labels are used directly
     * otherwise, since they're already far more specific than this list.
     *
     * @var array<string, list<string>>
     */
    private const CATEGORY_BUCKETS = [
        'TVs' => ['tv', 'television'],
        'Refrigerators & Freezers' => ['fridge', 'refrigerator', 'freezer'],
        'Washing Machines' => ['washing machine', 'washer', 'dryer'],
        'Mobile Phones' => ['phone', 'galaxy', 'smartphone', 'tablet'],
        'Audio' => ['speaker', 'soundbar', 'sound bar', 'earbud', 'headphone'],
        'Monitors' => ['monitor'],
        'Small Domestic Appliances' => ['blender', 'kettle', 'iron', 'coffee', 'fryer', 'toaster', 'grinder', 'juicer', 'mixer', 'microwave', 'cooker'],
    ];

    private int $imported = 0;

    private int $updated = 0;

    private int $skippedVariants = 0;

    private int $parseFailures = 0;

    /** @var list<string> */
    private array $variantNames = [];

    /** @var list<string> */
    private array $failureNotes = [];

    public function handle(): void
    {
        $baseUrl = rtrim((string) $this->option('base-url'), '/');
        $dryRun = (bool) $this->option('dry-run');

        $this->info("Fetching products from {$baseUrl}…");

        $products = $this->fetchViaStoreApi($baseUrl);

        if ($products === null) {
            $this->warn('Store API unavailable on page 1 — falling back to the HTML shop-page scrape.');
            $products = $this->fetchViaHtmlScrape($baseUrl);
        }

        if ($products === null) {
            $this->error('Both the Store API and the HTML fallback failed — nothing to import.');

            return;
        }

        $this->info('Fetched '.count($products).' product records. Mapping and '.($dryRun ? 'previewing' : 'importing').'…');

        foreach ($products as $product) {
            $this->importOne($product, $dryRun);
        }

        $this->printSummary($dryRun);
    }

    /**
     * null means "the API itself isn't usable" (triggers the HTML
     * fallback) — not the same as an empty catalogue, which returns [].
     *
     * @return list<array{name: string, sku: ?string, price: ?float, is_variant_range: bool, categories: list<string>, brand_taxonomy: ?string}>|null
     */
    private function fetchViaStoreApi(string $baseUrl): ?array
    {
        $perPage = (int) $this->option('per-page');
        $normalized = [];
        $page = 1;
        $totalPages = 1;

        try {
            do {
                $response = Http::timeout(30)
                    ->withHeaders(['User-Agent' => 'HPL-Backoffice-Import/1.0'])
                    ->get("{$baseUrl}/wp-json/wc/store/v1/products", [
                        'per_page' => $perPage,
                        'page' => $page,
                    ]);

                if (! $response->successful() || ! is_array($response->json())) {
                    return $page === 1 ? null : $normalized;
                }

                $batch = $response->json();

                foreach ($batch as $raw) {
                    $normalized[] = $this->normalizeApiProduct($raw);
                }

                $totalPages = (int) ($response->header('X-WP-TotalPages') ?: 1);
                $page++;
            } while ($page <= max($totalPages, 1) && count($batch) > 0);
        } catch (Throwable $e) {
            $this->warn("Store API request failed: {$e->getMessage()}");

            return $page > 1 ? $normalized : null;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array{name: string, sku: ?string, price: ?float, is_variant_range: bool, categories: list<string>, brand_taxonomy: ?string}
     */
    private function normalizeApiProduct(array $p): array
    {
        $prices = $p['prices'] ?? [];
        $minorUnit = (int) ($prices['currency_minor_unit'] ?? 2);
        $rawPrice = $prices['price'] ?? null;
        $price = ($rawPrice !== null && $rawPrice !== '') ? ((float) $rawPrice) / (10 ** $minorUnit) : null;

        $range = $prices['price_range'] ?? null;
        $isVariantRange = $range !== null && ($range['min_amount'] ?? null) !== ($range['max_amount'] ?? null);

        return [
            // The Store API returns title/category/brand text HTML-entity-
            // encoded (e.g. "&#8211;" for an en dash) even though this is a
            // JSON endpoint — decode before it ever reaches the catalogue.
            'name' => $this->decodeEntities((string) ($p['name'] ?? '')),
            'sku' => trim((string) ($p['sku'] ?? '')) ?: null,
            'price' => $price,
            'is_variant_range' => $isVariantRange,
            'categories' => array_map(fn ($c) => $this->decodeEntities((string) $c['name']), $p['categories'] ?? []),
            'brand_taxonomy' => ! empty($p['brands']) ? $this->decodeEntities((string) $p['brands'][0]['name']) : null,
        ];
    }

    /**
     * @return list<array{name: string, sku: ?string, price: ?float, is_variant_range: bool, categories: list<string>, brand_taxonomy: ?string}>|null
     */
    private function fetchViaHtmlScrape(string $baseUrl): ?array
    {
        try {
            $response = Http::timeout(60)
                ->withHeaders(['User-Agent' => 'HPL-Backoffice-Import/1.0'])
                ->get("{$baseUrl}/shop/", ['per_page' => 500]);
        } catch (Throwable $e) {
            $this->error("HTML fallback request failed: {$e->getMessage()}");

            return null;
        }

        if (! $response->successful()) {
            $this->error("HTML fallback returned HTTP {$response->status()}.");

            return null;
        }

        $dom = (new HTML5)->parse($response->body());
        $xpath = new \DOMXPath($dom);

        // Each product card's data (title/category/price/SKU) sits inside
        // a "product-element-bottom" block on this store's theme.
        //
        // Masterminds\HTML5::parse() returns a DOM in the XHTML namespace
        // (confirmed by inspecting the parsed output, not assumed) — a
        // plain element-name query like //div silently matches nothing
        // against a namespaced document, so every element test below goes
        // through local-name() instead of a bare tag name.
        $nodes = $xpath->query('//*[local-name()="div" and '.$this->xpathHasClass('product-element-bottom').']');

        $normalized = [];
        foreach ($nodes as $node) {
            $item = $this->parseHtmlProductNode($xpath, $node);
            if ($item !== null) {
                $normalized[] = $item;
            }
        }

        return $normalized;
    }

    /**
     * @return array{name: string, sku: ?string, price: ?float, is_variant_range: bool, categories: list<string>, brand_taxonomy: ?string}|null
     */
    private function parseHtmlProductNode(\DOMXPath $xpath, \DOMNode $node): ?array
    {
        $titleQuery = './/*[local-name()="h3" and '.$this->xpathHasClass('wd-entities-title').']/*[local-name()="a"]';
        $titleNode = $xpath->query($titleQuery, $node)->item(0);
        $name = $titleNode ? trim($titleNode->textContent) : '';

        if ($name === '') {
            return null;
        }

        $categoriesQuery = './/*[local-name()="div" and '.$this->xpathHasClass('wd-product-cats').']//*[local-name()="a"]';
        $categories = [];
        foreach ($xpath->query($categoriesQuery, $node) as $c) {
            $categories[] = trim($c->textContent);
        }

        $skuQuery = './/*[local-name()="div" and '.$this->xpathHasClass('wd-product-sku').']//*[local-name()="span" and '.$this->xpathHasClass('wd-sku').']';
        $skuNode = $xpath->query($skuQuery, $node)->item(0);

        $priceQuery = './/*[local-name()="span" and '.$this->xpathHasClass('price').']';
        $priceNode = $xpath->query($priceQuery, $node)->item(0);
        [$price, $isVariantRange] = $this->parseHtmlPrice($xpath, $priceNode);

        return [
            'name' => $name,
            'sku' => $skuNode ? (trim($skuNode->textContent) ?: null) : null,
            'price' => $price,
            'is_variant_range' => $isVariantRange,
            'categories' => $categories,
            // The shop grid doesn't expose a brand taxonomy value — name/
            // category inference is the only source in the HTML path.
            'brand_taxonomy' => null,
        ];
    }

    /**
     * @return array{0: ?float, 1: bool}
     */
    private function parseHtmlPrice(\DOMXPath $xpath, ?\DOMNode $priceNode): array
    {
        if ($priceNode === null) {
            return [null, false];
        }

        // Sale pair: "Original price was: KSh X. Current price is: KSh Y."
        // — <del> holds X, <ins> holds Y. Use Y, the current price.
        $insNode = $xpath->query('.//*[local-name()="ins"]', $priceNode)->item(0);
        if ($insNode !== null) {
            $amountQuery = './/*[local-name()="span" and '.$this->xpathHasClass('woocommerce-Price-amount').']';
            $amount = $xpath->query($amountQuery, $insNode)->item(0);

            return [$this->parseMoneyText($amount?->textContent), false];
        }

        $amountsQuery = './/*[local-name()="span" and '.$this->xpathHasClass('woocommerce-Price-amount').']';
        $amounts = $xpath->query($amountsQuery, $priceNode);

        // Two bare amounts with no <ins>/<del> between them is WooCommerce's
        // "KSh X – KSh Y" variant range display, not a sale.
        if ($amounts->length >= 2) {
            return [null, true];
        }

        if ($amounts->length === 1) {
            return [$this->parseMoneyText($amounts->item(0)->textContent), false];
        }

        return [null, false];
    }

    /**
     * XPath fragment for "@class contains this exact class token", padding
     * both sides with spaces so e.g. "price" doesn't also match a
     * "sale-price" element.
     */
    private function xpathHasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
    }

    private function decodeEntities(string $text): string
    {
        return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5));
    }

    private function parseMoneyText(?string $text): ?float
    {
        if ($text === null) {
            return null;
        }

        $digits = preg_replace('/[^0-9.]/', '', $text);

        return ($digits === null || $digits === '') ? null : (float) $digits;
    }

    /**
     * @param  array{name: string, sku: ?string, price: ?float, is_variant_range: bool, categories: list<string>, brand_taxonomy: ?string}  $product
     */
    private function importOne(array $product, bool $dryRun): void
    {
        if ($product['name'] === '') {
            $this->parseFailures++;
            $this->failureNotes[] = 'Unnamed product record skipped (no title found)';

            return;
        }

        if ($product['is_variant_range']) {
            $this->skippedVariants++;
            $this->variantNames[] = $product['name'];

            return;
        }

        if ($product['price'] === null || $product['price'] <= 0) {
            $this->parseFailures++;
            $this->failureNotes[] = "{$product['name']} — no valid single price found";

            return;
        }

        $attributes = [
            'name' => $product['name'],
            'brand' => $this->resolveBrand($product),
            'model' => $product['sku'],
            'category' => $this->resolveCategory($product),
            'unit_price' => round($product['price'], 2),
            'is_service' => false,
            'active' => true,
            'source' => 'csv_import',
        ];

        $matchOn = $product['sku'] !== null
            ? ['model' => $product['sku']]
            : ['name' => $product['name']];

        if ($dryRun) {
            Product::where($matchOn)->exists() ? $this->updated++ : $this->imported++;

            return;
        }

        $existed = Product::where($matchOn)->exists();
        Product::updateOrCreate($matchOn, $attributes);
        $existed ? $this->updated++ : $this->imported++;
    }

    /**
     * @param  array{name: string, categories: list<string>, brand_taxonomy: ?string}  $product
     */
    private function resolveBrand(array $product): ?string
    {
        if ($product['brand_taxonomy'] !== null) {
            return $this->canonicalBrand($product['brand_taxonomy']) ?? trim($product['brand_taxonomy']);
        }

        $name = Str::lower($product['name']);
        foreach (self::KNOWN_BRANDS as $brand) {
            if (Str::startsWith($name, Str::lower($brand))) {
                return $brand;
            }
        }

        foreach ($product['categories'] as $category) {
            $categoryLower = Str::lower($category);
            foreach (self::KNOWN_BRANDS as $brand) {
                if (Str::contains($categoryLower, Str::lower($brand))) {
                    return $brand;
                }
            }
        }

        // Genuinely unclear — left blank rather than guessed, per the spec.
        return null;
    }

    private function canonicalBrand(string $raw): ?string
    {
        $raw = trim($raw);

        foreach (self::KNOWN_BRANDS as $brand) {
            if (strcasecmp($raw, $brand) === 0) {
                return $brand;
            }
        }

        return null;
    }

    /**
     * @param  array{name: string, categories: list<string>}  $product
     */
    private function resolveCategory(array $product): string
    {
        $categories = array_values(array_filter(
            $product['categories'],
            fn ($c) => trim($c) !== ''
        ));

        if ($categories === []) {
            return $this->coarseCategoryBucket($product['name']);
        }

        if (count($categories) === 1) {
            return $categories[0];
        }

        // Multiple categories on this store are consistently a general
        // term plus a more specific one nested under it (e.g. "SCL
        // Refrigerators" + "SCL Top Mount Refrigerators") — the longer
        // name is reliably the more specific one, confirmed by sampling
        // every multi-category product before picking this heuristic.
        usort($categories, fn ($a, $b) => strlen($b) <=> strlen($a));

        return $categories[0];
    }

    private function coarseCategoryBucket(string $name): string
    {
        $lower = Str::lower($name);

        foreach (self::CATEGORY_BUCKETS as $bucket => $keywords) {
            foreach ($keywords as $keyword) {
                if (Str::contains($lower, $keyword)) {
                    return $bucket;
                }
            }
        }

        return 'Home Appliances';
    }

    private function printSummary(bool $dryRun): void
    {
        $this->newLine();
        $this->info($dryRun ? 'DRY RUN — nothing was written to the database.' : 'Import complete.');

        $this->table(
            ['Result', 'Count'],
            [
                ['Imported (new)', $this->imported],
                ['Updated (existing)', $this->updated],
                ['Skipped — variant price range', $this->skippedVariants],
                ['Skipped — parse failure', $this->parseFailures],
            ]
        );

        if ($this->variantNames !== []) {
            $this->newLine();
            $this->warn('Variant-range products skipped — needs manual review, no single unit_price to import:');
            foreach ($this->variantNames as $name) {
                $this->line("  - {$name}");
            }
        }

        if ($this->failureNotes !== []) {
            $this->newLine();
            $this->warn('Parse failures:');
            foreach ($this->failureNotes as $note) {
                $this->line("  - {$note}");
            }
        }
    }
}
