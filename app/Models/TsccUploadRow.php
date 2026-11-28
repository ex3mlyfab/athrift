<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $tscc_upload_id
 * @property string|null $ippis_no
 * @property string|null $name
 * @property string $amount
 * @property string $status
 * @property string|null $error_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TsccUpload $tsccUpload
 */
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

    /**
     * @return BelongsTo<TsccUpload, $this>
     */
    public function tsccUpload(): BelongsTo
    {
        return $this->belongsTo(TsccUpload::class);
    }
}
