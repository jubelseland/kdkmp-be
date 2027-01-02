<?php

namespace App\Models;

use App\Enums\CooperativeType;
use App\Support\MediaUrl;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Cooperative extends Model implements HasAvatar
{
    use SoftDeletes;

    /**
     * Kosongkan tabel anak yang memblokir cascade delete MySQL sebelum koperasi dihapus permanen.
     */
    protected static function booted(): void
    {
        static::forceDeleting(function (Cooperative $cooperative): void {
            DB::transaction(function () use ($cooperative): void {
                DB::table('pos_transactions')->where('cooperative_id', $cooperative->id)->delete();
                DB::table('program_transactions')->where('cooperative_id', $cooperative->id)->delete();
            });
        });
    }

    protected $fillable = [
        'village_id',
        'nik',
        'legal_number',
        'name',
        'slug',
        'address',
        'rt',
        'rw',
        'postal_code',
        'latitude',
        'longitude',
        'location',
        'phone',
        'email',
        'established_date',
        'logo',
        'ad_file',
        'art_file',
        'status',
        'withholds_saving_interest_tax',
        'type',
        'simkopdes_partnership_verified_at',
        'migration_cutoff_date',
    ];

    protected $casts = [
        'established_date' => 'date',
        'withholds_saving_interest_tax' => 'boolean',
        'consignment_enabled' => 'boolean',
        'employee_features_enabled' => 'boolean',
        'migration_cutoff_date' => 'date',
        'simkopdes_partnership_verified_at' => 'datetime',
        'type' => CooperativeType::class,
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Append code attribute to JSON response (alias for legal_number)
     */
    protected $appends = ['code'];

    /**
     * Get the village that owns the cooperative.
     */
    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    /**
     * Get the bank accounts for the cooperative.
     */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(CooperativeBankAccount::class);
    }

    /**
     * Get the users for the cooperative.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Role pengelola yang dibatasi tampilannya ke koperasi ini.
     *
     * @return BelongsToMany<Role, $this>
     */
    public function visibleRoles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'cooperative_role')
            ->withTimestamps();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /**
     * Get the members for the cooperative.
     */
    public function ratMeetings(): HasMany
    {
        return $this->hasMany(RatMeeting::class);
    }

    /** OPD, hanya dipakai koperasi pegawai. */
    public function agencies(): HasMany
    {
        return $this->hasMany(Agency::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    /**
     * Get the saving types for the cooperative.
     */
    public function savingTypes(): HasMany
    {
        return $this->hasMany(SavingType::class);
    }

    /**
     * Get the payment methods for the cooperative.
     */
    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    /**
     * Get the chart of accounts for the cooperative.
     */
    public function chartOfAccounts(): HasMany
    {
        return $this->hasMany(ChartOfAccount::class);
    }

    /**
     * Get the journal entries for the cooperative.
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /**
     * Get the delivery setting for the cooperative.
     */
    public function deliverySetting(): HasOne
    {
        return $this->hasOne(DeliverySetting::class);
    }

    /**
     * Get the partners for the cooperative.
     */
    public function partners(): HasMany
    {
        return $this->hasMany(Partner::class);
    }

    public function officials(): HasMany
    {
        return $this->hasMany(CooperativeOfficial::class);
    }

    public function pengurus(): HasMany
    {
        return $this->officials()->where('board_role', 'PENGURUS');
    }

    public function pengawas(): HasMany
    {
        return $this->officials()->where('board_role', 'PENGAWAS');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CooperativeDocument::class);
    }

    /**
     * Berkas AD atau ART: diambil dari tab Dokumen, dengan kolom lama (`ad_file` / `art_file`)
     * sebagai cadangan untuk koperasi yang belum mengunggahnya di sana.
     *
     * @param  'ad'|'art'  $code
     */
    public function legalDocumentPath(string $code): ?string
    {
        $path = $this->documents()
            ->whereHas('documentType', fn (Builder $query) => $query->where('code', $code))
            ->latest('uploaded_at')
            ->latest('id')
            ->value('file_path');

        return $path ?: $this->getAttribute("{$code}_file");
    }

    public function monitorings(): HasMany
    {
        return $this->hasMany(CooperativeMonitoring::class);
    }

    public function performanceAssessments(): HasMany
    {
        return $this->hasMany(CooperativePerformanceAssessment::class);
    }

    public function periodSnapshots(): HasMany
    {
        return $this->hasMany(CooperativePeriodSnapshot::class);
    }

    public function businessActivities(): HasMany
    {
        return $this->hasMany(CooperativeBusinessActivity::class);
    }

    /**
     * Get the program packages for the cooperative.
     */
    public function programPackages(): HasMany
    {
        return $this->hasMany(ProgramPackage::class);
    }

    /**
     * URL logo lewat proxy /media (bukan endpoint MinIO langsung).
     */
    public function getLogoUrlAttribute(): ?string
    {
        return MediaUrl::fromKey($this->logo);
    }

    /**
     * Return the URL used by Filament for the tenant avatar.
     * Prioritas: logo unggahan koperasi → default per tipe (umum: Koperasi Indonesia, KDKMP: ikon lama).
     */
    public function getFilamentAvatarUrl(): ?string
    {
        if ($url = $this->logo_url) {
            return $url;
        }

        $type = $this->type ?? CooperativeType::KDKMP;

        // Versi kecil (128px): avatar tampil ±32px di menu tenant, untuk setiap koperasi.
        return $type === CooperativeType::Umum
            ? asset('assets/logos/avatar-koperasi.png')
            : asset('assets/logos/avatar-kdmp.png');
    }

    /**
     * Set the name attribute and auto-generate unique slug.
     * Akan generate slug unik saat name berubah atau slug kosong.
     * Berlaku untuk create/update dari form maupun import.
     */
    public function setNameAttribute($value)
    {
        $oldName = $this->attributes['name'] ?? null;
        $this->attributes['name'] = $value;

        // Generate unique slug jika:
        // 1. Name berubah (untuk update)
        // 2. Slug kosong (untuk create atau update tanpa slug)
        if (! empty($value) && ($oldName !== $value || empty($this->attributes['slug']))) {
            $this->attributes['slug'] = $this->generateUniqueSlug($value);
        }
    }

    /**
     * Generate unique slug untuk cooperative.
     * Jika slug sudah ada, tambahkan suffix -2, -3, dst.
     */
    protected function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name);

        // Jika baseSlug kosong (misalnya nama hanya karakter khusus), gunakan fallback
        if (empty($baseSlug)) {
            $baseSlug = 'koperasi';
        }

        $slug = $baseSlug;
        $counter = 2;
        $excludeId = $this->id ?? null;

        // Loop sampai menemukan slug yang unik
        while ($this->slugExists($slug, $excludeId)) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;

            // Safety limit untuk menghindari infinite loop
            if ($counter > 1000) {
                // Fallback: gunakan timestamp jika masih duplikat setelah 1000 attempts
                $slug = $baseSlug.'-'.time();
                break;
            }
        }

        return $slug;
    }

    /**
     * Cek apakah slug sudah ada di database.
     *
     * @param  int|null  $excludeId  ID cooperative yang di-exclude (untuk update)
     */
    protected function slugExists(string $slug, ?int $excludeId = null): bool
    {
        $query = static::withTrashed()->where('slug', $slug);

        // Exclude current record jika sedang update
        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }

    /**
     * Get code attribute (alias for legal_number)
     * This is for backward compatibility with API responses
     */
    public function getCodeAttribute(): ?string
    {
        return $this->legal_number;
    }

    /**
     * Diperlukan oleh GoToAction dan RadiusAction dari filament-google-maps.
     */
    public static function getLatLngAttributes(): array
    {
        return [
            'lat' => 'latitude',
            'lng' => 'longitude',
        ];
    }

    /**
     * Koordinat peta (Filament Google Maps) — bukan kolom database; disimpan ke latitude/longitude.
     */
    protected function location(): Attribute
    {
        return Attribute::make(
            get: function (): ?array {
                if (
                    $this->latitude === null || $this->latitude === '' ||
                    $this->longitude === null || $this->longitude === ''
                ) {
                    return null;
                }

                return [
                    'lat' => (float) $this->latitude,
                    'lng' => (float) $this->longitude,
                ];
            },
            set: function (?array $value): array {
                if (! is_array($value)) {
                    return ['latitude' => null, 'longitude' => null];
                }

                return [
                    'latitude' => isset($value['lat']) ? (string) $value['lat'] : null,
                    'longitude' => isset($value['lng']) ? (string) $value['lng'] : null,
                ];
            },
        );
    }

    // -------------------------------------------------------------------------
    // Type helpers
    // -------------------------------------------------------------------------

    public function isKdkmp(): bool
    {
        return $this->type === CooperativeType::KDKMP;
    }

    public function isUmum(): bool
    {
        return $this->type === CooperativeType::Umum;
    }

    public function getPanelId(): string
    {
        return $this->type?->panelId() ?? 'admin';
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    public function scopeKdkmp($query)
    {
        return $query->where('type', CooperativeType::KDKMP);
    }

    public function scopeUmum($query)
    {
        return $query->where('type', CooperativeType::Umum);
    }

    public function scopeOfType($query, CooperativeType $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Urutan standar daftar koperasi: Kecamatan, Desa/Kelurahan, lalu Nama.
     * Koperasi yang belum dipetakan ke desa ditempatkan paling akhir.
     */
    public function scopeOrderedByRegion(Builder $query): Builder
    {
        $table = $this->getTable();

        $districtName = Village::query()
            ->join('districts', 'districts.id', '=', 'villages.district_id')
            ->select('districts.name')
            ->whereColumn('villages.id', "{$table}.village_id")
            ->limit(1);

        $villageName = Village::query()
            ->select('villages.name')
            ->whereColumn('villages.id', "{$table}.village_id")
            ->limit(1);

        return $query
            ->orderByRaw("{$table}.village_id is null")
            ->orderBy($districtName)
            ->orderBy($villageName)
            ->orderBy("{$table}.name");
    }

    // -------------------------------------------------------------------------
    // SHU Allocation Types relation (untuk koperasi umum yang punya tipe sendiri)
    // -------------------------------------------------------------------------

    public function shuAllocationTypes(): HasMany
    {
        return $this->hasMany(ShuAllocationType::class);
    }
}
