<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Support\Facades\Storage;
use Filament\Models\Contracts\HasAvatar;

class User extends Authenticatable implements FilamentUser, HasTenants, HasAvatar
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable, SoftDeletes, HasApiTokens, HasRoles;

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
            ->map(fn($word) => Str::substr($word, 0, 1))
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
            // Panel khusus Dinas Koperasi (lintas koperasi).
            'superadmin' => $this->isSuperAdmin() || $this->hasRole('super_admin'),

            // Panel operasional koperasi (tenant-level).
            // Superadmin juga diizinkan agar bisa switch antar panel.
            'admin' => true,

            default => true,
        };
    }

    /**
     * Filament Tenancy interface methods
     */
    public function getTenants(Panel $panel): Collection
    {
        // Super admin (cooperative_id = null) can access all cooperatives
        if ($this->isSuperAdmin()) {
            return Cooperative::all();
        }

        // Regular user can only access their cooperative
        return collect([$this->cooperative])->filter();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        // Super admin can access any cooperative
        if ($this->isSuperAdmin()) {
            return true;
        }

        // Regular user can only access their own cooperative
        return $this->cooperative_id === $tenant->id;
    }

    /**
     * Check if user is super admin
     */
    public function isSuperAdmin(): bool
    {
        return $this->cooperative_id === null;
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
        return $this->avatar_url ? Storage::url($this->avatar_url) : null;
    }
}
