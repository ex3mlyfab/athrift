<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Member-initiated withdrawals
    |--------------------------------------------------------------------------
    |
    | Balance mutation for savings now goes through SavingsService and posts a
    | journal entry. Until the full savings subledger (ACC-06) lands, member
    | withdrawals stay disabled and must be handled by an administrator.
    |
    */

    'member_withdrawals_enabled' => env('SAVINGS_MEMBER_WITHDRAWALS_ENABLED', false),

];
