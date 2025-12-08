<?php

namespace App\Models;

use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Cooperative extends Model implements HasAvatar
{
    use SoftDeletes;

    protected $fillable = [
        'village_id',
        'nik',
        'legal_number',
        'name',
        'slug',
        'address',
        'phone',
        'email',
        'established_date',
        'logo',
        'ad_file',
        'art_file',
        'status',
    ];

    protected $casts = [
        'established_date' => 'date',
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
     * Get the members for the cooperative.
     */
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

    /**
     * Get the program packages for the cooperative.
     */
    public function programPackages(): HasMany
    {
        return $this->hasMany(ProgramPackage::class);
    }

    /**
     * Return the URL used by Filament for the tenant avatar.
     * Falls back to a placeholder when no logo is set.
     */
    public function getFilamentAvatarUrl(): ?string
    {
        return asset('assets/images/icon.png');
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
        if (!empty($value) && ($oldName !== $value || empty($this->attributes['slug']))) {
            $this->attributes['slug'] = $this->generateUniqueSlug($value);
        }
    }

    /**
     * Generate unique slug untuk cooperative.
     * Jika slug sudah ada, tambahkan suffix -2, -3, dst.
     *
     * @param string $name
     * @return string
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
            $slug = $baseSlug . '-' . $counter;
            $counter++;

            // Safety limit untuk menghindari infinite loop
            if ($counter > 1000) {
                // Fallback: gunakan timestamp jika masih duplikat setelah 1000 attempts
                $slug = $baseSlug . '-' . time();
                break;
            }
        }

        return $slug;
    }

    /**
     * Cek apakah slug sudah ada di database.
     *
     * @param string $slug
     * @param int|null $excludeId ID cooperative yang di-exclude (untuk update)
     * @return bool
     */
    protected function slugExists(string $slug, ?int $excludeId = null): bool
    {
        $query = static::where('slug', $slug);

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
}
