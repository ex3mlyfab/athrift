<?php

namespace App\Models;

use Database\Factories\SupplierFactory;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $legal_name
 * @property string|null $contact_person
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property array<string, mixed>|null $account_details
 * @property string|null $tax_id
 * @property string $status
 * @property int $payment_terms_days
 * @property string|null $credit_limit
 * @property string $default_vat_rate
 * @property string $default_wht_rate
 * @property array<string, mixed>|null $bank_details
 * @property string $bank_details_status
 * @property string|null $bank_details_updated_by
 * @property string|null $bank_details_approved_by
 * @property Carbon|null $bank_details_approved_at
 * @property Carbon|null $bank_details_changed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, SupplierPayable> $payables
 * @property-read Collection<int, GoodsReceivedNote> $goodsReceivedNotes
 * @property-read Collection<int, SupplierAdvance> $advances
 * @property-read Collection<int, SupplierCredit> $credits
 */
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory;

    use HasUlids;

    protected $fillable = [
        'code',
        'name',
        'legal_name',
        'contact_person',
        'email',
        'phone',
        'address',
        'tax_id',
        'status',
        'payment_terms_days',
        'credit_limit',
        'default_vat_rate',
        'default_wht_rate',
        'bank_details',
        'bank_details_status',
        'bank_details_updated_by',
        'bank_details_approved_by',
        'bank_details_approved_at',
        'bank_details_changed_at',
    ];

    protected $hidden = [
        'account_details',
        'bank_details',
    ];

    protected $casts = [
        'account_details' => 'array',
        'payment_terms_days' => 'integer',
        'credit_limit' => 'decimal:4',
        'default_vat_rate' => 'decimal:4',
        'default_wht_rate' => 'decimal:4',
        'bank_details' => 'encrypted:array',
        'bank_details_approved_at' => 'datetime',
        'bank_details_changed_at' => 'datetime',
    ];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function maskedBankDetails(): ?array
    {
        if ($this->bank_details === null || $this->bank_details === []) {
            return null;
        }

        $masked = $this->bank_details;
        $accountNumber = (string) ($masked['account_number'] ?? '');

        if ($accountNumber !== '') {
            $masked['account_number'] = '••••'.substr($accountNumber, -4);
        }

        return $masked;
    }

    /** @return HasMany<SupplierPayable, $this> */
    public function payables(): HasMany
    {
        return $this->hasMany(SupplierPayable::class);
    }

    /** @return HasMany<GoodsReceivedNote, $this> */
    public function goodsReceivedNotes(): HasMany
    {
        return $this->hasMany(GoodsReceivedNote::class);
    }

    /** @return HasMany<SupplierAdvance, $this> */
    public function advances(): HasMany
    {
        return $this->hasMany(SupplierAdvance::class);
    }

    /** @return HasMany<SupplierCredit, $this> */
    public function credits(): HasMany
    {
        return $this->hasMany(SupplierCredit::class);
    }

    protected static function booted(): void
    {
        static::deleting(function (Supplier $supplier): void {
            if ($supplier->payables()->exists() || $supplier->goodsReceivedNotes()->exists() || $supplier->advances()->exists() || $supplier->credits()->exists()) {
                throw new DomainException('Suppliers with procurement documents or payables cannot be deleted; deactivate them instead.');
            }
        });
    }
}
