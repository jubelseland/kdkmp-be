<?php

namespace App\Filament\Resources\MemberReceivables\Actions;

use App\Models\Member;
use App\Models\MemberReceivablePayment;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Services\MemberReceivablePaymentReceiptBuilder;
use App\Services\PosShiftService;
use App\Support\SafePermission;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Terima pelunasan belanja kredit anggota. Dipakai di panel (Piutang Anggota) dan di layar kasir.
 *
 * Tunai langsung mengurangi tagihan tertua dulu dan, bila kasir punya shift terbuka, menambah uang di laci.
 * Transfer dicatat menunggu konfirmasi; tagihan berkurang setelah dikonfirmasi.
 */
class ReceivePaymentAction
{
    public static function make(string $name = 'receiveCreditPayment', ?int $memberId = null): Action
    {
        return Action::make($name)
            ->label('Terima pelunasan')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('primary')
            ->visible(fn (): bool => ($user = Auth::user()) instanceof User
                && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_RECEIVE_PAYMENT]))
            ->modalHeading('Terima pelunasan kredit anggota')
            ->modalWidth('2xl')
            ->extraModalWindowAttributes(['class' => 'pay-modal'], merge: true)
            ->modalCancelActionLabel('Batal')
            ->modalSubmitActionLabel('Terima pembayaran')
            ->fillForm(fn (): array => [
                'member_id' => $memberId,
                'method' => MemberReceivablePayment::METHOD_CASH,
                // Kunci idempoten per pembukaan form: klik ganda atau kirim ulang hanya tercatat sekali.
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->schema([
                Hidden::make('idempotency_key'),
                ViewComponent::make('filament.member-credit.payment-styles'),
                Select::make('member_id')
                    ->label('Anggota')
                    ->searchable()
                    ->required()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search): array => self::membersWithDebt()
                        ->where(fn ($query) => $query->where('full_name', 'like', '%'.addcslashes($search, '%_\\').'%')
                            ->orWhere('member_number', 'like', '%'.addcslashes($search, '%_\\').'%'))
                        ->limit(20)
                        ->get()
                        ->mapWithKeys(fn (Member $member): array => [$member->id => "{$member->full_name} · {$member->member_number}"])
                        ->all())
                    ->getOptionLabelUsing(fn ($value): ?string => ($member = self::membersWithDebt(onlyWithDebt: false)->find($value))
                        ? "{$member->full_name} · {$member->member_number}"
                        : null)
                    ->options(fn (): array => self::membersWithDebt()
                        ->orderBy('full_name')
                        ->limit(20)
                        ->get()
                        ->mapWithKeys(fn (Member $member): array => [$member->id => "{$member->full_name} · {$member->member_number}"])
                        ->all()),
                // Satu ringkasan sederhana: sisa piutang (dan saldo simpanan hanya bila Potong Simpanan).
                ViewComponent::make('filament.member-credit.payment-summary')
                    ->viewData(fn (Get $get): array => self::viewData($get))
                    ->visible(fn (Get $get): bool => self::selectedMember($get('member_id')) !== null),
                TextInput::make('amount')
                    ->label('Jumlah bayar')
                    ->prefix('Rp')
                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->live(debounce: 500)
                    ->extraInputAttributes(['style' => 'font-size:1.125rem;font-weight:600'])
                    ->helperText('Boleh bayar sebagian.')
                    ->suffixAction(
                        Action::make('payAll')
                            ->label('Bayar semua')
                            ->icon(Heroicon::OutlinedCheckCircle)
                            ->visible(fn (Get $get): bool => self::maxPayable($get) > 0)
                            ->action(fn (Get $get, Set $set) => $set('amount', self::maxPayable($get))),
                    )
                    ->rules([
                        fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                            $member = self::selectedMember($get('member_id'));

                            if (! $member) {
                                return;
                            }

                            $error = app(MemberCreditService::class)->previewPayment($member, self::parseAmount($value), (string) $get('method'))['error'];

                            if ($error !== null) {
                                $fail($error);
                            }
                        },
                    ]),
                // Hasil dalam satu kalimat, peringatan shift, dan rincian tagihan yang bisa dibuka.
                ViewComponent::make('filament.member-credit.payment-result')
                    ->viewData(fn (Get $get): array => self::viewData($get) + ['noShift' => ! self::currentShiftId()])
                    ->visible(fn (Get $get): bool => self::selectedMember($get('member_id')) !== null),
                ToggleButtons::make('method')
                    ->label('Cara bayar')
                    ->options(array_intersect_key(self::methodButtonLabels(), MemberReceivablePayment::selectableMethodLabels()))
                    ->icons([
                        MemberReceivablePayment::METHOD_CASH => Heroicon::OutlinedBanknotes,
                        MemberReceivablePayment::METHOD_BANK_TRANSFER => Heroicon::OutlinedBuildingLibrary,
                        MemberReceivablePayment::METHOD_SAVING_DEDUCTION => Heroicon::OutlinedWallet,
                    ])
                    ->inline()
                    ->required()
                    ->live(),
                TextInput::make('reference')
                    ->label('Nomor bukti transfer')
                    ->helperText('Tulis nomor yang tertera di bukti transfer.')
                    ->maxLength(100)
                    ->required(fn (Get $get): bool => $get('method') === MemberReceivablePayment::METHOD_BANK_TRANSFER)
                    ->visible(fn (Get $get): bool => $get('method') === MemberReceivablePayment::METHOD_BANK_TRANSFER),
                // Catatan opsional: hanya tautan kecil; kolomnya dibuka bila diklik dan isinya tetap tersimpan saat ditutup.
                Group::make([
                    ViewComponent::make('filament.member-credit.payment-notes-toggle'),
                    Textarea::make('notes')
                        ->label('Catatan (boleh dikosongkan)')
                        ->rows(2)
                        ->maxLength(500)
                        ->extraFieldWrapperAttributes(['x-show' => 'open', 'x-cloak' => true]),
                ])->extraAttributes(['x-data' => '{ open: false, hasNote: false }']),
            ])
            ->action(function (array $data, Action $action, $livewire): void {
                $user = Auth::user();
                abort_unless($user instanceof User && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_RECEIVE_PAYMENT]), 403);

                $member = Member::query()->where('cooperative_id', self::cooperativeId())->find($data['member_id']);

                if (! $member) {
                    Notification::make()->title('Anggota tidak ditemukan')->danger()->send();
                    $action->halt();
                }

                $shift = $user->cooperative_id ? app(PosShiftService::class)->currentShift($user) : null;

                try {
                    $payment = app(MemberCreditService::class)->receivePayment(
                        $member,
                        (float) $data['amount'],
                        (string) $data['method'],
                        $user,
                        $data['idempotency_key'] ?? null,
                        $data['reference'] ?? null,
                        $data['notes'] ?? null,
                        $shift,
                    );
                } catch (\RuntimeException $e) {
                    Notification::make()->title('Pembayaran tidak dicatat')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()
                    ->title($payment->status === MemberReceivablePayment::STATUS_PENDING ? 'Transfer dicatat, menunggu konfirmasi' : 'Pembayaran diterima')
                    ->body("{$payment->payment_number} · Rp ".number_format((float) $payment->amount, 0, ',', '.'))
                    ->success()
                    ->send();

                // Bukti pelunasan langsung dikirim ke printer Bluetooth kasir.
                if (method_exists($livewire, 'dispatch')) {
                    $livewire->dispatch('doPrintReport', report: app(MemberReceivablePaymentReceiptBuilder::class)->buildFor($payment));
                }
            });
    }

    /** Label tombol cara bayar, singkat dan sederhana. */
    private static function methodButtonLabels(): array
    {
        return [
            MemberReceivablePayment::METHOD_CASH => 'Tunai',
            MemberReceivablePayment::METHOD_BANK_TRANSFER => 'Transfer',
            MemberReceivablePayment::METHOD_SAVING_DEDUCTION => 'Potong Simpanan',
        ];
    }

    /** Data untuk tampilan ringkasan dan hasil; dihitung ulang setiap anggota, jumlah, atau cara bayar berubah. */
    private static function viewData(Get $get): array
    {
        $member = self::selectedMember($get('member_id'));

        return $member ? [
            'member' => $member,
            'method' => (string) $get('method'),
            'preview' => app(MemberCreditService::class)->previewPayment($member, self::parseAmount($get('amount')), (string) $get('method')),
        ] : [];
    }

    /** Jumlah terbesar yang boleh dibayar untuk anggota dan cara bayar yang dipilih (untuk tombol Bayar semua). */
    private static function maxPayable(Get $get): float
    {
        $member = self::selectedMember($get('member_id'));

        return $member
            ? app(MemberCreditService::class)->previewPayment($member, 0, (string) $get('method'))['max_amount']
            : 0.0;
    }

    private static function selectedMember(mixed $memberId): ?Member
    {
        return filled($memberId)
            ? Member::query()->where('cooperative_id', self::cooperativeId())->find($memberId)
            : null;
    }

    /** Jumlah bayar dari isian form: angka biasa, atau teks bertitik ribuan seperti "75.000". */
    private static function parseAmount(mixed $value): float
    {
        if (is_string($value) && preg_match('/^\d{1,3}(\.\d{3})+$|,/', $value)) {
            return (float) preg_replace('/\D/', '', explode(',', $value)[0]);
        }

        return is_numeric($value) ? max(0, (float) $value) : 0.0;
    }

    private static function cooperativeId(): ?int
    {
        $tenant = Filament::getTenant();

        return $tenant ? (int) $tenant->getKey() : Auth::user()?->cooperative_id;
    }

    private static function currentShiftId(): ?int
    {
        $user = Auth::user();

        return $user instanceof User && $user->cooperative_id
            ? app(PosShiftService::class)->currentShift($user)?->id
            : null;
    }

    private static function membersWithDebt(bool $onlyWithDebt = true)
    {
        return Member::query()
            ->where('cooperative_id', self::cooperativeId())
            ->when($onlyWithDebt, fn ($query) => $query->whereHas('receivables', fn ($receivables) => $receivables->open()));
    }
}
