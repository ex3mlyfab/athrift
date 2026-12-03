<?php

return [
    'invoice_match_tolerance_percent' => env('PROCUREMENT_INVOICE_MATCH_TOLERANCE', '0'),

    'allow_direct_expense_bills' => env('PROCUREMENT_ALLOW_DIRECT_EXPENSE_BILLS', true),

    'invoice_attachments' => [
        'max_kb' => 5120,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
        'mimetypes' => [
            'application/pdf',
            'image/jpeg',
            'image/png',
        ],
    ],

    'invoice_purposes' => [
        'expense.admin' => 'Administrative Expense',
        'expense.bank_charges' => 'Bank Charges',
        'expense.interest' => 'Interest Expense',
        'expense.software' => 'Software Expense',
    ],

    'payment_account_purposes' => [
        'cash.bank',
        'cash.petty',
    ],

    'voucher_expense_purposes' => [
        'expense.admin' => 'Administrative Expense',
        'expense.bank_charges' => 'Bank Charges',
        'expense.interest' => 'Interest Expense',
        'expense.software' => 'Software Expense',
    ],
];
