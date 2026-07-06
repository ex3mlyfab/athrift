<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TscaUploadRow extends Model
{
    use HasUlids;

    protected $fillable = [
        'tsca_upload_id',
        'ippis_no',
        'name',
        'amount',
        'status',
        'error_message',
    ];

    public function tscaUpload(): BelongsTo
    {
        return $this->belongsTo(TscaUpload::class);
    }
}
