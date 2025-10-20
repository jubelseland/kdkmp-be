<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'cooperative_id',
        'user_id',
        'member_number',
        'nik',
        'full_name',
        'birth_place',
        'birth_date',
        'gender',
        'address',
        'phone',
        'occupation',
        'education',
        'monthly_income',
        'emergency_contact_name',
        'emergency_contact_phone',
        'membership_status',
        'join_date',
        'resign_date',
        'profile_photo',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'join_date' => 'date',
        'resign_date' => 'date',
        'monthly_income' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Boot method untuk auto-create Simpanan Pokok
     */
    protected static function boot()
    {
        parent::boot();

        static::created(function ($member) {
            // Auto-create 3 rekening simpanan saat anggota daftar
            $member->createAllSavingAccounts();
        });
    }

    /**
     * Buat semua rekening simpanan otomatis (Pokok, Wajib, Sukarela)
     */
    public function createAllSavingAccounts()
    {
        // Cari semua jenis simpanan aktif di cooperative yang sama
        $savingTypes = SavingType::where('cooperative_id', $this->cooperative_id)
            ->where('is_active', true)
            ->whereIn('name', ['Simpanan Pokok', 'Simpanan Wajib', 'Simpanan Sukarela'])
            ->get();

        foreach ($savingTypes as $savingType) {
            $this->createSavingAccount($savingType);
        }
    }

    /**
     * Buat rekening simpanan untuk jenis tertentu
     */
    public function createSavingAccount(SavingType $savingType)
    {
        // Generate nomor rekening
        $accountNumber = $this->generateAccountNumber($savingType);

        // Buat rekening simpanan
        SavingAccount::create([
            'cooperative_id' => $this->cooperative_id,
            'member_id' => $this->id,
            'saving_type_id' => $savingType->id,
            'account_number' => $accountNumber,
            'balance' => 0, // Belum bayar
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ]);
    }

    /**
     * Buat rekening Simpanan Pokok otomatis (legacy method)
     */
    public function createPokokSavingAccount()
    {
        // Cari Simpanan Pokok di cooperative yang sama
        $pokokSavingType = SavingType::where('cooperative_id', $this->cooperative_id)
            ->where('name', 'LIKE', '%pokok%')
            ->where('is_active', true)
            ->first();

        if ($pokokSavingType) {
            $this->createSavingAccount($pokokSavingType);
        }
    }

    /**
     * Generate nomor rekening simpanan
     * Menggunakan logic yang sama dengan SavingAccountForm
     */
    private function generateAccountNumber(SavingType $savingType)
    {
        // Tahun saat ini (4 digit)
        $currentYear = date('Y');

        // Kode jenis simpanan berdasarkan nama
        $typeCode = match (strtolower($savingType->name)) {
            'simpanan pokok' => '001',
            'simpanan wajib' => '002',
            'simpanan sukarela' => '003',
            'simpanan berjangka' => '004',
            'simpanan hari tua' => '005',
            default => '999', // Default untuk jenis lain
        };

        // Cari nomor urut terakhir untuk jenis simpanan ini di tahun ini
        $lastAccount = SavingAccount::where('account_number', 'like', $currentYear . $typeCode . '%')
            ->orderBy('account_number', 'desc')
            ->first();

        if ($lastAccount) {
            // Ambil 3 digit terakhir dan tambah 1
            $lastNumber = (int) substr($lastAccount->account_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        // Format dengan padding 3 digit
        $sequenceNumber = str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

        return $currentYear . $typeCode . $sequenceNumber;
    }

    /**
     * Get the cooperative that owns the member.
     */
    public function cooperative(): BelongsTo
    {
        return $this->belongsTo(Cooperative::class);
    }

    /**
     * Get the user associated with the member.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the documents for the member.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(MemberDocument::class);
    }

    /**
     * Get the member documents for the member (alias for documents).
     */
    public function memberDocuments(): HasMany
    {
        return $this->hasMany(MemberDocument::class);
    }

    /**
     * Get the bank accounts for the member.
     */
    public function bankAccounts(): HasMany
    {
        return $this->hasMany(MemberBankAccount::class);
    }

    /**
     * Get the member bank accounts for the member (alias for bankAccounts).
     */
    public function memberBankAccounts(): HasMany
    {
        return $this->hasMany(MemberBankAccount::class);
    }

    /**
     * Get the saving accounts for the member.
     */
    public function savingAccounts(): HasMany
    {
        return $this->hasMany(SavingAccount::class);
    }

    /**
     * Get the saving obligations for the member.
     */
    public function savingObligations(): HasMany
    {
        return $this->hasMany(SavingObligation::class);
    }

    /**
     * Get the saving withdrawals for the member.
     */
    public function savingWithdrawals(): HasMany
    {
        return $this->hasMany(SavingWithdrawal::class);
    }

    /**
     * Get the addresses for the member.
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(MemberAddress::class);
    }

    /**
     * Get the loans for the member.
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * Get the orders for the member.
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Get the cart items for the member.
     */
    public function cartItems(): HasMany
    {
        return $this->hasMany(Cart::class);
    }
}
