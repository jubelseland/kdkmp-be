<?php

namespace App\Models;

use App\Helpers\NumberGenerator;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\MemberCreditService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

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
        'rejection_reason',
        'rejected_at',
        'rejected_by',
        'profile_photo',
        'terms_version',
        'terms_accepted_at',
    ];

    /** Hash PIN tidak boleh ikut serialisasi model. */
    protected $hidden = [
        'payment_pin',
    ];

    protected $casts = [
        'payment_pin_set_at' => 'datetime',
        'payment_pin_failed_attempts' => 'integer',
        'payment_pin_locked_until' => 'datetime',
        'birth_date' => 'date',
        'join_date' => 'date',
        'resign_date' => 'date',
        'rejected_at' => 'datetime',
        'terms_accepted_at' => 'datetime',
        'monthly_income' => 'decimal:2',
        'credit_limit' => 'decimal:2',
        'credit_limit_updated_at' => 'datetime',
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
            if (! $member->membership_status) {
                $member->membership_status = 'pending';
            }
        });

        // Anggota yang punya akun memakai satu nomor: nomor login.
        static::saving(function (Member $member): void {
            if ($member->user_id && (! $member->exists || $member->isDirty(['phone', 'user_id']))) {
                $member->phone = $member->user()->value('phone') ?? $member->phone;
            }
        });

        // Akun yang belum punya nomor HP memakai nomor dari data anggota, agar bisa dipakai login.
        static::saved(function (Member $member): void {
            if ($member->wasRecentlyCreated || $member->wasChanged(['user_id', 'phone'])) {
                $member->user()->first()?->fillPhoneIfEmpty($member->phone);
            }
        });

        // Anggota yang dihapus tidak bisa lagi membayar atau meretur, jadi tagihannya harus selesai dulu.
        static::deleting(function (Member $member): void {
            app(MemberCreditService::class)->assertMemberCanBeDeleted($member);
            app(ConsignmentAccess::class)->assertMemberCanBeDeleted($member);
        });

        static::created(function ($member) {
            // Send notification to admin saat ada member baru
            NotificationService::notifyAdminsNewMember($member);
        });
    }

    /**
     * Approve member and create saving accounts
     */
    public function approve($approvedBy = null)
    {
        // Nomor anggota, rekening, dan tagihan harus jadi semua atau tidak sama sekali.
        DB::transaction(function (): void {
            $this->lockPendingApplication();
            $this->activateMembership();
        });

        // Notify member about approval
        NotificationService::notifyMemberApproved($this);

        return $this;
    }

    /**
     * Kunci data anggota dan pastikan pengajuannya belum diproses orang lain.
     */
    private function lockPendingApplication(): void
    {
        $status = static::query()->whereKey($this->getKey())->lockForUpdate()->value('membership_status');

        if ($status !== 'pending') {
            throw new RuntimeException('Pengajuan ini sudah diproses. Muat ulang halaman untuk melihat status terbaru.');
        }
    }

    private function activateMembership(): void
    {
        $effectiveJoinDate = $this->join_date ?? now();

        if (! $this->member_number) {
            $this->member_number = NumberGenerator::generateMemberNumber(
                $this->cooperative_id,
                $effectiveJoinDate,
            );
        }

        $this->update([
            'member_number' => $this->member_number,
            'membership_status' => 'active',
            'join_date' => $effectiveJoinDate,
        ]);

        // Create saving accounts after approval
        $this->createAllSavingAccounts();

        // Create Simpanan Pokok obligation (invoice)
        $this->createSimpananPokokObligation();
    }

    /**
     * Reject member
     */
    public function reject($reason = null, $rejectedBy = null)
    {
        DB::transaction(function () use ($reason, $rejectedBy): void {
            $this->lockPendingApplication();

            $this->update([
                'membership_status' => 'inactive',
                'resign_date' => now(),
                'rejection_reason' => $reason,
                'rejected_at' => now(),
                'rejected_by' => $rejectedBy,
            ]);
        });

        // Notify member about rejection
        NotificationService::notifyMemberRejected($this, $reason);

        return $this;
    }

    /**
     * Nonaktifkan anggota aktif. Data, simpanan, dan riwayat tetap utuh.
     */
    public function deactivate(): static
    {
        DB::transaction(function (): void {
            $status = static::query()->whereKey($this->getKey())->lockForUpdate()->value('membership_status');

            if ($status !== 'active') {
                throw new RuntimeException('Hanya anggota aktif yang dapat dinonaktifkan. Muat ulang halaman untuk melihat status terbaru.');
            }

            $this->update(['membership_status' => 'inactive']);
        });

        return $this;
    }

    /**
     * Aktifkan kembali anggota nonaktif. Pendaftaran yang ditolak tidak termasuk.
     */
    public function reactivate(): static
    {
        DB::transaction(function (): void {
            $row = static::query()->whereKey($this->getKey())->lockForUpdate()->first(['membership_status', 'rejected_at']);

            if ($row?->membership_status !== 'inactive' || $row->rejected_at !== null) {
                throw new RuntimeException('Hanya anggota nonaktif yang dapat diaktifkan kembali. Pendaftaran yang ditolak harus diajukan ulang.');
            }

            $this->update(['membership_status' => 'active']);
        });

        return $this;
    }

    public function canBeReactivated(): bool
    {
        return $this->membership_status === 'inactive' && $this->rejected_at === null;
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
    public function createSimpananPokokObligation(): void
    {
        $pokokSavingType = SavingType::query()
            ->where('cooperative_id', $this->cooperative_id)
            ->where('name', 'LIKE', '%pokok%')
            ->where('is_active', true)
            ->first();

        if ($pokokSavingType) {
            $this->ensureSimpananPokokObligation($pokokSavingType);

            return;
        }

        Log::warning("Simpanan Pokok saving type not found for cooperative {$this->cooperative_id}");
    }

    /**
     * Pastikan tagihan Simpanan Pokok ada (idempotent), periode mengikuti tanggal bergabung.
     */
    public function ensureSimpananPokokObligation(SavingType $pokokSavingType): void
    {
        if (! $this->isPokokSavingType($pokokSavingType)) {
            return;
        }

        $obligations = SavingObligation::query()
            ->where('member_id', $this->id)
            ->where('saving_type_id', $pokokSavingType->id);

        // Tagihan yang belum lunas masih berlaku. Yang sudah lunas dianggap cukup selama pokoknya
        // masih tersimpan; kalau sudah dikembalikan (anggota pernah keluar), anggota ditagih lagi.
        if ((clone $obligations)->where('status', '!=', 'paid')->exists()) {
            return;
        }

        $pokokStillHeld = SavingAccount::query()
            ->where('member_id', $this->id)
            ->where('saving_type_id', $pokokSavingType->id)
            ->where('balance', '>', 0)
            ->exists();

        if ($obligations->exists() && $pokokStillHeld) {
            return;
        }
        $period = $this->obligationPeriodFromJoinDate();

        SavingObligation::create([
            'cooperative_id' => $this->cooperative_id,
            'member_id' => $this->id,
            'saving_type_id' => $pokokSavingType->id,
            'period_year' => $period['period_year'],
            'period_month' => $period['period_month'],
            'status' => 'pending',
            'is_release' => true,
        ]);

        Log::info("Simpanan Pokok obligation created for member {$this->id}");
    }

    protected function isPokokSavingType(SavingType $savingType): bool
    {
        return stripos($savingType->name, 'pokok') !== false;
    }

    /**
     * Periode tagihan simpanan pokok mengikuti tanggal bergabung anggota.
     *
     * @return array{period_year: int, period_month: int}
     */
    protected function obligationPeriodFromJoinDate(): array
    {
        $date = Carbon::parse($this->join_date ?? now());

        return [
            'period_year' => (int) $date->year,
            'period_month' => (int) $date->month,
        ];
    }

    /**
     * Buat rekening simpanan untuk jenis tertentu (idempotent: satu anggota satu jenis).
     */
    public function createSavingAccount(SavingType $savingType): SavingAccount
    {
        $existing = SavingAccount::withTrashed()
            ->where('member_id', $this->id)
            ->where('saving_type_id', $savingType->id)
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            if ($this->isPokokSavingType($savingType)) {
                $this->ensureSimpananPokokObligation($savingType);
            }

            return $existing;
        }

        $account = SavingAccount::create([
            'cooperative_id' => $this->cooperative_id,
            'member_id' => $this->id,
            'saving_type_id' => $savingType->id,
            'account_number' => NumberGenerator::generateSavingAccountNumber($savingType),
            'balance' => 0,
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ]);

        if ($this->isPokokSavingType($savingType)) {
            $this->ensureSimpananPokokObligation($savingType);
        }

        return $account;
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

    /** Data kepegawaian, hanya diisi di koperasi pegawai. */
    public function employment(): HasOne
    {
        return $this->hasOne(MemberEmployment::class);
    }

    /** Muat data kepegawaian untuk API; koperasi tanpa fitur pegawai tidak menerima kolomnya. */
    public function loadEmploymentIfEnabled(): static
    {
        if ($this->cooperative?->employee_features_enabled) {
            $this->load('employment.agency');
        }

        return $this;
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
     * Get the program accounts for the member.
     */
    public function programAccounts(): HasMany
    {
        return $this->hasMany(ProgramAccount::class);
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
    /**
     * Tagihan belanja kredit anggota. Limit sengaja tidak masuk $fillable: diubah lewat MemberCreditService
     * agar setiap perubahan tercatat.
     */
    public function receivables(): HasMany
    {
        return $this->hasMany(MemberReceivable::class);
    }

    public function creditLimitUpdater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credit_limit_updated_by');
    }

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

    /**
     * Get the resignations for the member.
     */
    public function resignations(): HasMany
    {
        return $this->hasMany(MemberResignation::class);
    }
}
