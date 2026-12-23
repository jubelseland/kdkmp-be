<?php

namespace App\Services;

use App\Filament\Resources\MemberResignations\MemberResignationResource;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\SavingTransactions\SavingTransactionResource;
use App\Mail\MemberApprovedMail;
use App\Mail\MemberRejectedMail;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Order;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationService
{
    /**
     * Get users who should receive admin-level notifications (permission-based, not role-based)
     *
     * Permission: receive_admin_notifications
     */
    private static function getAdminNotificationUsers(?int $cooperativeId = null)
    {
        // Gunakan scope permission() dari Spatie supaya menghitung permission
        // baik yang langsung di-assign ke user maupun yang berasal dari role.
        $query = User::select('id', 'name', 'email', 'cooperative_id')
            ->permission('receive_admin_notifications');

        if ($cooperativeId !== null) {
            $query->where('cooperative_id', $cooperativeId);
        }

        return $query->get();
    }

    /**
     * Get tenant identifier (slug) for Filament routes based on cooperative_id.
     */
    private static function getTenantFromCooperativeId(?int $cooperativeId): ?string
    {
        if (empty($cooperativeId)) {
            return null;
        }

        // Ambil hanya field slug agar query ringan
        $cooperative = Cooperative::query()
            ->select('id', 'slug')
            ->find($cooperativeId);

        return $cooperative?->slug;
    }

    public static function notifyInterestPending(int $cooperativeId, CarbonInterface $month): void
    {
        // Izin disimpan per koperasi, sedangkan perintah terjadwal tidak punya koperasi aktif.
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($cooperativeId);

        try {
            foreach (self::getAdminNotificationUsers($cooperativeId) as $admin) {
                Notification::make()
                    ->title('Jasa simpanan belum diproses')
                    ->icon('heroicon-o-banknotes')
                    ->warning()
                    ->body("Jasa simpanan {$month->translatedFormat('F Y')} belum diproses. Buka Transaksi Simpanan, lalu pilih Proses Jasa Bulanan.")
                    ->sendToDatabase($admin, isEventDispatched: true);
            }
        } catch (\Throwable $e) {
            Log::error("Gagal mengirim pengingat jasa simpanan koperasi #{$cooperativeId}: ".$e->getMessage());
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Send notification to cooperative admins about new transaction
     */
    public static function notifyJournalFailed(SavingTransaction $transaction): void
    {
        try {
            $amount = number_format((float) $transaction->amount, 0, ',', '.');

            foreach (self::getAdminNotificationUsers($transaction->cooperative_id) as $admin) {
                Notification::make()
                    ->title('Jurnal gagal dibuat')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->danger()
                    ->body("Transaksi simpanan {$transaction->reference_number} sebesar Rp {$amount} sudah dikonfirmasi tetapi belum masuk jurnal. Periksa bagan akun, lalu buat ulang jurnalnya.")
                    ->sendToDatabase($admin, isEventDispatched: true);
            }
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim peringatan jurnal: '.$e->getMessage());
        }
    }

    public static function notifyNewTransaction(SavingTransaction $transaction)
    {
        try {
            // Get all admin users for this cooperative using permission-based approach
            $adminUsers = self::getAdminNotificationUsers($transaction->cooperative_id);

            if ($adminUsers->isEmpty()) {
                Log::warning("No admin users found for cooperative {$transaction->cooperative_id}");

                return;
            }

            // Load relationships if not loaded
            if (! $transaction->relationLoaded('savingAccount')) {
                $transaction->load('savingAccount.member.user');
            }

            // Get transaction details
            $memberName = $transaction->savingAccount?->member?->user?->name ?? 'Unknown';
            $memberNumber = $transaction->savingAccount?->member?->member_number ?? 'N/A';
            $amount = number_format($transaction->amount, 0, ',', '.');
            $type = self::getTransactionTypeDisplay($transaction->transaction_type);

            // Tentukan tenant slug untuk URL Filament multi-tenant
            $tenant = self::getTenantFromCooperativeId($transaction->cooperative_id);

            // Send Filament notification to each admin
            foreach ($adminUsers as $admin) {
                Notification::make()
                    ->title('Transaksi Baru')
                    ->icon('heroicon-o-currency-dollar')
                    ->body("Anggota {$memberName} ({$memberNumber}) melakukan {$type} sebesar Rp {$amount}")
                    ->actions([
                        Action::make('Lihat transaksi')
                            ->label('Lihat transaksi')
                            ->url(
                                $tenant
                                  ? SavingTransactionResource::getUrl('index', ['tenant' => $tenant])
                                  : SavingTransactionResource::getUrl('index')
                            )
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->button()
                            ->markAsRead(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("Transaction notification sent to {$adminUsers->count()} admins for transaction {$transaction->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send transaction notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to cooperative admins about obligation payment
     */
    public static function notifyObligationPayment(SavingObligation $obligation, SavingTransaction $transaction)
    {
        try {
            // Get all admin users for this cooperative using permission-based approach
            $adminUsers = self::getAdminNotificationUsers($obligation->cooperative_id);

            if ($adminUsers->isEmpty()) {
                Log::warning("No admin users found for cooperative {$obligation->cooperative_id}");

                return;
            }

            // Load relationships if not loaded
            if (! $obligation->relationLoaded('member')) {
                $obligation->load('member.user', 'savingType');
            }

            // Get obligation payment details
            $memberName = $obligation->member?->user?->name ?? 'Unknown';
            $memberNumber = $obligation->member?->member_number ?? 'N/A';
            $amount = number_format($transaction->amount, 0, ',', '.');
            $period = self::formatPeriod($obligation->period_year, $obligation->period_month);
            $savingType = $obligation->savingType?->name ?? 'Simpanan';

            // Tentukan tenant slug untuk URL Filament multi-tenant
            $tenant = self::getTenantFromCooperativeId($transaction->cooperative_id);

            // Send Filament notification to each admin
            foreach ($adminUsers as $admin) {
                Notification::make()
                    ->title('Pembayaran Tagihan Wajib')
                    ->icon('heroicon-o-check-circle')
                    ->success()
                    ->body("Anggota {$memberName} ({$memberNumber}) membayar {$savingType} periode {$period} sebesar Rp {$amount}")
                    ->actions([
                        Action::make('Lihat transaksi')
                            ->label('Lihat tagihan')
                            ->url(
                                $tenant
                                  ? SavingTransactionResource::getUrl('index', ['tenant' => $tenant])
                                  : SavingTransactionResource::getUrl('index')
                            )
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->button()
                            ->markAsRead(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("Obligation payment notification sent to {$adminUsers->count()} admins for obligation {$obligation->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send obligation payment notification: '.$e->getMessage());
        }
    }

    /**
     * Get transaction type display
     */
    private static function getTransactionTypeDisplay(string $type): string
    {
        $typeMap = [
            'pokok' => 'setoran pokok',
            'wajib' => 'setoran wajib',
            'sukarela' => 'setoran sukarela',
            'penarikan' => 'penarikan',
            'jasa' => 'jasa simpanan',
        ];

        return $typeMap[$type] ?? $type;
    }

    /** "secara tunai" atau "ke <bank> <nomor>", untuk isi notifikasi penarikan. */
    private static function withdrawalDestination(SavingWithdrawal $withdrawal): string
    {
        $account = $withdrawal->memberBankAccount;

        if ($withdrawal->disbursement_method === 'cash' || ! $account) {
            return 'secara tunai';
        }

        return "ke {$account->bank_name} {$account->account_number}";
    }

    /**
     * Format period display
     */
    private static function formatPeriod(int $year, int $month): string
    {
        $monthNames = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $monthNames[$month].' '.$year;
    }

    /**
     * Send notification to member about transaction confirmation
     */
    public static function notifyMemberTransactionConfirmed($member, $transaction)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($transaction->amount, 0, ',', '.');
            $type = self::getTransactionTypeDisplay($transaction->transaction_type);
            $referenceNumber = $transaction->reference_number;

            Notification::make()
                ->title('Transaksi Dikonfirmasi')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Transaksi {$type} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} telah dikonfirmasi oleh admin")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Transaction confirmation notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send transaction confirmation notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member about transaction rejection
     */
    public static function notifyMemberTransactionRejected($member, $transaction, $reason = null)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($transaction->amount, 0, ',', '.');
            $type = self::getTransactionTypeDisplay($transaction->transaction_type);
            $referenceNumber = $transaction->reference_number;
            $reasonText = $reason ? " Alasan: {$reason}" : '';

            Notification::make()
                ->title('Transaksi Ditolak')
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->body("Transaksi {$type} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} ditolak oleh admin{$reasonText}")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Transaction rejection notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send transaction rejection notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member about successful payment
     */
    public static function notifyMemberPaymentSuccess($member, $transaction, $obligation = null)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($transaction->amount, 0, ',', '.');
            $referenceNumber = $transaction->reference_number;

            if ($obligation) {
                // Payment for obligation
                $period = self::formatPeriod($obligation->period_year, $obligation->period_month);
                $savingType = $obligation->savingType->name ?? 'Simpanan';

                Notification::make()
                    ->title('Pembayaran Berhasil')
                    ->icon('heroicon-o-check-circle')
                    ->success()
                    ->body("Pembayaran {$savingType} periode {$period} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} berhasil diproses")
                    ->sendToDatabase($member->user, isEventDispatched: true);
            } else {
                // Regular deposit
                $type = self::getTransactionTypeDisplay($transaction->transaction_type);

                Notification::make()
                    ->title('Setoran Berhasil')
                    ->icon('heroicon-o-check-circle')
                    ->success()
                    ->body("Setoran {$type} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} berhasil diproses")
                    ->sendToDatabase($member->user, isEventDispatched: true);
            }

            Log::info("Payment success notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send payment success notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to admins about new member registration
     */
    public static function notifyAdminsNewMember($member)
    {
        try {
            // Get admin users (permission-based)
            $admins = self::getAdminNotificationUsers($member->cooperative_id);

            if ($admins->isEmpty()) {
                Log::warning("No admin users found for cooperative {$member->cooperative_id}");

                return;
            }

            // Get tenant slug for URL
            $tenant = self::getTenantFromCooperativeId($member->cooperative_id);

            foreach ($admins as $admin) {
                Notification::make()
                    ->title('Pendaftaran Anggota Baru')
                    ->icon('heroicon-o-user-plus')
                    ->body("Anggota baru '{$member->full_name}' menunggu persetujuan")
                    ->actions([
                        Action::make('view')
                            ->label('Lihat Anggota')
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->url(
                                $tenant
                                  ? MemberResource::getUrl('view', ['tenant' => $tenant, 'record' => $member])
                                  : MemberResource::getUrl('view', ['record' => $member])
                            )
                            ->markAsRead()
                            ->button(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("New member notification sent to {$admins->count()} admins for member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send new member notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to admins about member re-verification
     */
    public static function notifyAdminsMemberReVerification($member)
    {
        try {
            // Get admin users (permission-based)
            $admins = self::getAdminNotificationUsers($member->cooperative_id);

            if ($admins->isEmpty()) {
                Log::warning("No admin users found for cooperative {$member->cooperative_id} when sending re-verification notification");

                return;
            }

            // Get tenant slug for URL
            $tenant = self::getTenantFromCooperativeId($member->cooperative_id);

            $memberName = $member->full_name ?? 'Anggota';
            $memberNumber = $member->member_number ?? 'N/A';

            foreach ($admins as $admin) {
                Notification::make()
                    ->title('Verifikasi Ulang Anggota')
                    ->icon('heroicon-o-arrow-path')
                    ->warning()
                    ->body("Anggota {$memberName} ({$memberNumber}) melakukan verifikasi ulang dan menunggu persetujuan")
                    ->actions([
                        Action::make('view')
                            ->label('Lihat Anggota')
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->url(
                                $tenant
                                  ? MemberResource::getUrl('view', ['tenant' => $tenant, 'record' => $member])
                                  : MemberResource::getUrl('view', ['record' => $member])
                            )
                            ->markAsRead()
                            ->button(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("Member re-verification notification sent to {$admins->count()} admins for member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send member re-verification notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member about approval
     */
    public static function notifyMemberApproved($member)
    {
        try {
            if (! $member->user) {
                return;
            }

            // Cari Simpanan Pokok untuk mendapatkan amount
            $pokokSavingType = SavingType::where('cooperative_id', $member->cooperative_id)
                ->where('name', 'LIKE', '%pokok%')
                ->where('is_active', true)
                ->first();

            $pokokAmount = $pokokSavingType ? number_format($pokokSavingType->minimum_amount, 0, ',', '.') : '0';
            $memberNumber = $member->member_number ?? 'N/A';

            // Send in-app notification
            Notification::make()
                ->title('Pendaftaran Disetujui')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Selamat! Pendaftaran Anda sebagai anggota telah disetujui. Nomor anggota Anda: {$memberNumber}. Rekening simpanan telah dibuat dan Anda memiliki kewajiban Simpanan Pokok sebesar Rp {$pokokAmount}")
                ->sendToDatabase($member->user, isEventDispatched: true);

            // Send email notification
            if ($member->user->email) {
                Mail::to($member->user->email)
                    ->send(new MemberApprovedMail($member, $pokokAmount));

                Log::info("Member approval email sent to {$member->user->email}");
            }

            Log::info("Member approval notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send member approval notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member about rejection
     */
    public static function notifyMemberRejected($member, $reason = null)
    {
        try {
            if (! $member->user) {
                return;
            }

            // Send in-app notification
            Notification::make()
                ->title('Pendaftaran Ditolak')
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->body('Maaf, pendaftaran Anda ditolak'.($reason ? ". Alasan: {$reason}" : ''))
                ->sendToDatabase($member->user, isEventDispatched: true);

            // Send email notification
            if ($member->user->email) {
                Mail::to($member->user->email)
                    ->send(new MemberRejectedMail($member, $reason));

                Log::info("Member rejection email sent to {$member->user->email}");
            }

            Log::info("Member rejection notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send member rejection notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member about obligation release
     */
    public static function notifyMemberObligationReleased($member, $obligation)
    {
        try {
            if (! $member->user) {
                return;
            }

            $period = self::formatPeriod($obligation->period_year, $obligation->period_month);
            $savingType = $obligation->savingType->name ?? 'Simpanan';
            $amount = number_format($obligation->obligated_amount, 0, ',', '.');

            Notification::make()
                ->title('Tagihan Baru Tersedia')
                ->icon('heroicon-o-document-text')
                ->warning()
                ->body("Tagihan {$savingType} periode {$period} sebesar Rp {$amount} telah tersedia untuk dibayar")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Obligation release notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send obligation release notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member when withdrawal request is created
     */
    public static function notifyMemberWithdrawalRequested($member, $withdrawal)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($withdrawal->amount, 0, ',', '.');
            $destination = self::withdrawalDestination($withdrawal);

            Notification::make()
                ->title('Permintaan Penarikan Dibuat')
                ->icon('heroicon-o-banknotes')
                ->info()
                ->body("Permintaan penarikan sebesar Rp {$amount} {$destination} telah dibuat dan sedang menunggu persetujuan")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Withdrawal request notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send withdrawal request notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member when withdrawal request is approved
     */
    public static function notifyMemberWithdrawalApproved($member, $withdrawal)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($withdrawal->amount, 0, ',', '.');
            $destination = self::withdrawalDestination($withdrawal);

            Notification::make()
                ->title('Permintaan Penarikan Disetujui')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Permintaan penarikan sebesar Rp {$amount} {$destination} telah disetujui dan akan segera diproses")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Withdrawal approval notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send withdrawal approval notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member when withdrawal request is rejected
     */
    public static function notifyMemberWithdrawalRejected($member, $withdrawal)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($withdrawal->amount, 0, ',', '.');
            $notes = $withdrawal->approval_notes ? " Alasan: {$withdrawal->approval_notes}" : '';

            Notification::make()
                ->title('Permintaan Penarikan Ditolak')
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->body("Permintaan penarikan sebesar Rp {$amount} telah ditolak{$notes}")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Withdrawal rejection notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send withdrawal rejection notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member when withdrawal is disbursed
     */
    public static function notifyMemberWithdrawalDisbursed($member, $withdrawal)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($withdrawal->amount, 0, ',', '.');
            $destination = self::withdrawalDestination($withdrawal);

            Notification::make()
                ->title('Penarikan Berhasil Dicairkan')
                ->icon('heroicon-o-banknotes')
                ->success()
                ->body("Penarikan sebesar Rp {$amount} telah berhasil dicairkan {$destination}")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Withdrawal disbursement notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send withdrawal disbursement notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member when withdrawal is cancelled
     */
    public static function notifyMemberWithdrawalCancelled($member, $withdrawal)
    {
        try {
            if (! $member->user) {
                return;
            }

            $amount = number_format($withdrawal->amount, 0, ',', '.');

            Notification::make()
                ->title('Permintaan Penarikan Dibatalkan')
                ->icon('heroicon-o-x-mark')
                ->warning()
                ->body("Permintaan penarikan sebesar Rp {$amount} telah dibatalkan")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Withdrawal cancellation notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send withdrawal cancellation notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to admins when member submits resignation request
     */
    public static function notifyAdminsMemberResignationRequested($member, $resignation)
    {
        try {
            // Get all admin users for this cooperative (permission-based)
            $admins = self::getAdminNotificationUsers($member->cooperative_id);

            if ($admins->isEmpty()) {
                Log::warning("No admin users found for cooperative {$member->cooperative_id} when sending resignation request notification");

                return;
            }

            $memberName = $member->full_name ?? ($member->user->name ?? 'Anggota');
            $memberNumber = $member->member_number ?? 'N/A';
            $reason = $resignation->reason ?? '-';

            // Get tenant slug for URL
            $tenant = self::getTenantFromCooperativeId($member->cooperative_id);

            foreach ($admins as $admin) {
                Notification::make()
                    ->title('Pengajuan Pengunduran Diri Anggota')
                    ->icon('heroicon-o-user-minus')
                    ->warning()
                    ->body("Anggota {$memberName} ({$memberNumber}) mengajukan pengunduran diri. Alasan: {$reason}")
                    ->actions([
                        Action::make('view')
                            ->label('Lihat Pengunduran Diri')
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->url(
                                $tenant
                                  ? MemberResignationResource::getUrl('index', ['tenant' => $tenant])
                                  : MemberResignationResource::getUrl('index')
                            )
                            ->markAsRead()
                            ->button(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("Member resignation request notification sent to {$admins->count()} admins for member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send member resignation request notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member when resignation is approved
     */
    public static function notifyMemberResignationApproved($member, $resignation)
    {
        try {
            if (! $member->user) {
                return;
            }

            $resignDate = optional($resignation->resign_date)->format('d-m-Y') ?? now()->format('d-m-Y');

            Notification::make()
                ->title('Pengunduran Diri Disetujui')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Pengajuan pengunduran diri Anda telah disetujui. Tanggal efektif pengunduran diri: {$resignDate}. Saldo simpanan Anda akan dicairkan oleh pengurus koperasi.")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Member resignation approval notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send member resignation approval notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to member when resignation is rejected
     */
    public static function notifyMemberResignationRejected($member, $resignation)
    {
        try {
            if (! $member->user) {
                return;
            }

            $reason = $resignation->approval_notes ? " Alasan: {$resignation->approval_notes}" : '';

            Notification::make()
                ->title('Pengunduran Diri Ditolak')
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->body('Pengajuan pengunduran diri Anda ditolak.'.$reason)
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Member resignation rejection notification sent to member {$member->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send member resignation rejection notification: '.$e->getMessage());
        }
    }

    /**
     * Send notification to admins when new withdrawal request is created
     */
    public static function notifyAdminsNewWithdrawal($withdrawal)
    {
        try {
            // Get admin users (permission-based)
            $admins = self::getAdminNotificationUsers($withdrawal->cooperative_id ?? null);

            if ($admins->isEmpty()) {
                return;
            }

            $member = $withdrawal->member;
            $amount = number_format($withdrawal->amount, 0, ',', '.');
            $destination = self::withdrawalDestination($withdrawal);

            foreach ($admins as $admin) {
                Notification::make()
                    ->title('Permintaan Penarikan Baru')
                    ->icon('heroicon-o-banknotes')
                    ->info()
                    ->body("Anggota {$member->user->name} ({$member->member_number}) mengajukan penarikan sebesar Rp {$amount} {$destination}")
                    ->actions([
                        Action::make('view')
                            ->label('Lihat Permintaan Penarikan')
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->url(route('filament.admin.resources.saving-withdrawals.index', ['tenant' => $withdrawal->member->cooperative->slug]))
                            ->markAsRead()
                            ->button(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("New withdrawal notification sent to {$admins->count()} admins");
        } catch (\Exception $e) {
            Log::error('Failed to send new withdrawal notification to admins: '.$e->getMessage());
        }
    }

    // ==================== LOAN NOTIFICATIONS ====================

    /**
     * Notify admins about new loan application
     */
    public static function notifyAdminsNewLoanApplication($loan): void
    {
        try {
            $member = $loan->member;
            $loanType = $loan->loanType;
            $amount = number_format($loan->amount, 0, ',', '.');

            // Get cooperative admins (permission-based)
            $admins = self::getAdminNotificationUsers($member->cooperative_id);

            foreach ($admins as $admin) {
                Notification::make()
                    ->title('Pengajuan Pinjaman Baru')
                    ->icon('heroicon-o-document-text')
                    ->info()
                    ->body("Anggota {$member->user->name} ({$member->member_number}) mengajukan pinjaman {$loanType->name} sebesar Rp {$amount}")
                    ->actions([
                        Action::make('view')
                            ->label('Lihat Pinjaman')
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->url(route('filament.admin.resources.loans.view', ['record' => $loan->id, 'tenant' => $loan->member->cooperative->slug]))
                            ->markAsRead()
                            ->button(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("New loan application notification sent to {$admins->count()} admins");
        } catch (\Exception $e) {
            Log::error('Failed to send loan application notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan is approved
     */
    public static function notifyMemberLoanApproved($loan): void
    {
        try {
            $member = $loan->member;

            // Check if member has user account
            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan approved notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $amount = number_format($loan->amount, 0, ',', '.');

            Notification::make()
                ->title('Pinjaman Disetujui')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body($loan->isAmountCorrected()
                    ? "Pengajuan pinjaman {$loanType->name} sebesar Rp ".number_format((float) $loan->requested_amount, 0, ',', '.')." dengan nomor {$loan->loan_number} disetujui sebesar Rp {$amount}"
                    : "Pengajuan pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor {$loan->loan_number} telah disetujui")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan approved notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan approved notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan is rejected
     */
    public static function notifyMemberLoanRejected($loan): void
    {
        try {
            $member = $loan->member;

            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan rejected notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $amount = number_format($loan->amount, 0, ',', '.');

            Notification::make()
                ->title('Pinjaman Ditolak')
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->body("Pengajuan pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor {$loan->loan_number} telah ditolak")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan rejected notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan rejected notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan is disbursed (active)
     */
    public static function notifyMemberLoanDisbursed($loan): void
    {
        try {
            $member = $loan->member;

            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan disbursed notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $amount = number_format($loan->amount, 0, ',', '.');
            $bankName = $loan->memberBankAccount->bank_name ?? 'Bank';
            $accountNumber = $loan->memberBankAccount->account_number ?? '';

            Notification::make()
                ->title('Pinjaman Dicairkan')
                ->icon('heroicon-o-banknotes')
                ->success()
                ->body("Pinjaman {$loanType->name} sebesar Rp {$amount} telah dicairkan ke {$bankName} {$accountNumber}")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan disbursed notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan disbursed notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan is cancelled
     */
    public static function notifyMemberLoanCancelled($loan): void
    {
        try {
            $member = $loan->member;

            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan cancelled notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $amount = number_format($loan->amount, 0, ',', '.');

            Notification::make()
                ->title('Pinjaman Dibatalkan')
                ->icon('heroicon-o-x-mark')
                ->warning()
                ->body("Pengajuan pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor {$loan->loan_number} telah dibatalkan")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan cancelled notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan cancelled notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan is completed
     */
    public static function notifyMemberLoanCompleted($loan): void
    {
        try {
            $member = $loan->member;

            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan completed notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $amount = number_format($loan->amount, 0, ',', '.');

            Notification::make()
                ->title('Pinjaman Lunas')
                ->icon('heroicon-o-check-badge')
                ->success()
                ->body("Pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor {$loan->loan_number} telah lunas")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan completed notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan completed notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan is defaulted
     */
    public static function notifyMemberLoanDefaulted($loan): void
    {
        try {
            $member = $loan->member;

            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan defaulted notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $amount = number_format($loan->amount, 0, ',', '.');

            Notification::make()
                ->title('Pinjaman Macet')
                ->icon('heroicon-o-exclamation-triangle')
                ->danger()
                ->body("Pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor {$loan->loan_number} telah dinyatakan macet")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan defaulted notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan defaulted notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan payment is confirmed
     */
    public static function notifyMemberLoanPaymentConfirmed($loan, $payment): void
    {
        try {
            $member = $loan->member;

            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan payment confirmed notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $schedule = $payment->loanSchedule;

            $amount = number_format($payment->amount, 0, ',', '.');
            $referenceNumber = $payment->reference_number;
            $installmentNumber = $schedule->installment_number;

            Notification::make()
                ->title('Pembayaran Angsuran Dikonfirmasi')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Pembayaran angsuran ke-{$installmentNumber} pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} telah dikonfirmasi")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan payment confirmed notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan payment confirmed notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when loan payment is rejected
     */
    public static function notifyMemberLoanPaymentRejected($loan, $payment, $rejectionNotes): void
    {
        try {
            $member = $loan->member;

            if (! $member || ! $member->user) {
                Log::warning("Cannot send loan payment rejected notification: Member or user not found for loan #{$loan->id}");

                return;
            }

            $loanType = $loan->loanType;
            $schedule = $payment->loanSchedule;

            $amount = number_format($payment->amount, 0, ',', '.');
            $referenceNumber = $payment->reference_number;
            $installmentNumber = $schedule->installment_number;

            Notification::make()
                ->title('Pembayaran Angsuran Ditolak')
                ->icon('heroicon-o-x-circle')
                ->danger()
                ->body("Pembayaran angsuran ke-{$installmentNumber} pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber} telah ditolak. Alasan: {$rejectionNotes}")
                ->sendToDatabase($member->user, isEventDispatched: true);

            Log::info("Loan payment rejected notification sent to member {$member->member_number}");
        } catch (\Exception $e) {
            Log::error('Failed to send loan payment rejected notification: '.$e->getMessage());
        }
    }

    /**
     * Notify admins when new loan payment is created
     */
    public static function notifyAdminsNewLoanPayment($payment): void
    {
        try {
            $loan = $payment->loan;
            $member = $loan->member;
            $loanType = $loan->loanType;
            $schedule = $payment->loanSchedule;

            $amount = number_format($payment->amount, 0, ',', '.');
            $referenceNumber = $payment->reference_number;
            $installmentNumber = $schedule->installment_number;

            // Get admin users (permission-based)
            $admins = self::getAdminNotificationUsers($member->cooperative_id);

            foreach ($admins as $admin) {
                Notification::make()
                    ->title('Pembayaran Angsuran Baru')
                    ->icon('heroicon-o-banknotes')
                    ->info()
                    ->body("{$member->full_name} ({$member->member_number}) melakukan pembayaran angsuran ke-{$installmentNumber} pinjaman {$loanType->name} sebesar Rp {$amount} dengan nomor referensi {$referenceNumber}")
                    ->actions([
                        Action::make('view')
                            ->label('Lihat Pembayaran')
                            ->icon('heroicon-o-eye')
                            ->color('info')
                            ->url(route('filament.admin.resources.loan-payments.view', ['record' => $payment->id, 'tenant' => $loan->member->cooperative->slug]))
                            ->button()
                            ->markAsRead(),
                    ])
                    ->sendToDatabase($admin, isEventDispatched: true);
            }

            Log::info("New loan payment notification sent to {$admins->count()} admins");
        } catch (\Exception $e) {
            Log::error('Failed to send new loan payment notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when their order is delivered
     */
    public static function notifyMemberOrderDelivered(Order $order): void
    {
        try {
            // Load relationships if not loaded
            $recipient = $order->recipientUser();
            if (! $recipient) {
                Log::warning("Cannot send order delivered notification: recipient not found for order #{$order->id}");

                return;
            }

            $orderNumber = $order->order_number;
            $totalAmount = number_format($order->total_amount, 0, ',', '.');

            Notification::make()
                ->title('Pesanan Sampai!')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Pesanan Anda #{$orderNumber} telah sampai dengan total Rp {$totalAmount}")
                ->sendToDatabase($recipient, isEventDispatched: true);

            Log::info("Order delivered notification sent for order #{$order->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send order delivered notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when their order is confirmed by admin
     */
    public static function notifyMemberOrderConfirmed(Order $order): void
    {
        try {
            // Load relationships if not loaded
            $recipient = $order->recipientUser();
            if (! $recipient) {
                Log::warning("Cannot send order confirmed notification: recipient not found for order #{$order->id}");

                return;
            }

            $orderNumber = $order->order_number;
            $totalAmount = number_format($order->total_amount, 0, ',', '.');

            Notification::make()
                ->title('Pesanan Dikonfirmasi')
                ->icon('heroicon-o-check-circle')
                ->success()
                ->body("Pesanan Anda #{$orderNumber} telah dikonfirmasi dan sedang diproses. Total: Rp {$totalAmount}")
                ->sendToDatabase($recipient, isEventDispatched: true);

            Log::info("Order confirmed notification sent for order #{$order->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send order confirmed notification: '.$e->getMessage());
        }
    }

    /**
     * Notify member when their order delivery is put on hold
     */
    public static function notifyMemberOrderOnHold(Order $order, ?string $notes = null): void
    {
        try {
            // Load relationships if not loaded
            $recipient = $order->recipientUser();
            if (! $recipient) {
                Log::warning("Cannot send order on hold notification: recipient not found for order #{$order->id}");

                return;
            }

            $orderNumber = $order->order_number;
            $reason = $notes ? ". Alasan: {$notes}" : '';

            Notification::make()
                ->title('Pengiriman Ditunda')
                ->icon('heroicon-o-clock')
                ->warning()
                ->body("Pengiriman pesanan Anda #{$orderNumber} ditunda sementara{$reason}")
                ->sendToDatabase($recipient, isEventDispatched: true);

            Log::info("Order on hold notification sent for order #{$order->id}");
        } catch (\Exception $e) {
            Log::error('Failed to send order on hold notification: '.$e->getMessage());
        }
    }

    /**
     * Beri tahu admin bahwa jurnal otomatis pinjaman gagal dibuat (mis. akun COA belum ada).
     */
    public static function notifyAdminsLoanJournalFailed(int $cooperativeId, string $context, string $number): void
    {
        try {
            $admins = self::getAdminNotificationUsers($cooperativeId);

            foreach ($admins as $admin) {
                Notification::make()
                    ->title('Jurnal Otomatis Pinjaman Gagal')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->danger()
                    ->body("Jurnal otomatis {$context} {$number} gagal dibuat. Periksa akun Kas/Bank (1101/1102), Pinjaman Anggota (1109), Jasa Pinjaman (4109), dan Pendapatan Lainnya (4205) di Bagan Akun, lalu buat jurnal secara manual bila perlu.")
                    ->sendToDatabase($admin, isEventDispatched: true);
            }
        } catch (\Exception $e) {
            Log::error('Failed to send loan journal failure notification: '.$e->getMessage());
        }
    }
}
