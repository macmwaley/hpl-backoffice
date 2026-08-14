<?php

namespace Tests\Feature\Console;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportWooCommerceProductsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * array_merge, not array_replace_recursive — 'categories'/'brands' are
     * lists, and a recursive merge can't express "replace this list with
     * an empty one" (merging against [] is a no-op, leaving the default
     * list in place). 'prices' is the one key that genuinely needs a
     * partial merge, so it's handled explicitly, one level deep.
     */
    private function apiProduct(array $overrides = []): array
    {
        $defaults = [
            'name' => 'Test Product',
            'sku' => 'TP-1',
            'prices' => [
                'price' => '500000',
                'currency_minor_unit' => 2,
                'price_range' => null,
            ],
            'categories' => [['name' => 'Test Category']],
            'brands' => [],
        ];

        $prices = array_merge($defaults['prices'], $overrides['prices'] ?? []);
        unset($overrides['prices']);

        return array_merge($defaults, $overrides, ['prices' => $prices]);
    }

    public function test_imports_a_product_with_a_taxonomy_brand_and_converts_the_minor_unit_price(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'Samsung 55" Smart TV',
                    'sku' => 'UA55X',
                    'prices' => ['price' => '7500000'],
                    'categories' => [['name' => 'TVs']],
                    'brands' => [['name' => 'SAMSUNG']],
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce')->assertSuccessful();

        $product = Product::where('model', 'UA55X')->sole();
        $this->assertSame('Samsung 55" Smart TV', $product->name);
        $this->assertSame('Samsung', $product->brand);
        $this->assertSame('TVs', $product->category);
        $this->assertSame('75000.00', $product->unit_price);
        $this->assertFalse($product->is_service);
        $this->assertTrue($product->active);
        $this->assertSame('csv_import', $product->source);
    }

    public function test_infers_brand_from_name_prefix_when_no_taxonomy_brand_is_present(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'TCL Water Dispenser TY-LWDR107T',
                    'sku' => 'TY-LWDR107T',
                    'categories' => [['name' => 'Water Dispensers']],
                    'brands' => [],
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce');

        $this->assertSame('TCL', Product::where('model', 'TY-LWDR107T')->value('brand'));
    }

    public function test_infers_brand_from_category_when_the_name_has_no_prefix_match(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'Top Mount Refrigerator 247L Pebble Grey',
                    'sku' => 'RTN247ECPG',
                    'categories' => [['name' => 'SCL Refrigerators'], ['name' => 'SCL Top Mount Refrigerators']],
                    'brands' => [],
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce');

        $product = Product::where('model', 'RTN247ECPG')->sole();
        $this->assertSame('SCL', $product->brand);
        // Multiple categories: the longer (more specific) name wins.
        $this->assertSame('SCL Top Mount Refrigerators', $product->category);
    }

    public function test_leaves_brand_blank_when_genuinely_unclear(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'USB-A to C Cable 1.5m',
                    'sku' => 'USBC-15',
                    'categories' => [['name' => 'Accessories']],
                    'brands' => [],
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce');

        $this->assertNull(Product::where('model', 'USBC-15')->value('brand'));
    }

    public function test_falls_back_to_a_coarse_category_bucket_when_there_are_no_categories_at_all(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'Midea 12 Cups Digital Drip Coffee Maker',
                    'sku' => 'MCM-12',
                    'categories' => [],
                    'brands' => [['name' => 'MIDEA']],
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce');

        $this->assertSame('Small Domestic Appliances', Product::where('model', 'MCM-12')->value('category'));
    }

    public function test_decodes_html_entities_in_the_name(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'Microwave Oven Solo 23L &#8211; Black',
                    'sku' => 'MW-BLK',
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce');

        $this->assertSame('Microwave Oven Solo 23L – Black', Product::where('model', 'MW-BLK')->value('name'));
    }

    /** The exact bug class this command must avoid: a phone sold with size/color options has no single real price. */
    public function test_skips_a_variant_price_range_product_without_guessing_a_price(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'Samsung Galaxy S99',
                    'sku' => 'S99',
                    'prices' => [
                        'price' => '10000000',
                        'price_range' => ['min_amount' => '10000000', 'max_amount' => '12000000'],
                    ],
                    'brands' => [['name' => 'SAMSUNG']],
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce')
            ->expectsOutputToContain('Samsung Galaxy S99')
            ->assertSuccessful();

        $this->assertSame(0, Product::where('model', 'S99')->count());
    }

    public function test_skips_a_product_with_no_valid_price(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct([
                    'name' => 'Discontinued Dishwasher',
                    'sku' => 'DW-OLD',
                    'prices' => ['price' => '0'],
                ]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce');

        $this->assertSame(0, Product::where('model', 'DW-OLD')->count());
    }

    public function test_is_idempotent_matching_by_sku_on_rerun(): void
    {
        // Two distinct responses in order — Http::fakeSequence() rather
        // than calling Http::fake() twice, which isn't guaranteed to
        // replace an already-registered fake mid-test.
        Http::fakeSequence('*wp-json/wc/store/v1/products*')
            ->push([
                $this->apiProduct(['name' => 'Repeatable Product', 'sku' => 'REPEAT-1', 'prices' => ['price' => '100000']]),
            ], 200, ['X-WP-TotalPages' => '1'])
            ->push([
                // Price changed on the source site between runs — update, not duplicate.
                $this->apiProduct(['name' => 'Repeatable Product', 'sku' => 'REPEAT-1', 'prices' => ['price' => '150000']]),
            ], 200, ['X-WP-TotalPages' => '1']);

        $this->artisan('products:import-woocommerce');
        $this->assertSame(1, Product::where('model', 'REPEAT-1')->count());

        $this->artisan('products:import-woocommerce');

        $this->assertSame(1, Product::where('model', 'REPEAT-1')->count());
        $this->assertSame('1500.00', Product::where('model', 'REPEAT-1')->value('unit_price'));
    }

    public function test_matches_by_name_when_the_source_has_no_sku(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct(['name' => 'No SKU Product', 'sku' => null]),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce');
        $this->artisan('products:import-woocommerce');

        $this->assertSame(1, Product::where('name', 'No SKU Product')->count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response([
                $this->apiProduct(['name' => 'Should Not Persist', 'sku' => 'DRY-1']),
            ], 200, ['X-WP-TotalPages' => '1']),
        ]);

        $this->artisan('products:import-woocommerce', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Product::count());
    }

    // --- HTML fallback -------------------------------------------------------

    private function htmlFixture(): string
    {
        // Mirrors the real shop page's WoodMart-theme markup (confirmed
        // against a live fetch before writing the parser): plain price,
        // sale pair, and variant range, one of each.
        return <<<'HTML'
        <html><body>
        <div class="wd-product">
            <div class="product-element-bottom">
                <h3 class="wd-entities-title"><a href="#">Plain Price Kettle SK-1</a></h3>
                <div class="wd-product-cats"><a href="#" rel="tag">Kettles</a></div>
                <div class="wrap-price"><span class="price"><span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">KSh</span>&nbsp;2,500.00</bdi></span></span></div>
                <div class="wd-product-detail wd-product-sku"><span class="wd-label">SKU:</span><span class="wd-sku">SK-1</span></div>
            </div>
        </div>
        <div class="wd-product">
            <div class="product-element-bottom">
                <h3 class="wd-entities-title"><a href="#">Sale Pair Iron SI-2</a></h3>
                <div class="wd-product-cats"><a href="#" rel="tag">Iron Boxes</a></div>
                <div class="wrap-price"><span class="price"><del><span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">KSh</span>&nbsp;9,495.00</bdi></span></del> <ins><span class="woocommerce-Price-amount amount"><bdi><span class="woocommerce-Price-currencySymbol">KSh</span>&nbsp;6,995.00</bdi></span></ins></span></div>
                <div class="wd-product-detail wd-product-sku"><span class="wd-label">SKU:</span><span class="wd-sku">SI-2</span></div>
            </div>
        </div>
        <div class="wd-product">
            <div class="product-element-bottom">
                <h3 class="wd-entities-title"><a href="#">Variant Range Phone SP-3</a></h3>
                <div class="wd-product-cats"><a href="#" rel="tag">Mobile Phones</a></div>
                <div class="wrap-price"><span class="price"><span class="woocommerce-Price-amount amount">KSh&nbsp;239,900.00</span> <span>&ndash;</span> <span class="woocommerce-Price-amount amount">KSh&nbsp;318,900.00</span></span></div>
                <div class="wd-product-detail wd-product-sku"><span class="wd-label">SKU:</span><span class="wd-sku">SP-3</span></div>
            </div>
        </div>
        </body></html>
        HTML;
    }

    public function test_falls_back_to_html_scraping_when_the_api_is_unavailable(): void
    {
        Http::fake([
            '*wp-json/wc/store/v1/products*' => Http::response('Not Found', 404),
            '*/shop/*' => Http::response($this->htmlFixture(), 200),
        ]);

        $this->artisan('products:import-woocommerce')->assertSuccessful();

        $plain = Product::where('model', 'SK-1')->sole();
        $this->assertSame('Plain Price Kettle SK-1', $plain->name);
        $this->assertSame('2500.00', $plain->unit_price);
        $this->assertSame('Kettles', $plain->category);

        // Sale pair: current (post-sale) price, not the struck-through original.
        $this->assertSame('6995.00', Product::where('model', 'SI-2')->value('unit_price'));

        // Variant range: skipped entirely, same as the API path.
        $this->assertSame(0, Product::where('model', 'SP-3')->count());
    }
}
