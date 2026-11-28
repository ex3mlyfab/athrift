<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id ULID
 * @property string $month
 * @property int $year
 * @property string $file_path
 * @property string|null $uploader_id
 * @property string $status
 * @property string|null $approver_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $uploader
 * @property-read User|null $approver
 * @property-read Collection<int, TsccUploadRow> $rows
 */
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploader_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /**
     * @return HasMany<TsccUploadRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(TsccUploadRow::class);
    }
}
