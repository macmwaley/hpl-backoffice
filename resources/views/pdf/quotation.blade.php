<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    /*
     * Layout/column structure matches docs/refs/QUOTE-GM18011685_CBK
     * (letterhead, TO:/C/O box, line-item table, Paybill/Account, Prepared
     * By/Date, Terms) as closely as dompdf's table-based layout allows.
     * PDF & Branding Amendments: real logo/stamp assets now exist (see
     * public/images/) — the earlier "no stamp, no real logo" placeholders
     * are gone. The IMAGE column is still not reproduced: Product has no
     * image/photo field in the schema, so there's nothing to render there.
     */
    body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1a1a1a; }
    table { border-collapse: collapse; }
    .full { width: 100%; }
    .label { font-weight: bold; }
    .right { text-align: right; }
    .center { text-align: center; }
    .top { vertical-align: top; }
    .mt { margin-top: 10px; }

    .company-name { font-size: 20px; font-weight: bold; }

    .banner { background: #E2231A; color: #fff; text-align: center; font-size: 15px; font-weight: bold; padding: 8px; }
    .number-row { background: #F6DCDC; padding: 4px 8px; }

    .info-box td { background: #F6DCDC; border: 1px solid #b98f8f; padding: 4px 6px; }

    .items th { background: #E2231A; color: #fff; padding: 4px; font-size: 8px; border: 1px solid #fff; }
    .items td { border: 1px solid #ccc; padding: 4px; font-size: 9px; }
    .item-image { width: 52px; height: 52px; object-fit: contain; }
    .items .total-row td { background: #E2231A; color: #fff; font-weight: bold; border: 1px solid #E2231A; }

    .vat-exempt-badge { color: #B45309; font-weight: bold; font-size: 11px; }
    .discount-note { color: #B45309; font-size: 8px; font-weight: bold; }

    .totals-box td { border: 1px solid #b98f8f; padding: 4px 6px; }
    .totals-box .total-row td { background: #E2231A; color: #fff; font-weight: bold; border: 1px solid #E2231A; }
</style>
</head>
<body>

<table class="full">
    <tr>
        <td class="top" style="width: 55%;">
            <img src="{{ public_path('images/hwp-logo-portrait.png') }}" style="height: 48px;" alt="Housewife's Paradise">
            <p>
                <span class="label">Address:</span><br>
                @foreach ($branches as $branch)
                    {{ $branch->name }}: {{ $branch->address }}<br>
                @endforeach
            </p>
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
    <tr><td><span class="label">C/O</span> {{ $quotation->care_of }}</td></tr>
    <tr><td><span class="label">Number:</span> {{ $quotation->client->phone }}</td></tr>
    <tr><td><span class="label">Email</span> {{ $quotation->client->email }}</td></tr>
    <tr><td><span class="label">KRA PIN:</span> {{ $quotation->client->pin ?: '—' }}</td></tr>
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
            @if ($showImages)
                <th>IMAGE</th>
            @endif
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
                @if ($showImages)
                    <td class="center">
                        @if ($line['image_path'] && file_exists(storage_path('app/public/'.$line['image_path'])))
                            <img class="item-image" src="{{ storage_path('app/public/'.$line['image_path']) }}" alt="">
                        @endif
                    </td>
                @endif
                <td>{{ $line['model'] }}</td>
                <td>
                    {{ $line['description'] }}
                    @if ($line['discount_type'])
                        <br>
                        <span class="discount-note">
                            @if ($line['discount_type'] === 'percentage')
                                {{ number_format($line['discount_value'], 2) }}% off
                            @else
                                -KES {{ number_format($line['discount_value'], 2) }} off
                            @endif
                        </span>
                    @endif
                </td>
                <td class="right">{{ number_format($line['ex_vat_unit'], 2) }}</td>
                <td class="right">{{ number_format($line['line_total_excl_vat'], 2) }}</td>
                <td class="right">{{ number_format($line['vat_amount_unit'], 2) }}</td>
                <td class="right">{{ number_format($line['unit_price_incl_vat'], 2) }}</td>
                <td class="center">{{ $line['quantity'] }}</td>
                <td class="right">{{ number_format($line['line_total_incl_vat'], 2) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="full mt">
    <tr>
        <td style="width: 60%;"></td>
        <td style="width: 40%;">
            <table class="full totals-box">
                <tr><td>SUBTOTAL</td><td class="right">{{ number_format($totals['subtotal_excl_vat'], 2) }}</td></tr>
                <tr><td>VAT</td><td class="right">{{ number_format($totals['total_vat'], 2) }}</td></tr>
                <tr class="total-row"><td>TOTAL</td><td class="right">{{ number_format($totals['grand_total_incl_vat'], 2) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table class="full mt">
    <tr>
        <td class="top" style="width: 40%;">
            <p>We will be happy to supply any further information you may need and trust that you call on us to fill your order, which will receive our prompt and careful attention.</p>
        </td>
        <td class="top center" style="width: 20%;">
            <img src="{{ public_path('images/'.($quotation->branch->code === '2RV' ? 'hwp-2RV-stamp.png' : 'hwp-stamp.png')) }}" style="height: 80px;" alt="">
        </td>
        <td class="top" style="width: 40%;">
            <p><span class="label">PAYBILL:</span> {{ $quotation->branch->paybill }}</p>
            {{-- "YOUR NAME" is the correct, fixed M-Pesa payer convention, not a bug
                 (PDF & Branding Amendments §7) — company-wide, not per-branch. --}}
            <p><span class="label">ACCOUNT:</span> {{ config('company.account_label') }}</p>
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
            <span class="label">TERMS</span><br>
            {!! nl2br(e($quotation->terms)) !!}
        </td>
    </tr>
</table>

</body>
</html>
