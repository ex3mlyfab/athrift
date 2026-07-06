<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TsccUploadRow extends Model
{
    use HasUlids;

    protected $fillable = [
        'tscc_upload_id',
        'ippis_no',
        'name',
        'amount',
        'status',
        'error_message',
    ];

    public function tsccUpload(): BelongsTo
    {
        return $this->belongsTo(TsccUpload::class);
    }
}
