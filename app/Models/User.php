<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * The User Eloquent model — the single authentication entity for both guards.
 *
 * WHY one model: Having separate Admin/Member models would require separate
 * authentication systems, separate factories, and duplicate password hashing.
 * The `type` column discriminates at the middleware and application layer.
 *
 * Type discrimination happens in:
 *   - Middleware (AdminGuard, MemberGuard)
 *   - Policies (UserPolicy)
 *   - Route model binding scopes
 *
 * @property string $id ULID
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string $name
 * @property string|null $ippis_no
 * @property string $email
 * @property string $type 'admin' | 'member'
 * @property string $status 'active' | 'pending' | 'suspended' | 'inactive' | 'exited'
 * @property Carbon|null $exited_at
 * @property string|null $avatar_path
 * @property string|null $phone
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property Carbon|null $last_login_at
 * @property string|null $last_login_ip
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPushSubscriptions;
    use HasUlids;
    use Notifiable;
    use PasskeyAuthenticatable;
    use SoftDeletes;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'ippis_no',
        'email',
        'password',
        'type',
        'status',
        'exited_at',
        'requires_password_change',
        'avatar_path',
        'phone',
        'last_login_at',
        'last_login_ip',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    // -----------------------------------------------------------------------
    // Type Helpers
    // -----------------------------------------------------------------------

    public function isAdmin(): bool
    {
        return $this->type === 'admin';
    }

    public function isMember(): bool
    {
        return $this->type === 'member';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isExited(): bool
    {
        return $this->status === 'exited';
    }

    // -----------------------------------------------------------------------
    // RBAC Relationships
    // -----------------------------------------------------------------------

    /**
     * The roles assigned to this user.
     */
    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot(['assigned_at', 'assigned_by']);
    }

    /**
     * The member profile (KYC details) associated with this user.
     *
     * @return HasOne<MemberProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(MemberProfile::class);
    }

    /**
     * The loans associated with this user.
     *
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * The savings accounts associated with this user.
     *
     * @return HasMany<UserSavingsAccount, $this>
     */
    public function savingsAccounts(): HasMany
    {
        return $this->hasMany(UserSavingsAccount::class);
    }

    /**
     * The membership exit applications submitted by this user.
     *
     * @return HasMany<MembershipExitRequest, $this>
     */
    public function membershipExitRequests(): HasMany
    {
        return $this->hasMany(MembershipExitRequest::class);
    }

    /**
     * Executive posts held by this member.
     *
     * @return HasMany<Executive, $this>
     */
    public function executives(): HasMany
    {
        return $this->hasMany(Executive::class);
    }

    /**
     * Whether the member currently holds an executive post.
     */
    public function isCurrentExecutive(): bool
    {
        return $this->executives()->current()->exists();
    }

    /**
     * Check if the user has a specific role by name.
     */
    public function hasRole(string $roleName): bool
    {
        return $this->roles->contains('name', $roleName);
    }

    /**
     * Check if the user has a specific permission (via any of their roles).
     */
    public function hasPermission(string $permissionName): bool
    {
        return $this->roles->flatMap(
            fn (Role $role) => $role->permissions
        )->contains('name', $permissionName);
    }

    /**
     * Check if the user has ANY of the given permissions.
     *
     * @param  list<string>  $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        return collect($permissions)->some(
            fn (string $permission) => $this->hasPermission($permission)
        );
    }

    // -----------------------------------------------------------------------
    // Casts
    // -----------------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'requires_password_change' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'exited_at' => 'datetime',
        ];
    }

    /**
     * Get the user's full name.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn () => trim("{$this->first_name} {$this->middle_name} {$this->last_name}"),
        );
    }
}
