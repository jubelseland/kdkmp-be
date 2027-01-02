<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Support\Brand;
use App\Support\MediaUrl;
use App\Support\PermissionTeam;
use App\Support\PhoneNumber;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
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
        'affiliation',
        'avatar_url',
        'name',
        'email',
        'phone',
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
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'approved_at' => 'datetime',
            'affiliation' => Affiliation::class,
        ];
    }

    protected static function booted(): void
    {
        // Nomor baru belum terbukti milik pengguna.
        static::updating(function (User $user): void {
            if ($user->isDirty('phone') && ! $user->isDirty('phone_verified_at')) {
                $user->phone_verified_at = null;
            }
        });

        // Password berubah lewat jalur mana pun: cabut token perangkat lain, sisakan yang sedang dipakai.
        static::updated(function (User $user): void {
            if (! $user->wasChanged('password')) {
                return;
            }

            $current = Auth::user()?->is($user) ? Auth::user()->currentAccessToken() : null;

            $user->tokens()
                ->when($current instanceof PersonalAccessToken, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->delete();
        });

        static::updated(function (User $user): void {
            if ($user->wasChanged('status') && $user->status === self::STATUS_REJECTED) {
                $user->tokens()->delete();
            }
        });

        // Data anggota dan kurir mengikuti nomor login.
        static::updated(function (User $user): void {
            if ($user->wasChanged('phone') && $user->phone) {
                Member::withoutGlobalScopes()->where('user_id', $user->id)->get()
                    ->each(fn (Member $member) => $member->update(['phone' => $user->phone]));
                Courier::withoutGlobalScopes()->where('user_id', $user->id)->get()
                    ->each(fn (Courier $courier) => $courier->update(['phone' => $user->phone]));
            }
        });

        static::creating(function (User $user): void {
            if ($user->affiliation instanceof Affiliation) {
                return;
            }

            $user->affiliation = $user->cooperative_id === null
                ? Affiliation::Ops
                : Affiliation::Cooperative;
        });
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
     * Nomor HP selalu disimpan seragam (62…); yang tidak dikenali disimpan kosong.
     */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => PhoneNumber::normalize($value));
    }

    /**
     * Anggota yang berhak atas harga anggota; selain anggota aktif dicatat sebagai pelanggan umum.
     */
    public function buyingMember(): ?Member
    {
        return $this->member?->membership_status === 'active' ? $this->member : null;
    }

    public function shoppingCooperativeId(): ?int
    {
        $cooperativeId = $this->member?->cooperative_id ?? $this->cooperative_id;

        return $cooperativeId ? (int) $cooperativeId : null;
    }

    /**
     * Mengisi nomor HP akun yang masih kosong, selama belum dipakai akun lain.
     */
    public function fillPhoneIfEmpty(?string $phone): void
    {
        $phone = PhoneNumber::normalize($phone);

        if ($this->phone || ! $phone || static::withTrashed()->where('phone', $phone)->exists()) {
            return;
        }

        $this->forceFill(['phone' => $phone])->save();
    }

    /**
     * Data kurir yang tertaut ke akun ini.
     */
    public function courier(): HasOne
    {
        return $this->hasOne(Courier::class);
    }

    /**
     * Get the member associated with the user.
     */
    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    /**
     * Produk marketplace yang disimpan akun ini sebagai favorit.
     */
    public function productFavorites(): HasMany
    {
        return $this->hasMany(ProductFavorite::class);
    }

    /**
     * Filament User interface methods
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->status !== self::STATUS_APPROVED || Brand::closesPanel($panel->getId())) {
            return false;
        }

        return match ($panel->getId()) {
            'ops' => $this->isOps(),

            'pimpinan' => $this->canAccessPimpinanWorkspace(),

            'superadmin', 'superadmin-umum' => $this->canAccessDinasWorkspace(),

            'admin' => $this->isOps()
                || ($this->cooperative?->type === CooperativeType::KDKMP && $this->managesCooperative((int) $this->cooperative_id)),

            'koperasi' => $this->isOps()
                || ($this->cooperative?->type === CooperativeType::Umum && $this->managesCooperative((int) $this->cooperative_id)),

            default => false,
        };
    }

    /**
     * Pengurus koperasi adalah akun pengelola yang sudah diberi peran.
     * Akun anggota atau kurir tanpa peran bukan pengurus.
     */
    public function managesCooperative(int $cooperativeId): bool
    {
        if ($this->isOps()) {
            return true;
        }

        return $this->isCooperativeUser()
            && (int) $this->cooperative_id === $cooperativeId
            && $this->assignedRoles()
                ->wherePivotIn(config('permission.column_names.team_foreign_key'), [0, $cooperativeId])
                ->exists();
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
            // Daftar ini dirender di menu tenant setiap halaman, jadi hanya kolom yang dipakai menu
            // (nama, slug untuk URL, tipe & logo untuk avatar) yang diambil, sekali per request.
            return once(function () use ($panel): Collection {
                $query = match ($panel->getId()) {
                    'admin' => Cooperative::kdkmp(),
                    'koperasi' => Cooperative::umum(),
                    default => Cooperative::query(),
                };

                return $query->select(['id', 'slug', 'name', 'type', 'logo'])->get();
            });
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

    public function isCooperativeUser(): bool
    {
        return $this->affiliation === Affiliation::Cooperative;
    }

    public function isDinas(): bool
    {
        return $this->affiliation === Affiliation::Dinas;
    }

    public function isPimpinan(): bool
    {
        return $this->affiliation === Affiliation::Pimpinan;
    }

    public function isOps(): bool
    {
        return $this->affiliation === Affiliation::Ops;
    }

    /**
     * Platform operator (bukan dinas/pimpinan). Dulu: cooperative_id null.
     */
    public function isSuperAdmin(): bool
    {
        return $this->isOps();
    }

    public function canAccessDinasWorkspace(): bool
    {
        return $this->isOps() || $this->isDinas() || $this->hasRole('super_admin');
    }

    public function canAccessPimpinanWorkspace(): bool
    {
        return $this->isOps() || $this->isPimpinan();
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
     * Role Spatie untuk cek permission: hanya assignment di konteks team aktif.
     * Katalog role global (`roles.team_id = 0`); pivot `team_id` = 0 (platform)
     * atau `cooperative_id` (pengelola koperasi).
     *
     * @return MorphToMany<Role, $this>
     */
    public function roles(): MorphToMany
    {
        return $this->roleAssignments()
            ->wherePivot(
                config('permission.column_names.team_foreign_key'),
                PermissionTeam::current(),
            );
    }

    /**
     * Semua assignment role user, tanpa filter konteks panel.
     * Dipakai direktori pengguna agar role koperasi tetap terlihat dari /ops dan /dinas.
     *
     * @return MorphToMany<Role, $this>
     */
    public function assignedRoles(): MorphToMany
    {
        return $this->roleAssignments();
    }

    /**
     * @return MorphToMany<Role, $this>
     */
    private function roleAssignments(): MorphToMany
    {
        $teamsKey = config('permission.column_names.team_foreign_key');

        return $this->morphToMany(
            config('permission.models.role'),
            'model',
            config('permission.table_names.model_has_roles'),
            config('permission.column_names.model_morph_key'),
            config('permission.column_names.role_pivot_key')
        )
            ->withoutGlobalScopes()
            ->withPivot($teamsKey);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return MediaUrl::fromKey($this->avatar_url);
    }
}
