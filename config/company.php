<?php

/**
 * Company-wide constants printed on every Quotation/Pro Forma PDF letterhead
 * — VAT/PIN registration numbers, and the M-Pesa Paybill Account label, are
 * the same across both branches (one legal entity, one KRA registration),
 * so they live here rather than as a DB column repeated per branch. The
 * Paybill *number* does vary per branch and is correctly branches.paybill.
 *
 * account_label: PDF & Branding Amendments §7 — "YOUR NAME" is NOT the
 * data-entry error the PRD's problem statement originally cited. It's the
 * correct, fixed M-Pesa Paybill convention: the payer types their own name
 * into the Account field as their payment reference. branches.account_name
 * is unused as of this decision (left in place rather than a destructive
 * migration — see the Branch model).
 */
return [
    'name' => env('COMPANY_NAME', "HOUSE WIFE'S PARADISE LTD"),
    'vat_no' => env('COMPANY_VAT_NO'),
    'pin_no' => env('COMPANY_PIN_NO'),
    'account_label' => env('COMPANY_ACCOUNT_LABEL', 'YOUR NAME'),
];
