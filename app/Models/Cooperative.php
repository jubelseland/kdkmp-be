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
     * Set the name attribute and auto-generate slug.
     */
    public function setNameAttribute($value)
    {
        $this->attributes['name'] = $value;
        $this->attributes['slug'] = Str::slug($value);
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
