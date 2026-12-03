<?php

namespace App\Models;

use Database\Factories\InvoiceAttachmentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $invoice_id
 * @property string $uploaded_by
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size
 * @property string $sha256
 * @property-read Invoice $invoice
 * @property-read User $uploader
 */
class InvoiceAttachment extends Model
{
    /** @use HasFactory<InvoiceAttachmentFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'invoice_id',
        'uploaded_by',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'sha256',
    ];

    protected $casts = [
        'size' => 'integer',
    ];

    protected $hidden = [
        'disk',
        'path',
        'sha256',
    ];

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
