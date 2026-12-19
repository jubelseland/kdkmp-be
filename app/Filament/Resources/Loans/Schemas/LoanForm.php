<?php

namespace App\Filament\Resources\Loans\Schemas;

use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Support\CurrencyInputHelper;
use App\Support\LoanScheduleCalculator;
use App\Support\UploadHelper;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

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
                                ->searchable()
                                ->getSearchResultsUsing(fn (string $search): array => Member::query()
                                    ->where('membership_status', 'active')
                                    ->where(fn ($query) => $query
                                        ->where('full_name', 'like', "%{$search}%")
                                        ->orWhere('member_number', 'like', "%{$search}%"))
                                    ->orderBy('full_name')
                                    ->limit(50)
                                    ->get()
                                    ->mapWithKeys(fn (Member $member): array => [$member->id => "{$member->full_name} - {$member->member_number}"])
                                    ->all())
                                ->getOptionLabelUsing(function ($value): ?string {
                                    $member = Member::find($value);

                                    return $member ? "{$member->full_name} - {$member->member_number}" : null;
                                })
                                ->helperText('Ketik nama atau nomor anggota untuk mencari.')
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
                                            $set('admin_fee', $loanType->admin_fee_type === 'percentage' ? 0 : $loanType->admin_fee);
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
                                ->placeholder('Contoh: 1.000.000')
                                ->prefix('Rp')
                                ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                ->required()
                                ->numeric()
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
                                ->options(fn ($get): array => self::termOptions($get('loan_type_id')))
                                ->icons(fn ($get): array => array_map(
                                    fn (string $label): string => 'heroicon-o-clock',
                                    self::termOptions($get('loan_type_id')),
                                ))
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
                                ->acceptedFileTypes(UploadHelper::IMAGE_AND_PDF_TYPES)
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
                        ])
                        ->afterValidation(function (callable $set, callable $get): void {
                            self::calculateLoanAmounts($set, $get);
                        }),

                    // Step 4: Ringkasan & Konfirmasi
                    Step::make('summary')
                        ->label('Ringkasan')
                        ->icon('heroicon-o-document-check')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Konfirmasi data pinjaman')
                        ->schema([
                            Hidden::make('interest_rate')->dehydrated(),
                            Hidden::make('admin_fee')->dehydrated(),
                            Hidden::make('provision_fee')->dehydrated(),
                            Hidden::make('other_fee')->dehydrated(),
                            Hidden::make('total_loan_amount')->dehydrated(),

                            Section::make('Data Pinjaman')
                                ->icon(Heroicon::OutlinedUser)
                                ->schema([
                                    Grid::make(2)->schema([
                                        Placeholder::make('summary_member')
                                            ->label('Anggota')
                                            ->content(fn (Get $get): string => self::summaryMemberLabel($get)),
                                        Placeholder::make('summary_loan_type')
                                            ->label('Jenis Pinjaman')
                                            ->content(fn (Get $get): string => self::summaryLoanTypeLabel($get)),
                                        Placeholder::make('summary_principal')
                                            ->label('Jumlah Pinjaman (Pokok)')
                                            ->content(fn (Get $get): string => self::summaryPlaceholderRupiah($get, 'principal')),
                                        Placeholder::make('summary_term')
                                            ->label('Tenor')
                                            ->content(fn (Get $get): string => self::summaryTermLabel($get)),
                                        Placeholder::make('summary_interest')
                                            ->label('Bunga per Bulan')
                                            ->content(fn (Get $get): string => self::summaryPlaceholderPercent($get, 'interest_rate')),
                                        Placeholder::make('summary_bank')
                                            ->label('Rekening Pencairan')
                                            ->content(fn (Get $get): string => self::summaryBankLabel($get))
                                            ->columnSpanFull(),
                                    ]),
                                ]),

                            Section::make('Rincian Biaya')
                                ->icon(Heroicon::OutlinedReceiptPercent)
                                ->schema([
                                    Grid::make(3)->schema([
                                        Placeholder::make('summary_admin_fee')
                                            ->label('Biaya Administrasi')
                                            ->content(fn (Get $get): string => self::summaryPlaceholderRupiah($get, 'admin_fee')),
                                        Placeholder::make('summary_provision_fee')
                                            ->label('Biaya Provisi')
                                            ->content(fn (Get $get): string => self::summaryPlaceholderRupiah($get, 'provision_fee')),
                                        Placeholder::make('summary_other_fee')
                                            ->label('Biaya Lain-Lain')
                                            ->content(fn (Get $get): string => self::summaryPlaceholderRupiah($get, 'other_fee')),
                                    ]),
                                ]),

                            Section::make('Ringkasan Pembayaran')
                                ->icon(Heroicon::OutlinedCalculator)
                                ->schema([
                                    Grid::make(2)->schema([
                                        Placeholder::make('summary_total_loan')
                                            ->label('Total Pinjaman (Pokok + Bunga)')
                                            ->content(fn (Get $get): string => self::summaryPlaceholderRupiah($get, 'total_loan_amount')),
                                        Placeholder::make('summary_monthly_installment')
                                            ->label('Angsuran per Bulan')
                                            ->content(fn (Get $get): string => self::summaryPlaceholderRupiah($get, 'monthly_installment')),
                                    ]),
                                ]),

                            Section::make('Pencairan ke Anggota')
                                ->icon(Heroicon::OutlinedBanknotes)
                                ->description('Jumlah bersih yang akan diterima anggota setelah biaya dipotong dari pokok pinjaman.')
                                ->schema([
                                    Placeholder::make('summary_amount_received')
                                        ->label('Jumlah Diterima')
                                        ->content(function (Get $get): HtmlString|string {
                                            $figures = self::summaryFigures($get);

                                            if ($figures === null) {
                                                return '—';
                                            }

                                            $formatted = CurrencyInputHelper::formatRupiah($figures['amount_received']);

                                            return new HtmlString(
                                                '<p class="text-2xl font-bold text-primary-600 dark:text-primary-400">Rp '.$formatted.'</p>'
                                            );
                                        }),
                                ]),
                        ]),
                ]),
            ])->columns(1);
    }

    private static function calculateLoanAmounts(callable $set, callable $get): void
    {
        $figures = self::summaryFigures($get);

        if ($figures === null) {
            return;
        }

        $set('interest_rate', $figures['interest_rate']);
        $set('admin_fee', $figures['admin_fee']);
        $set('provision_fee', $figures['provision_fee']);
        $set('other_fee', $figures['other_fee']);
        $set('total_loan_amount', $figures['total_loan_amount']);
        $set('monthly_installment', $figures['monthly_installment']);
        $set('amount_received', $figures['amount_received']);
    }

    /**
     * @return array{
     *     principal: float,
     *     interest_rate: float,
     *     admin_fee: float,
     *     provision_fee: float,
     *     other_fee: float,
     *     total_loan_amount: int,
     *     monthly_installment: int,
     *     amount_received: int,
     * }|null
     */
    private static function summaryFigures(callable $get): ?array
    {
        $amount = $get('amount');
        $interestRate = $get('interest_rate');
        $termMonths = $get('term_months');

        if (! $amount || ! $interestRate || ! $termMonths) {
            return null;
        }

        $principal = CurrencyInputHelper::parseRupiah($amount);
        $rate = (float) $interestRate;
        $months = (int) $termMonths;
        $loanTypeId = $get('loan_type_id');
        $loanType = $loanTypeId ? LoanType::find($loanTypeId) : null;
        $adminFee = $loanType ? $loanType->adminFeeFor($principal) : (float) ($get('admin_fee') ?? 0);
        $provisionFee = 0.0;
        $otherFee = 0.0;

        if ($loanType) {
            $provisionFee = LoanScheduleCalculator::feeAmount(
                $principal,
                (float) ($loanType->provision_fee_value ?? 0),
                (string) ($loanType->provision_fee_type ?? 'nominal'),
            );
            $otherFee = LoanScheduleCalculator::feeAmount(
                $principal,
                (float) ($loanType->other_fee_value ?? 0),
                (string) ($loanType->other_fee_type ?? 'nominal'),
            );
        }

        $totals = LoanScheduleCalculator::totals($principal, $months, $rate);
        $amountReceived = $principal - ($adminFee + $provisionFee + $otherFee);

        return [
            'principal' => $principal,
            'interest_rate' => $rate,
            'admin_fee' => $adminFee,
            'provision_fee' => (float) round($provisionFee, 2),
            'other_fee' => (float) round($otherFee, 2),
            'total_loan_amount' => (int) round($totals['total_payment']),
            'monthly_installment' => (int) round($totals['monthly_payment']),
            'amount_received' => (int) round($amountReceived),
        ];
    }

    private static function summaryMemberLabel(Get $get): string
    {
        $member = Member::query()->find($get('member_id'));

        if (! $member) {
            return '—';
        }

        return "{$member->full_name} — {$member->member_number}";
    }

    private static function summaryLoanTypeLabel(Get $get): string
    {
        $loanType = LoanType::query()->find($get('loan_type_id'));

        return $loanType?->name ?? '—';
    }

    private static function summaryTermLabel(Get $get): string
    {
        $months = $get('term_months');

        return $months ? "{$months} bulan" : '—';
    }

    private static function summaryBankLabel(Get $get): string
    {
        $account = MemberBankAccount::query()->find($get('member_bank_account_id'));

        if (! $account) {
            return '—';
        }

        return "{$account->bank_name} — {$account->account_number} ({$account->account_holder_name})";
    }

    private static function summaryPlaceholderRupiah(Get $get, string $figureKey): string
    {
        $figures = self::summaryFigures($get);

        if ($figures === null || ! array_key_exists($figureKey, $figures)) {
            return '—';
        }

        return 'Rp '.CurrencyInputHelper::formatRupiah($figures[$figureKey]);
    }

    private static function summaryPlaceholderPercent(Get $get, string $figureKey): string
    {
        $figures = self::summaryFigures($get);

        if ($figures === null || ! array_key_exists($figureKey, $figures)) {
            return '—';
        }

        return CurrencyInputHelper::formatPercent($figures[$figureKey]).'%';
    }

    /**
     * Pilihan tenor; tanpa batas khusus pada jenis pinjaman tetap 3/6/9/12 bulan.
     *
     * @return array<string, string>
     */
    private static function termOptions(mixed $loanTypeId): array
    {
        $loanType = $loanTypeId ? LoanType::find($loanTypeId) : null;

        if ($loanType === null || ($loanType->min_term_months === null && $loanType->max_term_months === null)) {
            $candidates = [3, 6, 9, 12];
        } else {
            $candidates = array_values(array_filter(
                [3, 6, 9, 12, 18, 24, 36, 48, 60],
                fn (int $months): bool => $months >= (int) ($loanType->min_term_months ?? 1)
                    && $months <= (int) ($loanType->max_term_months ?? 60),
            ));
        }

        return collect($candidates)
            ->mapWithKeys(fn (int $months): array => [(string) $months => $months.' Bulan'])
            ->all();
    }
}
