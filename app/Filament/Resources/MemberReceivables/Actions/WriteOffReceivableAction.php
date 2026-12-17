<?php

namespace App\Filament\Resources\MemberReceivables\Actions;

use App\Models\ChartOfAccount;
use App\Models\MemberReceivable;
use App\Models\User;
use App\Services\MemberCreditService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Hapus buku piutang macet (keputusan A13): hanya bendahara, dengan nomor keputusan pengurus,
 * alasan, dan akun beban yang ditentukan bendahara.
 */
class WriteOffReceivableAction
{
    public static function make(): Action
    {
        return Action::make('writeOffReceivable')
            ->label('Hapus buku')
            ->icon(Heroicon::OutlinedArchiveBoxXMark)
            ->color('danger')
            ->authorize('writeOff')
            ->visible(fn (MemberReceivable $record): bool => $record->isOpen())
            ->modalHeading('Hapus buku piutang')
            ->modalDescription(fn (MemberReceivable $record): string => 'Sisa tagihan Rp '.number_format((float) $record->outstanding_amount, 0, ',', '.')
                .' milik '.$record->member?->full_name.' akan dibebankan. Tindakan ini tidak bisa dibatalkan dari aplikasi.')
            ->schema([
                TextInput::make('decision_ref')
                    ->label('Nomor keputusan pengurus')
                    ->required()
                    ->maxLength(100),
                Select::make('expense_account_id')
                    ->label('Akun beban piutang tak tertagih')
                    ->options(fn (MemberReceivable $record): array => ChartOfAccount::query()
                        ->forCooperative((int) $record->cooperative_id)
                        ->where('account_type', 'expense')
                        ->where('is_active', true)
                        ->orderBy('code')
                        ->get()
                        ->mapWithKeys(fn (ChartOfAccount $account): array => [$account->id => "{$account->code} - {$account->name}"])
                        ->all())
                    ->searchable()
                    ->required(),
                Textarea::make('reason')
                    ->label('Alasan')
                    ->rows(3)
                    ->maxLength(500)
                    ->required(),
            ])
            ->modalSubmitActionLabel('Hapus buku')
            ->action(function (MemberReceivable $record, array $data, Action $action): void {
                $user = Auth::user();
                abort_unless($user instanceof User, 403);

                try {
                    app(MemberCreditService::class)->writeOff($record, $user, (string) $data['reason'], (string) $data['decision_ref'], (int) $data['expense_account_id']);
                } catch (\RuntimeException $e) {
                    Notification::make()->title('Gagal hapus buku')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Piutang dihapus buku')->success()->send();
            });
    }
}
