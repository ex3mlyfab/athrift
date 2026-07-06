<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TsccUpload extends Model
{
    use HasUlids;

    protected $fillable = [
        'month',
        'year',
        'file_path',
        'uploader_id',
        'status',
        'approver_id',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(TsccUploadRow::class);
    }
}
