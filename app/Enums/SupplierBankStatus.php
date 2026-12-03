<?php

namespace App\Enums;

enum SupplierBankStatus: string
{
    case Missing = 'missing';
    case Pending = 'pending';
    case Approved = 'approved';
}
