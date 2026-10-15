<?php

namespace App\Filament\Resources\Cooperatives\Resources\Monitorings\Schemas;

use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Rules\SecureImageUpload;
use App\Rules\SecureMixedUpload;
use App\Rules\SecurePdfUpload;
use App\Services\Pimpinan\MonitoringFormPrefillService;
use App\Support\MonitoringBankOptions;
use App\Support\UploadHelper;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class MonitoringForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Berita Acara')
                ->schema([
                    Select::make('reporting_period_id')
                        ->label('Periode')
                        ->options(function (string $operation, mixed $livewire): array {
                            $query = ReportingPeriod::query()->orderByDesc('year')->orderByDesc('quarter');

                            if ($operation === 'create') {
                                $owner = self::resolveOwnerCooperative($livewire);

                                if ($owner instanceof Cooperative) {
                                    $query->whereNotIn('id', $owner->monitorings()->pluck('reporting_period_id'));
                                }
                            }

                            return $query->get()->mapWithKeys(
                                fn (ReportingPeriod $period): array => [$period->id => $period->label()],
                            )->all();
                        })
                        ->required()
                        ->disabled(fn (string $operation): bool => $operation === 'edit')
                        ->dehydrated()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get, mixed $livewire, string $operation): void {
                            self::applySystemPrefill($state, $set, $get, $livewire, $operation);
                        }),
                    DatePicker::make('visit_date')
                        ->label('Tanggal Kunjungan'),
                    TextInput::make('assignment_letter_number')
                        ->label('No. Surat Perintah')
                        ->maxLength(255),
                    DatePicker::make('lhp_date')
                        ->label('Tanggal LHP')
                        ->helperText('Batas tindak lanjut dihitung otomatis +'.CooperativeMonitoring::FOLLOW_UP_DAYS.' hari')
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $due = CooperativeMonitoring::computeFollowUpDueAt($state);
                            $set('follow_up_due_at', $due?->toDateString());
                        }),
                    DatePicker::make('follow_up_due_at')
                        ->label('Batas Tindak Lanjut')
                        ->disabled()
                        ->dehydrated(),
                    Repeater::make('attendees')
                        ->label('Pengurus/Pengawas Hadir')
                        ->schema([
                            TextInput::make('name')
                                ->label('Nama')
                                ->required()
                                ->maxLength(255),
                            TextInput::make('role')
                                ->label('Jabatan')
                                ->required()
                                ->maxLength(100),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->maxItems(5)
                        ->addActionLabel('Tambah hadir')
                        ->columnSpanFull(),
                    Repeater::make('monev_team')
                        ->label('Tim Monev')
                        ->schema([
                            TextInput::make('name')
                                ->label('Nama')
                                ->required()
                                ->maxLength(255),
                        ])
                        ->defaultItems(0)
                        ->maxItems(4)
                        ->addActionLabel('Tambah petugas')
                        ->columnSpanFull(),
                    FileUpload::make('attachment_paths')
                        ->label('Lampiran (Berita Acara/LHP)')
                        ->helperText('Boleh lebih dari satu file (maks. 10). Format PDF, JPG, atau PNG, maks. 5MB per file.')
                        ->multiple()
                        ->maxFiles(10)
                        ->reorderable()
                        ->directory('cooperatives/monitorings')
                        ->disk('s3-proxy')
                        ->visibility('public')
                        ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                        ->rules([new SecureMixedUpload])
                        ->maxSize(5120)
                        ->downloadable()
                        ->openable()
                        ->columnSpanFull(),
                    FileUpload::make('photo_paths')
                        ->label('Dokumentasi Foto Kegiatan')
                        ->helperText('Boleh lebih dari satu foto (maks. 20). Format JPG atau PNG, maks. 5MB per foto.')
                        ->image()
                        ->multiple()
                        ->maxFiles(20)
                        ->reorderable()
                        ->panelLayout('grid')
                        ->directory('cooperatives/monitorings/photos')
                        ->disk('s3-proxy')
                        ->visibility('public')
                        ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                        ->acceptedFileTypes(['image/jpeg', 'image/png'])
                        ->rules([new SecureImageUpload])
                        ->maxSize(5120)
                        ->downloadable()
                        ->openable()
                        ->columnSpanFull(),
                    Textarea::make('notes')
                        ->label('Catatan Umum')
                        ->maxLength(2000)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),

            Section::make('Identitas & Data Umum (hasil kunjungan)')
                ->description('Data yang dicatat saat kunjungan. Tidak mengubah data utama koperasi.')
                ->schema([
                    TextInput::make('pad_number')
                        ->label('Nomor Badan Hukum')
                        ->maxLength(100),
                    TextInput::make('business_license_number')
                        ->label('Izin Usaha / NIB')
                        ->maxLength(100),
                    TextInput::make('npwp')
                        ->label('NPWP')
                        ->maxLength(32),
                    TextInput::make('members_male')
                        ->label('Anggota Pria')
                        ->helperText('Otomatis dari data anggota bila tersedia.')
                        ->numeric()
                        ->minValue(0)
                        ->live(onBlur: true),
                    TextInput::make('members_female')
                        ->label('Anggota Wanita')
                        ->helperText('Otomatis dari data anggota bila tersedia.')
                        ->numeric()
                        ->minValue(0)
                        ->live(onBlur: true),
                    Placeholder::make('members_total')
                        ->label('Total Anggota')
                        ->content(fn (Get $get): string => number_format(
                            (int) ($get('members_male') ?? 0) + (int) ($get('members_female') ?? 0),
                            0,
                            ',',
                            '.',
                        )),
                    Select::make('bank_name')
                        ->label('Nama Bank')
                        ->options(MonitoringBankOptions::options())
                        ->searchable()
                        ->native(false)
                        ->live(),
                    TextInput::make('bank_name_other')
                        ->label('Nama Bank Lainnya')
                        ->maxLength(100)
                        ->visible(fn (Get $get): bool => $get('bank_name') === MonitoringBankOptions::OTHER)
                        ->required(fn (Get $get): bool => $get('bank_name') === MonitoringBankOptions::OTHER)
                        ->dehydrated(fn (Get $get): bool => $get('bank_name') === MonitoringBankOptions::OTHER),
                    TextInput::make('bank_account_number')
                        ->label('Nomor Rekening')
                        ->maxLength(100),
                    TextInput::make('bank_account_holder_name')
                        ->label('Nama Pemilik Rekening')
                        ->maxLength(255),
                ])
                ->columns(3)
                ->collapsed()
                ->columnSpanFull(),

            Section::make('Angka Hasil Kunjungan')
                ->description('Diisi otomatis dari SIMERAHPUTIH saat periode dipilih. Tetap bisa diubah jika hasil kunjungan berbeda.')
                ->schema([
                    TextInput::make('business_volume_override')
                        ->label('Omset')
                        ->helperText('Prefill dari POS + marketplace periode terpilih.')
                        ->placeholder('Contoh: 10.000')
                        ->prefix('Rp')
                        ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                        ->minValue(0)
                        ->numeric(),
                    TextInput::make('assets_override')
                        ->label('Aset')
                        ->helperText('Prefill dari neraca di akhir periode.')
                        ->placeholder('Contoh: 10.000')
                        ->prefix('Rp')
                        ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                        ->minValue(0)
                        ->numeric(),
                    TextInput::make('capital_override')
                        ->label('Modal Sendiri')
                        ->helperText('Prefill dari ekuitas di akhir periode.')
                        ->placeholder('Contoh: 10.000')
                        ->prefix('Rp')
                        ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                        ->minValue(0)
                        ->numeric(),
                    TextInput::make('shu_override')
                        ->label('SHU')
                        ->helperText('Prefill dari laporan hasil usaha periode terpilih.')
                        ->placeholder('Contoh: 10.000')
                        ->prefix('Rp')
                        ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                        ->numeric(),
                ])
                ->columns(2)
                ->collapsed(false)
                ->columnSpanFull(),

            Section::make('Pokok Temuan & Rekomendasi')
                ->description('Per aspek KKPKK. Status tindak lanjut diisi saat edit (update progress). Keterlambatan dihitung otomatis 90 hari setelah tanggal LHP.')
                ->schema([
                    Repeater::make('findings')
                        ->relationship()
                        ->label('Temuan')
                        ->schema([
                            Select::make('aspect')
                                ->label('Aspek')
                                ->options(MonitoringAspect::options())
                                ->required()
                                ->native(false),
                            Textarea::make('finding')
                                ->label('Temuan')
                                ->required()
                                ->rows(2)
                                ->maxLength(2000),
                            Textarea::make('recommendation')
                                ->label('Saran / Rekomendasi')
                                ->required()
                                ->rows(2)
                                ->maxLength(2000),
                            Select::make('status')
                                ->label('Status tindak lanjut')
                                ->options(FollowUpStatus::options())
                                ->default(FollowUpStatus::Open->value)
                                ->required()
                                ->native(false)
                                ->live()
                                ->visible(fn (string $operation): bool => $operation === 'edit')
                                ->dehydrated(),
                            DatePicker::make('completed_at')
                                ->label('Tanggal selesai')
                                ->visible(fn (string $operation, Get $get): bool => $operation === 'edit'
                                    && $get('status') === FollowUpStatus::Done->value)
                                ->required(fn (string $operation, Get $get): bool => $operation === 'edit'
                                    && $get('status') === FollowUpStatus::Done->value),
                            FileUpload::make('evidence_path')
                                ->label('Bukti tindak lanjut (PDF)')
                                ->helperText('Wajib diunggah saat status Selesai.')
                                ->directory('cooperatives/monitoring-findings/evidence')
                                ->disk('s3-proxy')
                                ->visibility('public')
                                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                                ->acceptedFileTypes(['application/pdf'])
                                ->rules([new SecurePdfUpload])
                                ->validationMessages([
                                    'mimetypes' => 'File harus berupa PDF yang valid.',
                                    'required' => 'Bukti PDF wajib diunggah saat tindak lanjut ditandai selesai.',
                                ])
                                ->maxSize(5120)
                                ->downloadable()
                                ->openable()
                                ->storeFileNamesIn('evidence_original_name')
                                ->visible(fn (string $operation): bool => $operation === 'edit')
                                ->required(fn (string $operation, Get $get): bool => $operation === 'edit'
                                    && $get('status') === FollowUpStatus::Done->value)
                                ->columnSpanFull(),
                            Textarea::make('evidence_notes')
                                ->label('Catatan bukti')
                                ->rows(2)
                                ->maxLength(1000)
                                ->visible(fn (string $operation, Get $get): bool => $operation === 'edit'
                                    && (filled($get('evidence_path')) || $get('status') === FollowUpStatus::Done->value))
                                ->columnSpanFull(),
                        ])
                        ->mutateRelationshipDataBeforeCreateUsing(function (array $data, string $operation): array {
                            if ($operation !== 'create') {
                                return $data;
                            }

                            $data['status'] = FollowUpStatus::Open->value;
                            $data['completed_at'] = null;
                            $data['evidence_path'] = null;
                            $data['evidence_original_name'] = null;
                            $data['evidence_notes'] = null;

                            return $data;
                        })
                        ->orderColumn('sort')
                        ->defaultItems(0)
                        ->addActionLabel('Tambah temuan')
                        ->collapsible()
                        ->itemLabel(function (array $state): ?string {
                            $aspect = filled($state['aspect'] ?? null)
                                ? (MonitoringAspect::tryFrom((string) $state['aspect'])?->label() ?? 'Temuan')
                                : 'Temuan baru';
                            $status = FollowUpStatus::tryFrom((string) ($state['status'] ?? ''))?->label();

                            return $status && ($state['status'] ?? null) !== FollowUpStatus::Open->value
                                ? "{$aspect} · {$status}"
                                : $aspect;
                        })
                        ->columnSpanFull(),
                ])
                ->collapsed(false)
                ->columnSpanFull(),
        ]);
    }

    private static function applySystemPrefill(
        ?string $periodId,
        Set $set,
        Get $get,
        mixed $livewire,
        string $operation,
    ): void {
        if (blank($periodId)) {
            return;
        }

        $owner = self::resolveOwnerCooperative($livewire);
        $period = ReportingPeriod::query()->find((int) $periodId);

        if (! $owner instanceof Cooperative || ! $period instanceof ReportingPeriod) {
            return;
        }

        $prefill = app(MonitoringFormPrefillService::class)->for($owner, $period);

        foreach ($prefill as $field => $value) {
            if ($operation === 'edit' && filled($get($field))) {
                continue;
            }

            $set($field, $value);
        }
    }

    private static function resolveOwnerCooperative(mixed $livewire): ?Cooperative
    {
        if ($livewire instanceof RelationManager) {
            $owner = $livewire->getOwnerRecord();

            return $owner instanceof Cooperative ? $owner : null;
        }

        if ($livewire instanceof CreateRecord || $livewire instanceof EditRecord) {
            $parent = $livewire->getParentRecord();

            return $parent instanceof Cooperative ? $parent : null;
        }

        if ($livewire instanceof Model && method_exists($livewire, 'getParentRecord')) {
            $parent = $livewire->getParentRecord();

            return $parent instanceof Cooperative ? $parent : null;
        }

        return null;
    }
}
