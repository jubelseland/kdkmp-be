<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Filament\Notifications\Notification;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Log;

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
     * Boot method untuk approval process
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($member) {
            // Set default status pending saat pendaftaran
            if (!$member->membership_status) {
                $member->membership_status = 'pending';
            }
        });

        static::created(function ($member) {
            // Send notification to admin saat ada member baru
            $member->notifyAdminsNewMember();
        });
    }

    /**
     * Notify admins about new member registration
     */
    public function notifyAdminsNewMember()
    {
        $admins = User::where('cooperative_id', $this->cooperative_id)
            ->whereHas('roles', function ($q) {
                $q->whereIn('name', ['admin', 'super_admin', 'Admin Koperasi']);
            })
            ->get();

        foreach ($admins as $admin) {
            Notification::make()
                ->title('Pendaftaran Anggota Baru')
                ->icon('heroicon-o-user-plus')
                ->body("Anggota baru '{$this->full_name}' menunggu persetujuan")
                ->sendToDatabase($admin, isEventDispatched: true);
        }
    }

    /**
     * Approve member and create saving accounts
     */
    public function approve($approvedBy = null)
    {
        $this->update([
            'membership_status' => 'active',
            'join_date' => now(),
        ]);

        // Create saving accounts after approval
        $this->createAllSavingAccounts();

        // Create Simpanan Pokok obligation (invoice)
        $this->createSimpananPokokObligation();

        // Notify member about approval
        $this->notifyMemberApproved();

        return $this;
    }

    /**
     * Reject member
     */
    public function reject($reason = null, $rejectedBy = null)
    {
        $this->update([
            'membership_status' => 'inactive',
            'resign_date' => now(),
        ]);

        // Notify member about rejection
        $this->notifyMemberRejected($reason);

        return $this;
    }

    /**
     * Notify member about approval
     */
    public function notifyMemberApproved()
    {
        if ($this->user) {
            // Cari Simpanan Pokok untuk mendapatkan amount
            $pokokSavingType = SavingType::where('cooperative_id', $this->cooperative_id)
                ->where('name', 'LIKE', '%pokok%')
                ->where('is_active', true)
                ->first();

            $pokokAmount = $pokokSavingType ? number_format($pokokSavingType->minimum_amount, 0, ',', '.') : '0';

            Notification::make()
                ->title('Pendaftaran Disetujui')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Selamat! Pendaftaran Anda sebagai member telah disetujui. Rekening simpanan telah dibuat. Anda memiliki kewajiban Simpanan Pokok sebesar Rp {$pokokAmount}.")
                ->sendToDatabase($this->user, isEventDispatched: true);
        }
    }

    /**
     * Notify member about rejection
     */
    public function notifyMemberRejected($reason = null)
    {
        if ($this->user) {
            Notification::make()
                ->title('Pendaftaran Ditolak')
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->body("Maaf, pendaftaran Anda ditolak." . ($reason ? " Alasan: {$reason}" : ""))
                ->sendToDatabase($this->user, isEventDispatched: true);
        }
    }

    /**
     * Buat semua rekening simpanan otomatis (Pokok, Wajib, Sukarela)
     * Hanya dipanggil setelah approval
     */
    public function createAllSavingAccounts()
    {
        // Validasi apakah cooperative memiliki saving types
        $savingTypes = SavingType::where('cooperative_id', $this->cooperative_id)
            ->where('is_active', true)
            ->get();

        if ($savingTypes->isEmpty()) {
            Log::warning("No saving types found for cooperative {$this->cooperative_id}");
            return;
        }

        // Create saving accounts untuk semua jenis yang aktif
        foreach ($savingTypes as $savingType) {
            $this->createSavingAccount($savingType);
        }
    }

    /**
     * Buat kewajiban Simpanan Pokok (invoice) setelah approval
     */
    public function createSimpananPokokObligation()
    {
        // Cari Simpanan Pokok di cooperative yang sama
        $pokokSavingType = SavingType::where('cooperative_id', $this->cooperative_id)
            ->where('name', 'LIKE', '%pokok%')
            ->where('is_active', true)
            ->first();

        if ($pokokSavingType) {
            // Cek apakah sudah ada obligation untuk Simpanan Pokok
            $existingObligation = SavingObligation::where('member_id', $this->id)
                ->where('saving_type_id', $pokokSavingType->id)
                ->first();

            if (!$existingObligation) {
                SavingObligation::create([
                    'cooperative_id' => $this->cooperative_id,
                    'member_id' => $this->id,
                    'saving_type_id' => $pokokSavingType->id,
                    'period_year' => now()->year,
                    'period_month' => now()->month,
                    'status' => 'pending', // Belum dibayar
                    'is_release' => true, // Tampilkan ke member
                ]);

                Log::info("Simpanan Pokok obligation created for member {$this->id}");
            }
        } else {
            Log::warning("Simpanan Pokok saving type not found for cooperative {$this->cooperative_id}");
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
