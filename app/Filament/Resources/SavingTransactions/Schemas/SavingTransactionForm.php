<?php

namespace App\Filament\Resources\SavingTransactions\Schemas;

use App\Helpers\NumberGenerator;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Support\UploadHelper;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class SavingTransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    Step::make('transaction_info')
                        ->label('Informasi Transaksi')
                        ->icon('heroicon-o-document-text')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih jenis transaksi')
                        ->schema([
                            TextInput::make('reference_number')
                                ->label('Nomor Referensi')
                                ->maxLength(100)
                                ->disabled()
                                ->dehydrated()
                                ->default(fn () => self::generateReferenceNumber()),

                            ToggleButtons::make('transaction_type')
                                ->label('Jenis Transaksi')
                                ->options([
                                    'pokok' => 'Simpanan Pokok',
                                    'wajib' => 'Simpanan Wajib',
                                    'sukarela' => 'Simpanan Sukarela',
                                    'penarikan' => 'Penarikan',
                                ])
                                ->colors([
                                    'pokok' => 'primary',
                                    'wajib' => 'info',
                                    'sukarela' => 'success',
                                    'penarikan' => 'danger',
                                ])
                                ->icons([
                                    'pokok' => 'heroicon-o-banknotes',
                                    'wajib' => 'heroicon-o-check-circle',
                                    'sukarela' => 'heroicon-o-plus-circle',
                                    'penarikan' => 'heroicon-o-minus-circle',
                                ])
                                ->inline()
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (callable $set) => $set('saving_account_id', null)),

                            Select::make('saving_account_id')
                                ->label('Rekening Simpanan')
                                ->options(function (callable $get) {
                                    $transactionType = $get('transaction_type');

                                    if (! $transactionType) {
                                        return [];
                                    }

                                    $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

                                    // Query untuk mendapatkan saving types berdasarkan transaction type
                                    $savingTypeQuery = SavingType::where('cooperative_id', $cooperativeId)
                                        ->where('is_active', true);

                                    if ($transactionType === 'penarikan') {
                                        // Untuk penarikan, hanya tampilkan jenis simpanan yang bisa ditarik
                                        $savingTypeQuery->where('is_withdrawable', true);
                                    } else {
                                        // Untuk simpanan pokok, wajib, sukarela - filter berdasarkan nama
                                        $savingTypeQuery->where(function ($query) use ($transactionType) {
                                            $keyword = match ($transactionType) {
                                                'pokok' => 'pokok',
                                                'wajib' => 'wajib',
                                                'sukarela' => 'sukarela',
                                                default => null,
                                            };

                                            if ($keyword) {
                                                $query->where('name', 'LIKE', "%{$keyword}%");
                                            }
                                        });
                                    }

                                    $savingTypeIds = $savingTypeQuery->pluck('id')->toArray();

                                    if (empty($savingTypeIds)) {
                                        return [];
                                    }

                                    // Query saving accounts berdasarkan saving type yang sesuai
                                    return SavingAccount::with(['member', 'savingType'])
                                        ->whereIn('saving_type_id', $savingTypeIds)
                                        ->get()
                                        ->mapWithKeys(function ($account) {
                                            return [
                                                $account->id => $account->member->full_name.' - '.$account->savingType->name.' - '.$account->account_number,
                                            ];
                                        });
                                })
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->disabled(fn (callable $get) => ! $get('transaction_type'))
                                ->placeholder(fn (callable $get) => ! $get('transaction_type') ? 'Pilih jenis transaksi terlebih dahulu' : 'Pilih rekening simpanan'),

                            DatePicker::make('transaction_date')
                                ->label('Tanggal Transaksi')
                                ->default(now())
                                ->required(),

                            Textarea::make('description')
                                ->label('Keterangan')
                                ->placeholder('Catatan transaksi (opsional)')
                                ->rows(3),
                        ]),

                    Step::make('amount')
                        ->label('Jumlah Transaksi')
                        ->icon('heroicon-o-banknotes')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Masukkan jumlah transaksi')
                        ->schema([
                            TextInput::make('amount')
                                ->label('Jumlah Transaksi')
                                ->placeholder('Contoh: 10.000')
                                ->prefix('Rp')
                                ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                ->minValue(10000)
                                ->required()
                                ->numeric(),
                        ]),

                    Step::make('payment_method')
                        ->label('Metode Pembayaran')
                        ->icon('heroicon-o-credit-card')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih metode pembayaran')
                        ->schema([
                            Select::make('payment_method_id')
                                ->label('Metode Pembayaran')
                                ->options(fn () => PaymentMethod::query()->exceptMemberCredit()->orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->required(),

                            FileUpload::make('transfer_proof')
                                ->label('Bukti Transfer')
                                ->image()
                                ->acceptedFileTypes(UploadHelper::IMAGE_TYPES)
                                ->maxSize(2048)
                                ->directory('transfer-proofs')
                                ->disk('s3-proxy')
                                ->visibility('public')
                                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute()),
                        ]),
                ]),
            ])->columns(1);
    }

    /**
     * Generate reference number untuk transaksi simpanan (single source: NumberGenerator).
     */
    public static function generateReferenceNumber(): string
    {
        $cooperativeId = Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id;

        return NumberGenerator::generateSavingTransactionReferenceNumber((int) $cooperativeId);
    }
}
