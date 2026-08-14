<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
    /*
     * Same letterhead/branding as pdf/quotation.blade.php and pdf/proforma.
     * blade.php (logo, address block, banner, info-box, items table,
     * per-branch stamp) — simplified where the document itself is simpler:
     * no pricing/VAT columns or totals box (delivery_note_line_items has no
     * unit price at all — a dispatch record, not a commercial document),
     * no Paybill/Account block (nothing is being paid via this document),
     * no TERMS box (no terms field on delivery_notes). RECEIVED BY replaces
     * the Paybill column with a signature line instead.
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

    .signature-line { border-top: 1px solid #1a1a1a; margin-top: 30px; padding-top: 4px; }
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
            <p><span class="label">PHONE:</span> {{ $deliveryNote->branch->phone }}</p>
            <p><span class="label">VAT No:</span> {{ config('company.vat_no') }}</p>
            <p><span class="label">PIN No.</span> {{ config('company.pin_no') }}</p>
        </td>
        <td class="top" style="width: 45%;">
            <table class="full">
                <tr><td class="banner">DELIVERY NOTE / GOODS ISSUED</td></tr>
                <tr><td class="number-row right"><span class="label">NUMBER</span> {{ $deliveryNote->doc_number }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table class="info-box mt" style="width: 60%;">
    <tr><td><span class="label">TO:</span> {{ $deliveryNote->client->name }}</td></tr>
    <tr><td><span class="label">Number:</span> {{ $deliveryNote->client->phone }}</td></tr>
    <tr><td><span class="label">Email</span> {{ $deliveryNote->client->email }}</td></tr>
    <tr><td><span class="label">PIN:</span> {{ $deliveryNote->client->pin }}</td></tr>
    @if ($deliveryNote->proformaInvoice)
        <tr><td><span class="label">Ref Pro Forma:</span> {{ $deliveryNote->proformaInvoice->doc_number }}</td></tr>
    @endif
</table>

<p class="mt">The following items have been issued on {{ $deliveryNote->issue_date->format('F j, Y') }}:</p>

<table class="items full mt">
    <thead>
        <tr>
            <th>ITEM</th>
            <th>DESCRIPTION</th>
            <th>QUANTITY ISSUED</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($deliveryNote->lineItems as $i => $line)
            <tr>
                <td class="center">{{ $i + 1 }}</td>
                <td>{{ $line->description }}</td>
                <td class="center">{{ $line->quantity_issued }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="full mt">
    <tr>
        <td class="top" style="width: 70%;">
            <p>We trust this delivery meets your satisfaction. Please retain this note for your records.</p>
        </td>
        <td class="top center" style="width: 30%;">
            <img src="{{ public_path('images/'.($deliveryNote->branch->code === '2RV' ? 'hwp-2RV-stamp.png' : 'hwp-stamp.png')) }}" style="height: 80px;" alt="">
        </td>
    </tr>
</table>

<table class="info-box full">
    <tr>
        <td style="width: 50%;">
            <span class="label">ISSUED BY</span><br>
            {{ $deliveryNote->issuedBy->name }}
        </td>
        <td class="right" style="width: 50%;">
            <span class="label">DATE</span><br>
            {{ $deliveryNote->issue_date->format('F j, Y') }}
        </td>
    </tr>
</table>

<table class="full mt">
    <tr>
        <td style="width: 50%;">
            <div class="signature-line">
                RECEIVED BY (signature)
            </div>
        </td>
        <td style="width: 50%;">
            <div class="signature-line">
                {{ $deliveryNote->received_by_name ?: 'Name' }} &mdash; Date
            </div>
        </td>
    </tr>
</table>

</body>
</html>
