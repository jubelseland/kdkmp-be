<?php

namespace App\Filament\Resources\MemberReceivables\Pages;

use App\Filament\Resources\MemberReceivables\MemberCreditNavigation;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\SafePermission;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaturan limit belanja kredit per anggota (keputusan A2): diisi pengurus toko, awalnya Rp0.
 * Bisa diubah satu per satu atau banyak sekaligus; setiap perubahan dicatat dengan pengubah dan alasannya.
 */
class ManageCreditLimits extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = MemberReceivableResource::class;

    protected string $view = 'filament.member-credit.table-page';

    protected static ?string $title = 'Limit Kredit Anggota';

    public static function canAccess(array $parameters = []): bool
    {
        $user = Auth::user();

        return $user instanceof User && SafePermission::userCanAny($user, [
            MemberCreditService::PERMISSION_MANAGE_LIMIT,
            MemberCreditService::PERMISSION_VIEW_REPORT,
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('minimumSavings')
                ->label('Saldo minimal simpanan')
                ->icon('heroicon-o-lock-closed')
                ->color('gray')
                ->visible(fn (): bool => self::canManage())
                ->modalHeading('Saldo minimal Simpanan Sukarela')
                ->modalDescription('Jumlah yang harus tetap tersisa di Simpanan Sukarela anggota saat saldonya dipotong untuk melunasi belanja kredit.')
                ->fillForm(fn (): array => ['minimum' => app(MemberCreditService::class)->minimumSavingsBalance((int) Filament::getTenant()?->getKey())])
                ->schema([
                    TextInput::make('minimum')
                        ->label('Saldo minimal yang disisakan')
                        ->prefix('Rp')
                        ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    app(MemberCreditService::class)->setMinimumSavingsBalance((int) Filament::getTenant()?->getKey(), (float) $data['minimum']);

                    Notification::make()->title('Saldo minimal diperbarui')->success()->send();
                }),
            ...MemberCreditNavigation::actions(current: 'limits'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Member::query()
                ->where('cooperative_id', Filament::getTenant()?->getKey())
                ->with('creditLimitUpdater')
                ->withExists(['creditConsents as has_consent' => fn (Builder $query) => $query->active()])
                ->withSum(['receivables as used_credit' => fn (Builder $query) => $query->open()], 'outstanding_amount'))
            ->defaultSort('full_name')
            ->columns([
                TextColumn::make('full_name')
                    ->label('Anggota')
                    ->description(fn (Member $record): string => (string) $record->member_number)
                    ->searchable(['full_name', 'member_number'])
                    ->sortable(),
                TextColumn::make('membership_status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'active' => 'Aktif',
                        'pending' => 'Menunggu',
                        'inactive' => 'Nonaktif',
                        'suspended' => 'Dibekukan',
                        'resigned' => 'Keluar',
                        default => (string) $state,
                    })
                    ->color(fn (?string $state): string => $state === 'active' ? 'success' : 'gray'),
                TextColumn::make('credit_limit')
                    ->label('Limit')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('used_credit')
                    ->label('Terpakai')
                    ->money('IDR', decimalPlaces: 0)
                    ->default(0)
                    ->alignEnd(),
                TextColumn::make('available_credit')
                    ->label('Sisa')
                    ->state(fn (Member $record): float => max(0, (float) $record->credit_limit - (float) $record->used_credit))
                    ->money('IDR', decimalPlaces: 0)
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('has_consent')
                    ->label('Potong simpanan')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Disetujui' : 'Belum')
                    ->color(fn ($state): string => $state ? 'success' : 'gray')
                    ->toggleable(),
                TextColumn::make('creditLimitUpdater.name')
                    ->label('Pengubah terakhir')
                    ->description(fn (Member $record): ?string => $record->credit_limit_updated_at?->format('d M Y H:i'))
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('membership_status')
                    ->label('Status anggota')
                    ->options(['active' => 'Aktif', 'inactive' => 'Nonaktif', 'suspended' => 'Dibekukan', 'resigned' => 'Keluar', 'pending' => 'Menunggu'])
                    ->default('active'),
                TernaryFilter::make('has_limit')
                    ->label('Limit')
                    ->placeholder('Semua')
                    ->trueLabel('Punya limit')
                    ->falseLabel('Belum punya limit')
                    ->queries(
                        true: fn (Builder $query) => $query->where('credit_limit', '>', 0),
                        false: fn (Builder $query) => $query->where('credit_limit', '<=', 0),
                    ),
            ])
            ->recordActions([
                Action::make('setLimit')
                    ->label('Ubah limit')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (): bool => self::canManage())
                    ->fillForm(fn (Member $record): array => ['credit_limit' => (float) $record->credit_limit])
                    ->schema(self::limitSchema())
                    ->action(fn (Member $record, array $data) => self::applyLimit(collect([$record]), $data)),
                Action::make('recordConsent')
                    ->label('Catat persetujuan potong simpanan')
                    ->icon('heroicon-o-document-check')
                    ->visible(fn (): bool => self::canManage())
                    ->modalHeading('Persetujuan tertulis potong simpanan')
                    ->modalDescription('Anggota harus menyetujui secara tertulis agar Simpanan Sukarelanya boleh dipotong untuk melunasi belanja kredit. Simpan berkas aslinya; di sini dicatat nomornya.')
                    ->fillForm(fn (): array => ['consent_date' => now()->toDateString()])
                    ->schema([
                        TextInput::make('reference')
                            ->label('Nomor / keterangan dokumen')
                            ->placeholder('Contoh: Formulir PS-014/2026')
                            ->required()
                            ->maxLength(150),
                        DatePicker::make('consent_date')
                            ->label('Tanggal persetujuan')
                            ->maxDate(now())
                            ->required(),
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(function (Member $record, array $data): void {
                        $user = Auth::user();
                        abort_unless($user instanceof User && self::canManage(), 403);

                        app(MemberCreditService::class)->recordConsent($record, $user, (string) $data['reference'], Carbon::parse($data['consent_date']), $data['notes'] ?? null);

                        Notification::make()->title('Persetujuan tercatat')->success()->send();
                    }),
                Action::make('revokeConsent')
                    ->label('Cabut persetujuan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Member $record): bool => self::canManage() && (bool) $record->has_consent)
                    ->modalHeading('Cabut persetujuan potong simpanan')
                    ->schema([
                        Textarea::make('reason')->label('Alasan pencabutan')->rows(2)->maxLength(500)->required(),
                    ])
                    ->action(function (Member $record, array $data): void {
                        $user = Auth::user();
                        abort_unless($user instanceof User && self::canManage(), 403);

                        $consent = app(MemberCreditService::class)->activeConsent((int) $record->id);

                        if ($consent) {
                            app(MemberCreditService::class)->revokeConsent($consent, $user, (string) $data['reason']);
                        }

                        Notification::make()->title('Persetujuan dicabut')->success()->send();
                    }),
                Action::make('card')
                    ->label('Kartu piutang')
                    ->icon('heroicon-o-identification')
                    ->url(fn (Member $record): string => MemberReceivableResource::getUrl('card', ['member' => $record->id])),
            ])
            ->toolbarActions([
                BulkAction::make('bulkSetLimit')
                    ->label('Ubah limit terpilih')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (): bool => self::canManage())
                    ->schema(self::limitSchema())
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => self::applyLimit($records, $data)),
            ]);
    }

    /**
     * @return array<int, Component|Field>
     */
    private static function limitSchema(): array
    {
        return [
            TextInput::make('credit_limit')
                ->label('Limit kredit')
                ->prefix('Rp')
                ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                ->numeric()
                ->minValue(0)
                ->required()
                ->helperText('Isi 0 untuk menutup belanja kredit anggota.'),
            Textarea::make('reason')
                ->label('Alasan perubahan')
                ->rows(2)
                ->maxLength(500)
                ->required(),
        ];
    }

    private static function canManage(): bool
    {
        $user = Auth::user();

        return $user instanceof User && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_MANAGE_LIMIT]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Member>  $members
     * @param  array<string, mixed>  $data
     */
    private static function applyLimit(\Illuminate\Support\Collection $members, array $data): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User && self::canManage(), 403);

        $service = app(MemberCreditService::class);

        foreach ($members as $member) {
            $service->setLimit($member, (float) $data['credit_limit'], $user, (string) ($data['reason'] ?? ''));
        }

        Notification::make()
            ->title('Limit diperbarui')
            ->body($members->count().' anggota: Rp '.number_format((float) $data['credit_limit'], 0, ',', '.'))
            ->success()
            ->send();
    }
}
