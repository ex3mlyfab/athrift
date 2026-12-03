<?php

namespace App\Enums;

enum PaymentVoucherStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Paid = 'paid';
    case Failed = 'failed';
    case Reversed = 'reversed';
    case Rejected = 'rejected';
}
