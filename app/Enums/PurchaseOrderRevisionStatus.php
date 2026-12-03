<?php

namespace App\Enums;

enum PurchaseOrderRevisionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
