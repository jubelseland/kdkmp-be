<?php

namespace App\Filament\Resources\MemberReceivables\Actions;

use App\Models\Member;
use App\Models\MemberReceivable;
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
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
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
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Terima pembayaran')
            ->fillForm(fn (): array => [
                'member_id' => $memberId,
                'method' => MemberReceivablePayment::METHOD_CASH,
                // Kunci idempoten per pembukaan form: klik ganda atau kirim ulang hanya tercatat sekali.
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->schema([
                Hidden::make('idempotency_key'),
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
                ViewComponent::make('filament.member-credit.open-receivables')
                    ->viewData(fn (Get $get): array => [
                        'receivables' => $get('member_id')
                            ? MemberReceivable::query()
                                ->where('member_id', $get('member_id'))
                                ->where('cooperative_id', self::cooperativeId())
                                ->open()
                                ->with('posTransaction')
                                ->orderBy('transaction_date')
                                ->orderBy('id')
                                ->get()
                            : collect(),
                    ])
                    ->visible(fn (Get $get): bool => filled($get('member_id'))),
                TextInput::make('amount')
                    ->label('Jumlah bayar')
                    ->prefix('Rp')
                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->helperText('Boleh bayar sebagian; tagihan tertua dilunasi dulu.'),
                Select::make('method')
                    ->label('Metode')
                    ->options(MemberReceivablePayment::methodLabels())
                    ->required()
                    ->live(),
                Text::make(fn (Get $get): string => self::methodHint($get('method'), $get('member_id')))
                    ->color('gray'),
                TextInput::make('reference')
                    ->label('No. referensi transfer')
                    ->maxLength(100)
                    ->required(fn (Get $get): bool => $get('method') === MemberReceivablePayment::METHOD_BANK_TRANSFER)
                    ->visible(fn (Get $get): bool => $get('method') === MemberReceivablePayment::METHOD_BANK_TRANSFER),
                Textarea::make('notes')
                    ->label('Catatan')
                    ->rows(2)
                    ->maxLength(500),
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

    private static function methodHint(?string $method, mixed $memberId): string
    {
        if ($method === MemberReceivablePayment::METHOD_BANK_TRANSFER) {
            return 'Transfer dicatat menunggu konfirmasi. Sisa tagihan berkurang setelah dana dipastikan masuk rekening koperasi.';
        }

        if ($method === MemberReceivablePayment::METHOD_SAVING_DEDUCTION) {
            $member = $memberId ? Member::query()->where('cooperative_id', self::cooperativeId())->find($memberId) : null;

            if (! $member) {
                return 'Pilih anggota untuk melihat saldo Simpanan Sukarela.';
            }

            $info = app(MemberCreditService::class)->savingsDeductionInfo($member);
            $rupiah = fn (float $amount): string => 'Rp '.number_format($amount, 0, ',', '.');

            if (! $info['has_consent']) {
                return 'Anggota belum memberi persetujuan tertulis potong simpanan. Catat dulu di halaman Limit anggota.';
            }

            return $info['has_account']
                ? "Persetujuan: {$info['consent_reference']}. Saldo Simpanan Sukarela {$rupiah($info['balance'])}, sisa minimal {$rupiah($info['minimum'])}, paling banyak dipotong {$rupiah($info['available'])}."
                : 'Anggota belum punya rekening Simpanan Sukarela.';
        }

        return self::currentShiftId()
            ? 'Uang tunai masuk ke laci shift kasir Anda.'
            : 'Anda tidak punya shift kasir terbuka; uang tunai dicatat ke kas koperasi.';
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
