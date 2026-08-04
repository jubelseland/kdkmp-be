<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\CooperativeType;
use App\Support\MediaUrl;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAvatar, HasTenants
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'cooperative_id',
        'avatar_url',
        'name',
        'email',
        'password',
        'status',
        'approved_by',
        'approved_at',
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
            'password' => 'hashed',
            'approved_at' => 'datetime',
        ];
    }

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    /**
     * Get the cooperative that owns the user.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'approved_by');
    }

    /**
     * Get the member associated with the user.
     */
    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    /**
     * Filament User interface methods
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->status !== self::STATUS_APPROVED) {
            return false;
        }

        return match ($panel->getId()) {
            // Panel Dinas Koperasi KDKMP — hanya superadmin.
            'superadmin' => $this->isSuperAdmin() || $this->hasRole('super_admin'),

            // Panel Dinas Koperasi Umum — hanya superadmin.
            'superadmin-umum' => $this->isSuperAdmin() || $this->hasRole('super_admin'),

            // Panel KDKMP (merah) — superadmin atau user milik koperasi KMP.
            'admin' => $this->isSuperAdmin()
                || $this->cooperative?->type === CooperativeType::KDKMP,

            // Panel Koperasi Umum (ungu) — superadmin atau user milik koperasi umum.
            'koperasi' => $this->isSuperAdmin()
                || $this->cooperative?->type === CooperativeType::Umum,

            default => false,
        };
    }

    /**
     * Filament Tenancy interface methods
     */
    public function getTenants(Panel $panel): Collection
    {
        if ($this->isSuperAdmin()) {
            // Superadmin di panel admin → hanya koperasi KDKMP.
            // Superadmin di panel koperasi → hanya koperasi umum.
            // Superadmin di superadmin panel → tidak pakai tenant (tidak dipanggil).
            return match ($panel->getId()) {
                'admin' => Cooperative::kdkmp()->get(),
                'koperasi' => Cooperative::umum()->get(),
                default => Cooperative::all(),
            };
        }

        // User biasa hanya bisa akses koperasinya sendiri.
        return collect([$this->cooperative])->filter();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->cooperative_id !== $tenant->id) {
            return false;
        }

        // Pastikan tipe koperasi sesuai panel yang sedang diakses.
        $panelId = filament()->getCurrentPanel()?->getId();

        return match ($panelId) {
            'admin' => $tenant->type === CooperativeType::KDKMP,
            'koperasi' => $tenant->type === CooperativeType::Umum,
            default => true,
        };
    }

    /**
     * Check if user is super admin
     */
    public function isSuperAdmin(): bool
    {
        return $this->cooperative_id === null;
    }

    /**
     * Whether this user may start Filament impersonation.
     */
    public function canImpersonate(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Whether this user may be impersonated by a superadmin.
     */
    public function canBeImpersonated(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->cooperative_id !== null
            && ! $this->isSuperAdmin();
    }

    /**
     * Override roles relationship for multi-tenancy.
     *
     * Roles di database disimpan dengan team_id = NULL (global).
     * Pivot model_has_roles menyimpan team_id = cooperative_id (dari registrasi)
     * atau team_id = 0 (dari assignment manual lama).
     *
     * Relationship ini menggunakan withoutGlobalScopes() agar role dengan
     * team_id = NULL tetap ditemukan meski context team sedang aktif.
     * Filter dilakukan di level PIVOT (team_id cooperative atau 0 untuk global).
     */
    public function roles()
    {
        $teamId = getPermissionsTeamId();

        return $this->morphToMany(
            config('permission.models.role'),
            'model',
            config('permission.table_names.model_has_roles'),
            config('permission.column_names.model_morph_key'),
            config('permission.column_names.role_pivot_key')
        )
            ->withoutGlobalScopes()
            ->when(
                $teamId,
                // Ketika ada team context (dalam panel koperasi): cari pivot team_id = cooperative ATAU 0
                fn ($q) => $q->whereRaw(
                    '`model_has_roles`.`team_id` IN (?, ?)',
                    [$teamId, 0]
                ),
                // Tanpa team context (superadmin/unauthenticated): tampilkan semua pivot
                fn ($q) => $q
            )
            ->distinct();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return MediaUrl::fromKey($this->avatar_url);
    }
}
