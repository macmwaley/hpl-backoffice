<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    /*
     * Layout/column structure matches docs/refs/QUOTE-GM18011685_CBK
     * (letterhead, TO:/C/O box, line-item table, Paybill/Account, Prepared
     * By/Date, Terms) as closely as dompdf's table-based layout allows.
     * Two things from the reference are deliberately NOT reproduced:
     *   - The circular ink stamp: that's a physical stamp applied by hand
     *     after printing, evidence of a manual step — not data the system
     *     should generate.
     *   - The IMAGE column: Product has no image/photo field in the schema
     *     yet, so there's nothing to render there. Flagged as a gap, not
     *     silently faked with a placeholder.
     * Colors and the logo are approximations — no brand asset file (exact
     * red hex, the actual logo graphic, font) was available; the real logo
     * image should replace the text-based one below once supplied.
     */
    body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1a1a1a; }
    table { border-collapse: collapse; }
    .full { width: 100%; }
    .label { font-weight: bold; }
    .right { text-align: right; }
    .center { text-align: center; }
    .top { vertical-align: top; }
    .mt { margin-top: 10px; }

    .logo-text { font-size: 20px; font-weight: bold; font-style: italic; }
    .logo-sub { display: inline-block; background: #E2231A; color: #fff; font-size: 8px; padding: 2px 5px; margin-top: 2px; }
    .company-name { font-size: 20px; font-weight: bold; }

    .banner { background: #E2231A; color: #fff; text-align: center; font-size: 15px; font-weight: bold; padding: 8px; }
    .number-row { background: #F6DCDC; padding: 4px 8px; }

    .info-box td { background: #F6DCDC; border: 1px solid #b98f8f; padding: 4px 6px; }

    .items th { background: #E2231A; color: #fff; padding: 4px; font-size: 8px; border: 1px solid #fff; }
    .items td { border: 1px solid #ccc; padding: 4px; font-size: 9px; }
    .items .total-row td { background: #E2231A; color: #fff; font-weight: bold; border: 1px solid #E2231A; }

    .vat-exempt-badge { color: #B45309; font-weight: bold; font-size: 11px; }
</style>
</head>
<body>

<table class="full">
    <tr>
        <td class="top" style="width: 55%;">
            <div class="logo-text">Housewife's Paradise</div>
            <div class="logo-sub">APPLIANCES | ELECTRONICS</div>
            <p><span class="label">Address:</span> {{ $quotation->branch->address }}</p>
        </td>
        <td class="top right" style="width: 45%;">
            <div class="company-name">{{ config('company.name') }}</div>
        </td>
    </tr>
</table>

<table class="full mt">
    <tr>
        <td class="top" style="width: 55%;">
            <p><span class="label">PHONE:</span> {{ $quotation->branch->phone }}</p>
            <p><span class="label">VAT No:</span> {{ config('company.vat_no') }}</p>
            <p><span class="label">PIN No.</span> {{ config('company.pin_no') }}</p>
        </td>
        <td class="top" style="width: 45%;">
            <table class="full">
                <tr><td class="banner">SALES QUOTATION</td></tr>
                <tr><td class="number-row right"><span class="label">NUMBER</span> {{ $quotation->doc_number }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table class="info-box mt" style="width: 60%;">
    <tr><td><span class="label">TO:</span> {{ $quotation->client->name }}</td></tr>
    <tr><td><span class="label">C/O</span></td></tr>
    <tr><td><span class="label">Number:</span> {{ $quotation->client->phone }}</td></tr>
    <tr><td><span class="label">Email</span> {{ $quotation->client->email }}</td></tr>
    <tr><td><span class="label">PIN:</span> {{ $quotation->client->pin }}</td></tr>
</table>

<p class="mt">Thank you for your inquiry dated: {{ $quotation->quote_date->format('F j, Y') }}</p>
<p>We are pleased to quote you the following:</p>

@if ($quotation->is_vat_exempt)
    <p class="vat-exempt-badge">VAT EXEMPT</p>
@endif

<table class="items full mt">
    <thead>
        <tr>
            <th>ITEM</th>
            <th>MODEL</th>
            <th>DESCRIPTION</th>
            <th>UNIT PRICE<br>(-VAT)</th>
            <th>AMOUNT<br>-VAT</th>
            <th>VAT</th>
            <th>UNIT PRICE<br>(INCL. VAT)</th>
            <th>QTTY</th>
            <th>AMOUNT</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $i => $line)
            <tr>
                <td class="center">{{ $i + 1 }}</td>
                <td>{{ $line['model'] }}</td>
                <td>{{ $line['description'] }}</td>
                <td class="right">{{ number_format($line['ex_vat_unit'], 2) }}</td>
                <td class="right">{{ number_format($line['line_total_excl_vat'], 2) }}</td>
                <td class="right">{{ number_format($line['vat_amount_unit'], 2) }}</td>
                <td class="right">{{ number_format($line['unit_price_incl_vat'], 2) }}</td>
                <td class="center">{{ $line['quantity'] }}</td>
                <td class="right">{{ number_format($line['line_total_incl_vat'], 2) }}</td>
            </tr>
        @endforeach
        <tr class="total-row">
            <td colspan="8" class="center">TOTAL</td>
            <td class="right">{{ number_format($totals['grand_total_incl_vat'], 2) }}</td>
        </tr>
    </tbody>
</table>

<table class="full mt">
    <tr>
        <td class="top" style="width: 60%;">
            <p>We will be happy to supply any further information you may need and trust that you call on us to fill your order, which will receive our prompt and careful attention.</p>
        </td>
        <td class="top" style="width: 40%;">
            <p><span class="label">PAYBILL:</span> {{ $quotation->branch->paybill }}</p>
            <p><span class="label">ACCOUNT:</span> {{ $quotation->branch->account_name }}</p>
        </td>
    </tr>
</table>

<table class="info-box full">
    <tr>
        <td style="width: 50%;">
            <span class="label">PREPARED BY</span><br>
            {{ $quotation->creator->name }}
        </td>
        <td class="right" style="width: 50%;">
            <span class="label">DATE</span><br>
            {{ $quotation->quote_date->format('F j, Y') }}
        </td>
    </tr>
</table>

<table class="info-box full">
    <tr>
        <td>
            <span class="label">TERMS</span>
            @if ($quotation->is_vat_exempt)
                VAT Exempt — price excludes VAT<br>
            @else
                Price Incl 16% VAT<br>
            @endif
            Payment: COD<br>
            Validity - {{ $quotation->validity_days }} days, subject to stock availability
        </td>
    </tr>
</table>

</body>
</html>
