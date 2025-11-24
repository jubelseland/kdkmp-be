<?php

namespace App\Filament\Resources\Couriers\RelationManagers;

use App\Models\CourierBankAccount;
use App\Repositories\CourierRepository;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankAccountsRelationManager extends RelationManager
{
  protected static string $relationship = 'bankAccounts';

  protected static bool $isLazy = false;

  protected static ?string $recordTitleAttribute = 'account_number';

  public static function getTitle(Model $ownerRecord, string $pageClass): string
  {
    $courierName = $ownerRecord->name ?? 'Kurir';
    return "Rekening Bank - {$courierName}";
  }

  public function form(Schema $schema): Schema
  {
    return $schema
      ->components([
        TextInput::make('bank_name')
          ->label('Nama Bank')
          ->required()
          ->maxLength(100)
          ->placeholder('Contoh: BCA, Mandiri, BNI'),

        TextInput::make('account_number')
          ->label('Nomor Rekening')
          ->required()
          ->maxLength(50)
          ->placeholder('Nomor rekening tanpa spasi')
          ->rules([
            function ($get, $livewire) {
              return function (string $attribute, $value, \Closure $fail) use ($get, $livewire) {
                if (!$value || !$get('bank_name')) {
                  return;
                }

                $courierId = $livewire->getOwnerRecord()->id ?? null;
                if (!$courierId) {
                  return;
                }

                // Get current record ID if editing
                $recordId = null;
                if (method_exists($livewire, 'getMountedTableActionRecord')) {
                  $record = $livewire->getMountedTableActionRecord();
                  $recordId = $record?->id;
                }

                // Check for duplicate (exclude current record if editing)
                $query = CourierBankAccount::where('courier_id', $courierId)
                  ->where('account_number', $value)
                  ->where('bank_name', $get('bank_name'));

                if ($recordId) {
                  $query->where('id', '!=', $recordId);
                }

                $existingAccount = $query->first();

                if ($existingAccount) {
                  $fail('Rekening bank dengan nomor tersebut sudah terdaftar');
                }
              };
            },
          ]),

        TextInput::make('account_holder_name')
          ->label('Nama Pemilik Rekening')
          ->required()
          ->maxLength(255)
          ->placeholder('Nama sesuai rekening'),

        Toggle::make('is_primary')
          ->label('Jadikan Rekening Utama')
          ->helperText('Rekening utama akan digunakan sebagai default untuk penarikan')
          ->default(false),
      ]);
  }

  public function table(Table $table): Table
  {
    return $table
      ->recordTitleAttribute('account_number')
      ->modifyQueryUsing(fn(Builder $query) => $query->withCount('withdrawals'))
      ->columns([
        TextColumn::make('bank_name')
          ->label('Nama Bank')
          ->searchable()
          ->sortable()
          ->weight('medium'),

        TextColumn::make('account_number')
          ->label('Nomor Rekening')
          ->searchable()
          ->copyable()
          ->copyMessage('Nomor rekening disalin')
          ->placeholder('-'),

        TextColumn::make('account_holder_name')
          ->label('Nama Pemilik')
          ->searchable()
          ->placeholder('-'),

        IconColumn::make('is_primary')
          ->label('Utama')
          ->boolean()
          ->trueIcon('heroicon-o-check-circle')
          ->falseIcon('heroicon-o-x-circle')
          ->trueColor('success')
          ->falseColor('gray')
          ->sortable(),

        TextColumn::make('created_at')
          ->label('Dibuat')
          ->dateTime('d M Y H:i')
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
      ])
      ->filters([
        //
      ])
      ->headerActions([
        CreateAction::make()
          ->label('Tambah Rekening Bank')
          ->icon('heroicon-o-plus-circle')
          ->modalHeading('Tambah Rekening Bank')
          ->mutateFormDataUsing(function (array $data): array {
            // Set courier_id from owner record (required when using custom using() method)
            $data['courier_id'] = $this->getOwnerRecord()->id;
            return $data;
          })
          ->using(function (array $data): Model {
            return DB::transaction(function () use ($data) {
              // Ensure courier_id is set (fallback if mutateFormDataUsing didn't run)
              if (!isset($data['courier_id'])) {
                $data['courier_id'] = $this->getOwnerRecord()->id;
              }

              $bankAccount = CourierBankAccount::create($data);

              // If set as primary, unset others
              if ($bankAccount->is_primary) {
                $bankAccount->setPrimary();
              } else {
                // If this is the first bank account, set as primary
                $totalAccounts = CourierBankAccount::where('courier_id', $data['courier_id'])->count();
                if ($totalAccounts === 1) {
                  $bankAccount->is_primary = true;
                  $bankAccount->save();
                }
              }

              return $bankAccount;
            });
          }),
      ])
      ->actions([
        EditAction::make()
          ->using(function (array $data, Model $record): Model {
            return DB::transaction(function () use ($data, $record) {
              $courierRepository = app(CourierRepository::class);

              // Check if bank account is used in any withdrawal and account_number is being changed
              if (isset($data['account_number']) && $data['account_number'] !== $record->account_number) {
                if ($courierRepository->isBankAccountUsedInWithdrawal($record->id)) {
                  Notification::make()
                    ->title('Gagal Mengupdate Rekening Bank')
                    ->body('Nomor rekening tidak dapat diubah karena rekening sudah digunakan untuk penarikan')
                    ->danger()
                    ->persistent()
                    ->send();

                  throw ValidationException::withMessages([
                    'account_number' => 'Nomor rekening tidak dapat diubah karena rekening sudah digunakan untuk penarikan'
                  ]);
                }
              }

              // Check for duplicate (validasi di form sudah dilakukan, ini double check)
              if (isset($data['account_number']) || isset($data['bank_name'])) {
                $accountNumber = $data['account_number'] ?? $record->account_number;
                $bankName = $data['bank_name'] ?? $record->bank_name;

                $existingAccount = CourierBankAccount::where('courier_id', $record->courier_id)
                  ->where('id', '!=', $record->id)
                  ->where('account_number', $accountNumber)
                  ->where('bank_name', $bankName)
                  ->first();

                if ($existingAccount) {
                  Notification::make()
                    ->title('Gagal Mengupdate Rekening Bank')
                    ->body('Rekening bank dengan nomor tersebut sudah terdaftar')
                    ->danger()
                    ->persistent()
                    ->send();

                  throw ValidationException::withMessages([
                    'account_number' => 'Rekening bank dengan nomor tersebut sudah terdaftar'
                  ]);
                }
              }

              // Update record
              $record->update($data);

              // If set as primary, unset others
              if (isset($data['is_primary']) && $data['is_primary']) {
                $record->setPrimary();
              }

              return $record;
            });
          }),
        DeleteAction::make()
          ->requiresConfirmation()
          ->modalHeading('Hapus Rekening Bank')
          ->modalDescription('Apakah Anda yakin ingin menghapus rekening bank ini? Tindakan ini tidak dapat dibatalkan.')
          ->using(function (Model $record): void {
            $courierRepository = app(CourierRepository::class);

            // Check if bank account is used in any withdrawal
            if ($courierRepository->isBankAccountUsedInWithdrawal($record->id)) {
              Notification::make()
                ->title('Gagal Menghapus Rekening Bank')
                ->body('Tidak dapat menghapus rekening bank yang sudah digunakan untuk penarikan')
                ->danger()
                ->send();

              return;
            }

            $record->delete();
          }),
      ])
      ->toolbarActions([
        BulkActionGroup::make([
          DeleteBulkAction::make(),
          ForceDeleteBulkAction::make(),
          RestoreBulkAction::make(),
        ]),
      ])
      ->defaultSort('is_primary', 'desc')
      ->emptyStateHeading('Belum ada rekening bank')
      ->emptyStateDescription('Rekening bank kurir akan muncul di sini setelah ditambahkan.')
      ->emptyStateIcon('heroicon-o-building-library');
  }
}
