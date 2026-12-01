<?php

namespace App\Filament\Resources\Cooperatives\Schemas;

use App\Models\Cooperative;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Rules\SecureImageUpload;
use App\Rules\SecurePdfUpload;
use App\Support\UploadHelper;
use Cheesegrits\FilamentGoogleMaps\Fields\Map;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CooperativeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        ...self::logoFields(),
                        ...self::registrationFields(),
                        ...self::establishedDateFields(),
                        ...self::contactFields(),
                        ...self::regionFields(),
                        ...self::addressFields(),
                        ...self::mapFields(),
                        ...self::documentFields(),
                    ]),
            ])->columns(1);
    }

    /**
     * Wilayah administratif.
     *
     * @return array<int, Component>
     */
    public static function regionFields(): array
    {
        return [
            Select::make('province_id')
                ->label('Provinsi')
                ->options(Province::query()
                    ->orderBy('name')
                    ->pluck('name', 'id'))
                ->searchable()
                ->preload()
                ->live()
                ->dehydrated(false)
                ->afterStateUpdated(function ($state, callable $set) {
                    $set('regency_id', null);
                    $set('district_id', null);
                    $set('village_id', null);
                }),
            Select::make('regency_id')
                ->label('Kabupaten/Kota')
                ->options(function ($get) {
                    $provinceId = $get('province_id');
                    if (! $provinceId) {
                        return [];
                    }

                    return Regency::query()
                        ->where('province_id', $provinceId)
                        ->orderBy('name')
                        ->pluck('name', 'id');
                })
                ->searchable()
                ->preload()
                ->live()
                ->dehydrated(false)
                ->disabled(fn ($get) => blank($get('province_id')))
                ->afterStateUpdated(function ($state, callable $set) {
                    $set('district_id', null);
                    $set('village_id', null);
                }),
            Select::make('district_id')
                ->label('Kecamatan')
                ->options(function ($get) {
                    $regencyId = $get('regency_id');
                    if (! $regencyId) {
                        return [];
                    }

                    return District::query()
                        ->where('regency_id', $regencyId)
                        ->orderBy('name')
                        ->pluck('name', 'id');
                })
                ->searchable()
                ->preload()
                ->live()
                ->dehydrated(false)
                ->disabled(fn ($get) => blank($get('regency_id')))
                ->afterStateUpdated(function ($state, callable $set) {
                    $set('village_id', null);
                }),
            Select::make('village_id')
                ->label('Desa/Kelurahan')
                ->options(function ($get) {
                    $districtId = $get('district_id');
                    if (! $districtId) {
                        return [];
                    }

                    return Village::query()
                        ->where('district_id', $districtId)
                        ->orderBy('name')
                        ->pluck('name', 'id');
                })
                ->searchable()
                ->live()
                ->nullable()
                ->required(fn (): bool => self::villageRequiredForCurrentPanel())
                ->helperText(fn (): string => self::villageRequiredForCurrentPanel()
                    ? 'Wajib untuk koperasi Merah Putih (KDKMP) agar terikat wilayah desa.'
                    : 'Opsional untuk koperasi umum; boleh dikosongkan jika belum dipetakan ke master wilayah.')
                ->disabled(fn ($get) => blank($get('district_id'))),
        ];
    }

    /**
     * Nama, nomor induk, dan badan hukum.
     *
     * @return array<int, Component>
     */
    public static function registrationFields(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama Koperasi')
                ->placeholder('KOPERASI DESA MERAH PUTIH KOSAMBI SUKADIRI')
                ->required()
                ->maxLength(255),
            TextInput::make('nik')
                ->label('Nomor Induk Koperasi')
                ->placeholder('3201234567890123')
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            TextInput::make('legal_number')
                ->label('Nomor Badan Hukum')
                ->placeholder('AHU-0033698.AH.01.29.TAHUN 2025')
                ->maxLength(255)
                ->unique(ignoreRecord: true),
        ];
    }

    /**
     * Alamat tertulis beserta RT, RW, dan kode pos.
     *
     * @return array<int, Component>
     */
    public static function addressFields(): array
    {
        return [
            Textarea::make('address')
                ->label('Alamat Koperasi')
                ->placeholder('Jl. Raya Kosambi No. 123, Desa Kosambi, Kecamatan Sukadiri, Kabupaten Tangerang')
                ->columnSpanFull()
                ->live()
                ->afterStateUpdated(function ($state, callable $set): void {
                    if (filled($state)) {
                        $set('address_is_manual', true);
                    }
                }),
            Grid::make(3)
                ->schema([
                    TextInput::make('rt')
                        ->label('RT')
                        ->placeholder('001')
                        ->inputMode('numeric')
                        ->maxLength(10),
                    TextInput::make('rw')
                        ->label('RW')
                        ->placeholder('002')
                        ->inputMode('numeric')
                        ->maxLength(10),
                    TextInput::make('postal_code')
                        ->label('Kode Pos')
                        ->placeholder('15560')
                        ->inputMode('numeric')
                        ->rule('digits:5')
                        ->validationMessages(['digits' => 'Kode pos harus 5 angka.']),
                ])
                ->columnSpanFull(),
        ];
    }

    /**
     * Pencarian lokasi dan titik peta.
     *
     * @return array<int, Component>
     */
    public static function mapFields(): array
    {
        return [
            Hidden::make('address_is_manual')
                ->default(false)
                ->dehydrated(false),

            TextInput::make('geocomplete_query')
                ->label('Cari lokasi di Google')
                ->placeholder('Ketik nama jalan, kelurahan, atau kota lalu pilih dari daftar')
                ->helperText('Hanya untuk menemukan titik di peta. Alamat resmi koperasi diisi di kolom "Alamat Koperasi" di atas.')
                ->dehydrated(false)
                ->maxLength(255)
                ->columnSpanFull()
                ->live()
                ->afterStateUpdated(function ($state, callable $set, callable $get): void {
                    // Sinkronkan alamat koperasi dari hasil peta,
                    // tapi jangan timpa jika user sudah edit manual.
                    if (! filled($state)) {
                        return;
                    }

                    if ($get('address_is_manual')) {
                        return;
                    }

                    $set('address', $state);
                }),

            Map::make('location')
                ->label('Lokasi di peta')
                ->helperText('Cari alamat di kolom di atas, geser pin, atau gunakan lokasi perangkat. Koordinat tersimpan otomatis.')
                ->columnSpanFull()
                ->mapControls([
                    'mapTypeControl' => true,
                    'scaleControl' => true,
                    'streetViewControl' => false,
                    'rotateControl' => false,
                    'fullscreenControl' => true,
                    'searchBoxControl' => false,
                    'zoomControl' => true,
                ])
                ->height('420px')
                ->defaultZoom(16)
                ->defaultLocation([-6.2744, 106.4855])
                ->autocomplete(
                    fieldName: 'geocomplete_query',
                    countries: ['id'],
                )
                ->autocompleteReverse()
                ->draggable()
                ->clickable()
                ->geolocate()
                ->geolocateLabel('Gunakan lokasi saya')
                ->when(app()->isLocal(), fn (Map $map) => $map->debug())
                ->reactive()
                ->afterStateUpdated(function ($state, callable $set): void {
                    if (! is_array($state) || ! isset($state['lat'], $state['lng'])) {
                        return;
                    }

                    $set('latitude', $state['lat']);
                    $set('longitude', $state['lng']);
                }),

            Hidden::make('latitude')->dehydrated(),
            Hidden::make('longitude')->dehydrated(),
        ];
    }

    /**
     * Telepon dan email.
     *
     * @return array<int, Component>
     */
    public static function contactFields(): array
    {
        return [
            TextInput::make('phone')
                ->label('Nomor Telepon Koperasi')
                ->tel()
                ->placeholder('+6281234567890')
                ->maxLength(255),
            TextInput::make('email')
                ->label('Email Koperasi')
                ->email()
                ->placeholder('admin@koperasikosambi.co.id')
                ->maxLength(255),
        ];
    }

    /**
     * Tanggal berdiri.
     *
     * @return array<int, Component>
     */
    public static function establishedDateFields(): array
    {
        return [
            DatePicker::make('established_date')
                ->label('Tanggal Berdiri')
                ->date()
                ->columnSpanFull(),
        ];
    }

    /**
     * Logo koperasi.
     *
     * @return array<int, Component>
     */
    public static function logoFields(): array
    {
        return [
            FileUpload::make('logo')
                ->label('Logo Koperasi')
                ->image()
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                ->rules([new SecureImageUpload])
                ->validationMessages([
                    'mimetypes' => 'File harus berupa gambar yang valid (JPG, PNG, GIF, atau WEBP).',
                ])
                ->directory('cooperatives/logos')
                ->disk('s3-proxy')
                ->visibility('public')
                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                ->imageEditor()
                ->maxSize(2048)
                ->helperText('Upload logo koperasi (maksimal 2MB)')
                ->columnSpanFull(),
        ];
    }

    /**
     * Berkas AD dan ART.
     *
     * @return array<int, Component>
     */
    public static function documentFields(): array
    {
        return [
            FileUpload::make('ad_file')
                ->label('File AD (Anggaran Dasar)')
                ->directory('cooperatives/ad')
                ->disk('s3-proxy')
                ->visibility('public')
                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                ->acceptedFileTypes(['application/pdf'])
                ->rules([new SecurePdfUpload])
                ->validationMessages([
                    'mimetypes' => 'File harus berupa PDF yang valid.',
                ])
                ->maxSize(5120)
                ->helperText('Upload file Anggaran Dasar dalam format PDF (maksimal 5MB)')
                ->downloadable()
                ->openable()
                ->columnSpanFull(),
            FileUpload::make('art_file')
                ->label('File ART (Anggaran Rumah Tangga)')
                ->directory('cooperatives/art')
                ->disk('s3-proxy')
                ->visibility('public')
                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                ->acceptedFileTypes(['application/pdf'])
                ->rules([new SecurePdfUpload])
                ->validationMessages([
                    'mimetypes' => 'File harus berupa PDF yang valid.',
                ])
                ->maxSize(5120)
                ->helperText('Upload file Anggaran Rumah Tangga dalam format PDF (maksimal 5MB)')
                ->downloadable()
                ->openable()
                ->columnSpanFull(),
        ];
    }

    /**
     * Isi pilihan wilayah bertingkat dan titik peta dari data koperasi yang tersimpan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fillLocationState(array $data, Cooperative $cooperative): array
    {
        if (! empty($data['village_id'])) {
            $village = Village::with(['district.regency.province'])->find($data['village_id']);

            if ($village) {
                $data['province_id'] = $village->district->regency->province_id;
                $data['regency_id'] = $village->district->regency_id;
                $data['district_id'] = $village->district_id;
            }
        }

        // Hydrasi field peta dari kolom koordinat
        if (! empty($cooperative->latitude) && ! empty($cooperative->longitude)) {
            $data['location'] = [
                'lat' => (float) $cooperative->latitude,
                'lng' => (float) $cooperative->longitude,
            ];
        }

        return $data;
    }

    /**
     * Panel koperasi umum mengizinkan koperasi tanpa pemetaan desa (village_id null).
     */
    protected static function villageRequiredForCurrentPanel(): bool
    {
        $panelId = Filament::getCurrentPanel()?->getId() ?? '';

        return ! in_array($panelId, ['superadmin-umum', 'koperasi'], true);
    }
}
