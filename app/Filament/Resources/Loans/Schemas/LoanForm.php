<?php

namespace App\Filament\Resources\Loans\Schemas;

use App\Helpers\NumberGeneratorMultiTenant;
use App\Support\UploadHelper;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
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
use Illuminate\Support\Facades\Log;

class LoanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    // Step 1: Informasi Dasar Pinjaman
                    Step::make('basic_info')
                        ->label('Informasi Dasar')
                        ->icon('heroicon-o-user')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih anggota dan jenis pinjaman')
                        ->schema([
                            Select::make('member_id')
                                ->label('Anggota')
                                ->options(
                                    Member::query()
                                        ->where('membership_status', 'active')
                                        ->orderBy('full_name')
                                        ->get()
                                        ->mapWithKeys(function ($member) {
                                            return [
                                                $member->id => "{$member->full_name} - {$member->member_number}",
                                            ];
                                        })
                                )
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (callable $set) {
                                    $set('member_bank_account_id', null);
                                }),

                            Select::make('loan_type_id')
                                ->label('Jenis Pinjaman')
                                ->options(LoanType::query()->orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (callable $set, $get, $state) {
                                    if ($state) {
                                        $loanType = LoanType::find($state);
                                        if ($loanType) {
                                            $set('interest_rate', $loanType->interest_rate);
                                            $set('admin_fee', $loanType->admin_fee);
                                        }
                                    }
                                    self::calculateLoanAmounts($set, $get);
                                }),
                        ]),

                    // Step 2: Detail Pinjaman
                    Step::make('loan_details')
                        ->label('Detail Pinjaman')
                        ->icon('heroicon-o-banknotes')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Masukkan jumlah dan pilih tenor')
                        ->schema([
                            TextInput::make('amount')
                                ->label('Jumlah Pinjaman')
                                ->numeric()
                                ->prefix('Rp')
                                ->required()
                                ->placeholder('1,000,000')
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (callable $set, $get) {
                                    self::calculateLoanAmounts($set, $get);
                                })
                                ->rules(function (callable $get) {
                                    $loanTypeId = $get('loan_type_id');
                                    if (! $loanTypeId) {
                                        return ['required', 'numeric', 'min:100000'];
                                    }

                                    $loanType = LoanType::find($loanTypeId);
                                    if (! $loanType) {
                                        return ['required', 'numeric', 'min:100000'];
                                    }

                                    return [
                                        'required',
                                        'numeric',
                                        'min:'.$loanType->min_amount,
                                        'max:'.$loanType->max_amount,
                                    ];
                                })
                                ->helperText(function (callable $get) {
                                    $loanTypeId = $get('loan_type_id');
                                    if (! $loanTypeId) {
                                        return 'Minimum Rp 100.000';
                                    }

                                    $loanType = LoanType::find($loanTypeId);
                                    if (! $loanType) {
                                        return 'Minimum Rp 100.000';
                                    }

                                    return 'Minimum Rp '.number_format($loanType->min_amount, 0, ',', '.').
                                        ' | Maksimum Rp '.number_format($loanType->max_amount, 0, ',', '.');
                                }),

                            ToggleButtons::make('term_months')
                                ->label('Tenor')
                                ->options([
                                    '3' => '3 Bulan',
                                    '6' => '6 Bulan',
                                    '9' => '9 Bulan',
                                    '12' => '12 Bulan',
                                ])
                                ->icons([
                                    '3' => 'heroicon-o-clock',
                                    '6' => 'heroicon-o-clock',
                                    '9' => 'heroicon-o-clock',
                                    '12' => 'heroicon-o-clock',
                                ])
                                ->inline()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (callable $set, $get) {
                                    self::calculateLoanAmounts($set, $get);
                                }),

                            Textarea::make('purpose')
                                ->label('Tujuan Pinjaman')
                                ->placeholder('Contoh: Modal usaha, Renovasi rumah, dll')
                                ->maxLength(500)
                                ->rows(3),

                            FileUpload::make('collateral_file')
                                ->label('File Jaminan')
                                ->multiple()
                                ->minFiles(1)
                                ->maxFiles(5)
                                ->maxSize(5120) // 5MB
                                ->acceptedFileTypes(['application/pdf', 'image/*'])
                                ->directory('collateral-files')
                                ->disk('s3-proxy')
                                ->visibility('public')
                                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute()),
                        ]),

                    // Step 3: Rekening & Pencairan
                    Step::make('disbursement')
                        ->label('Rekening Pencairan')
                        ->icon('heroicon-o-credit-card')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih rekening untuk pencairan')
                        ->schema([
                            Select::make('member_bank_account_id')
                                ->label('Rekening Pencairan')
                                ->options(function ($get) {
                                    $memberId = $get('member_id');
                                    if (! $memberId) {
                                        return [];
                                    }

                                    return MemberBankAccount::where('member_id', $memberId)
                                        ->get()
                                        ->where('is_active', true)
                                        ->mapWithKeys(function ($account) {
                                            return [$account->id => $account->bank_name.' - '.$account->account_number.' ('.$account->account_holder_name.')'];
                                        });
                                })
                                ->searchable()
                                ->preload()
                                ->required(),

                            DatePicker::make('application_date')
                                ->label('Tanggal Pengajuan')
                                ->default(now())
                                ->required(),
                        ]),

                    // Step 4: Ringkasan & Konfirmasi
                    Step::make('summary')
                        ->label('Ringkasan')
                        ->icon('heroicon-o-document-check')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Konfirmasi data pinjaman')
                        ->schema([
                            // Informasi yang akan dihitung otomatis
                            TextInput::make('interest_rate')
                                ->label('Bunga per Bulan')
                                ->suffix('%')
                                ->disabled()
                                ->dehydrated()
                                ->formatStateUsing(fn ($state) => $state ? number_format($state, 1) : ''),

                            TextInput::make('admin_fee')
                                ->label('Biaya Administrasi')
                                ->prefix('Rp')
                                ->disabled()
                                ->dehydrated()
                                ->formatStateUsing(fn ($state) => $state ? number_format($state, 0, ',', '.') : '')
                                ->dehydrateStateUsing(fn ($state) => (float) str_replace(['.', ','], '', $state)),

                            TextInput::make('provision_fee')
                                ->label('Biaya Provisi')
                                ->prefix('Rp')
                                ->disabled()
                                ->dehydrated()
                                ->formatStateUsing(fn ($state) => $state ? number_format($state, 0, ',', '.') : '')
                                ->dehydrateStateUsing(fn ($state) => (float) str_replace(['.', ','], '', $state)),

                            TextInput::make('other_fee')
                                ->label('Biaya Lain-Lain')
                                ->prefix('Rp')
                                ->disabled()
                                ->dehydrated()
                                ->formatStateUsing(fn ($state) => $state ? number_format($state, 0, ',', '.') : '')
                                ->dehydrateStateUsing(fn ($state) => (float) str_replace(['.', ','], '', $state)),

                            TextInput::make('monthly_installment')
                                ->label('Angsuran per Bulan')
                                ->prefix('Rp')
                                ->disabled()
                                ->dehydrated(false)
                                ->formatStateUsing(fn ($state) => $state ? number_format($state, 0, ',', '.') : '')
                                ->afterStateHydrated(function ($component, $record) {
                                    if (! $record) {
                                        return;
                                    }

                                    // Always recalculate based on loan details since column doesn't exist
                                    try {
                                        $principal = $record->amount;
                                        $rate = $record->interest_rate;
                                        $months = $record->term_months;

                                        if ($principal && $rate && $months) {
                                            $totalInterest = $principal * ($rate / 100) * $months;
                                            $total = $principal + $totalInterest;
                                            $monthly = $total / $months;
                                            $component->state(round($monthly));
                                        }
                                    } catch (\Exception $e) {
                                        // Ignore calc error
                                    }
                                }),

                            TextInput::make('total_loan_amount')
                                ->label('Total Pinjaman')
                                ->prefix('Rp')
                                ->disabled()
                                ->dehydrated()
                                ->formatStateUsing(fn ($state) => $state ? number_format($state, 0, ',', '.') : '')
                                ->dehydrateStateUsing(fn ($state) => (float) str_replace(['.', ','], '', $state)) // Bersihkan format
                                ->afterStateHydrated(function ($component, $record) {
                                    if ($record && $record->amount && $record->interest_rate && $record->term_months) {
                                        $principal = $record->amount;
                                        $interest = $principal * ($record->interest_rate / 100) * $record->term_months;
                                        $component->state($principal + $interest);
                                    }
                                }),

                            TextInput::make('amount_received')
                                ->label('Jumlah Diterima')
                                ->prefix('Rp')
                                ->disabled()
                                ->dehydrated(false)
                                ->formatStateUsing(fn ($state) => $state ? number_format($state, 0, ',', '.') : '')
                                ->afterStateHydrated(function ($component, $record) {
                                    if ($record && $record->amount) {
                                        // Recalculate: Amount - Admin Fee
                                        $received = $record->amount
                                            - ($record->admin_fee ?? 0)
                                            - ($record->provision_fee ?? 0)
                                            - ($record->other_fee ?? 0);
                                        $component->state($received);
                                    }
                                }),
                        ]),
                ]),
            ])->columns(1);
    }

    private static function generateReferenceNumber(): string
    {
        $cooperativeId = Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id;

        return NumberGeneratorMultiTenant::generateLoanNumber($cooperativeId);
    }

    private static function calculateLoanAmounts(callable $set, callable $get): void
    {
        $amount = $get('amount');
        $interestRate = $get('interest_rate');
        $adminFee = $get('admin_fee');
        $loanTypeId = $get('loan_type_id');
        $termMonths = $get('term_months');

        // Debug: Log values untuk troubleshooting
        Log::info('Loan Calculation Debug', [
            'amount' => $amount,
            'interestRate' => $interestRate,
            'adminFee' => $adminFee,
            'termMonths' => $termMonths,
        ]);

        if ($amount && $interestRate && $termMonths) {
            // Pastikan nilai sudah bersih dari karakter mask (hanya hapus koma)
            $principal = (float) str_replace(',', '', $amount);
            $rate = (float) $interestRate;
            $fee = (float) $adminFee;
            $months = (int) $termMonths;

            // Fetch loan type to compute additional fees (nominal or percentage)
            $loanType = $loanTypeId ? LoanType::find($loanTypeId) : null;
            $provisionFee = 0.0;
            $otherFee = 0.0;

            if ($loanType) {
                $provisionValue = (float) ($loanType->provision_fee_value ?? 0);
                $provisionType = (string) ($loanType->provision_fee_type ?? 'nominal');
                $provisionFee = $provisionType === 'percentage'
                    ? ($principal * $provisionValue) / 100
                    : $provisionValue;

                $otherValue = (float) ($loanType->other_fee_value ?? 0);
                $otherType = (string) ($loanType->other_fee_type ?? 'nominal');
                $otherFee = $otherType === 'percentage'
                    ? ($principal * $otherValue) / 100
                    : $otherValue;
            }

            // Debug: Log cleaned values
            Log::info('Cleaned Values', [
                'amount_raw' => $amount,
                'principal_cleaned' => $principal,
                'rate' => $rate,
                'admin_fee' => $fee,
                'provision_fee' => $provisionFee,
                'other_fee' => $otherFee,
                'months' => $months,
            ]);

            // Hitung total bunga
            $totalInterest = $principal * ($rate / 100) * $months;

            // Total pinjaman = pokok + bunga (admin fee tidak masuk ke total)
            $totalLoanAmount = $principal + $totalInterest;

            // Angsuran per bulan = total pinjaman / tenor
            $monthlyInstallment = $totalLoanAmount / $months;

            // Jumlah diterima = pokok - (admin + provisi + biaya lain-lain)
            $totalFee = $fee + $provisionFee + $otherFee;
            $amountReceived = $principal - $totalFee;

            // Debug: Log calculated values
            Log::info('Calculated Values', [
                'amount' => $amount,
                'totalInterest' => $totalInterest,
                'totalLoanAmount' => $totalLoanAmount,
                'monthlyInstallment' => $monthlyInstallment,
                'admin_fee' => $fee,
                'provision_fee' => $provisionFee,
                'other_fee' => $otherFee,
                'amountReceived' => $amountReceived,
            ]);

            // Set values dengan format yang benar
            $set('total_loan_amount', (int) round($totalLoanAmount));
            $set('monthly_installment', (int) round($monthlyInstallment));
            $set('amount_received', (int) round($amountReceived));
            $set('provision_fee', (float) round($provisionFee, 2));
            $set('other_fee', (float) round($otherFee, 2));
        }
    }
}
