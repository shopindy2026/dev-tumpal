<?php

namespace App\Models;

use App\Services\MerchantEmailVerificationService;
use App\Services\MerchantPasswordResetEmailService;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser, MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, MustVerifyEmailTrait, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_platform_admin',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_platform_admin' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasMany<StoreUser, $this>
     */
    public function storeUsers(): HasMany
    {
        return $this->hasMany(StoreUser::class);
    }

    /**
     * @return BelongsToMany<Store, $this>
     */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class, 'store_users')
            ->withPivot(['role', 'permissions_json'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @return HasMany<StoreSupportNote, $this>
     */
    public function platformSupportNotes(): HasMany
    {
        return $this->hasMany(StoreSupportNote::class, 'platform_admin_user_id');
    }

    /**
     * @return HasMany<MerchantAuditLog, $this>
     */
    public function merchantAuditLogs(): HasMany
    {
        return $this->hasMany(MerchantAuditLog::class, 'actor_user_id');
    }

    /**
     * @return HasMany<PlatformAuditLog, $this>
     */
    public function platformAuditLogs(): HasMany
    {
        return $this->hasMany(PlatformAuditLog::class, 'actor_user_id');
    }

    /**
     * @return HasMany<StoreRiskNote, $this>
     */
    public function platformRiskNotes(): HasMany
    {
        return $this->hasMany(StoreRiskNote::class, 'author_id');
    }

    /**
     * @return HasMany<StoreRiskAction, $this>
     */
    public function platformRiskActions(): HasMany
    {
        return $this->hasMany(StoreRiskAction::class, 'actor_id');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'platform' => $this->isPlatformAdmin(),
            'admin' => (! $this->isPlatformAdmin()) || $this->storeUsers()->exists(),
            default => false,
        };
    }

    public function isPlatformAdmin(): bool
    {
        return (bool) $this->is_platform_admin;
    }

    public function sendEmailVerificationNotification(): void
    {
        app(MerchantEmailVerificationService::class)->send($this);
    }

    public function sendPasswordResetNotification($token): void
    {
        app(MerchantPasswordResetEmailService::class)->send($this, (string) $token);
    }
}
