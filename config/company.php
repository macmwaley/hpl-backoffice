<?php

/**
 * Company-wide constants printed on every Quotation/Pro Forma PDF letterhead
 * — VAT/PIN registration numbers, unlike Paybill/Account (branches.paybill/
 * account_name) or address/phone (branches.address/phone), are the same
 * across both branches (one legal entity, one KRA registration), so they
 * live here rather than as a DB column repeated per branch.
 */
return [
    'name' => env('COMPANY_NAME', "HOUSE WIFE'S PARADISE LTD"),
    'vat_no' => env('COMPANY_VAT_NO'),
    'pin_no' => env('COMPANY_PIN_NO'),
];
