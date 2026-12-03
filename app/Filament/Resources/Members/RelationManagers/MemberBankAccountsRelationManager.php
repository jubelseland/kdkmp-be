<?php

namespace App\Filament\Resources\Members\RelationManagers;

use App\Exceptions\MemberBankAccountOperationException;
use App\Models\MemberBankAccount;
use App\Services\MemberBankAccountService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\View;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Tab Rekening Bank pada halaman Ubah dan Lihat anggota, ditampilkan sebagai kartu. Perubahan lewat
 * {@see MemberBankAccountService}, sama seperti API: satu rekening utama, rekening utama harus aktif,
 * tidak ada duplikat, dan rekening aktif terakhir atau yang dipakai penarikan tidak bisa dihapus.
 */
class MemberBankAccountsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberBankAccounts';

    protected static ?string $title = 'Rekening Bank';

    protected static ?string $modelLabel = 'rekening bank';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedBuildingLibrary;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Rekening Bank';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('bank_name')
                ->label('Nama Bank')
                ->placeholder('Contoh: BCA')
                ->maxLength(100)
                ->required(),
            TextInput::make('account_number')
                ->label('Nomor Rekening')
                ->placeholder('Contoh: 1234567890')
                ->maxLength(50)
                ->required(),
            TextInput::make('account_holder_name')
                ->label('Nama Pemegang Rekening')
                ->placeholder('Contoh: John Doe')
                ->maxLength(255)
                ->required(),
            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true),
            Toggle::make('is_primary')
                ->label('Rekening Utama')
                ->default(false),
            Textarea::make('description')
                ->label('Keterangan')
                ->placeholder('Contoh: Rekening untuk penarikan simpanan, pencairan pinjaman, dll.')
                ->rows(3)
                ->maxLength(500),
        ])->columns(1);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('bank_name')
            ->columns([
                // Kartu rekening: kotak inisial bank, nama, lencana Utama/Nonaktif, nomor yang bisa disalin.
                View::make('filament.members.bank-account-card'),
            ])
            ->contentGrid(['default' => 1, 'md' => 2, 'xl' => 3])
            ->paginated(false)
            ->defaultSort('is_primary', 'desc')
            ->emptyStateHeading('Belum ada rekening bank')
            ->emptyStateDescription('Tambahkan rekening untuk penarikan simpanan dan pencairan pinjaman.')
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Rekening')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->modalHeading('Tambah Rekening Bank')
                    ->using(function (array $data): Model {
                        try {
                            return app(MemberBankAccountService::class)->store($this->getOwnerRecord(), $data);
                        } catch (MemberBankAccountOperationException $e) {
                            throw self::asValidationError($e, 'Gagal menambah rekening');
                        }
                    }),
            ])
            ->recordActions([
                Action::make('makePrimary')
                    ->label('Jadikan Utama')
                    ->button()
                    ->outlined()
                    ->color('gray')
                    ->visible(fn (MemberBankAccount $record): bool => ! $record->is_primary && $record->is_active && ! $this->isReadOnly())
                    ->action(function (MemberBankAccount $record): void {
                        try {
                            app(MemberBankAccountService::class)->update($this->getOwnerRecord(), (int) $record->id, ['is_primary' => true]);

                            Notification::make()->title('Rekening utama diperbarui')->success()->send();
                        } catch (MemberBankAccountOperationException $e) {
                            Notification::make()
                                ->title('Gagal menjadikan rekening utama')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                // Ubah dan Hapus di menu titik tiga, di pojok kanan bawah kartu.
                ActionGroup::make([
                    EditAction::make()
                        ->using(function (array $data, MemberBankAccount $record): Model {
                            try {
                                return app(MemberBankAccountService::class)->update($this->getOwnerRecord(), (int) $record->id, $data);
                            } catch (MemberBankAccountOperationException $e) {
                                throw self::asValidationError($e, 'Gagal memperbarui rekening');
                            }
                        }),
                    DeleteAction::make()
                        ->using(function (MemberBankAccount $record): void {
                            try {
                                app(MemberBankAccountService::class)->destroy($this->getOwnerRecord(), (int) $record->id);
                            } catch (MemberBankAccountOperationException $e) {
                                throw self::asValidationError($e, 'Gagal menghapus rekening');
                            }
                        }),
                ])
                    ->label('Lainnya')
                    ->icon(Heroicon::EllipsisVertical)
                    ->color('gray'),
            ])
            ->recordActionsAlignment('end');
    }

    private static function asValidationError(MemberBankAccountOperationException $e, string $title): ValidationException
    {
        Notification::make()
            ->title($title)
            ->body($e->getMessage())
            ->danger()
            ->send();

        return ValidationException::withMessages(['bank_name' => $e->getMessage()]);
    }
}
