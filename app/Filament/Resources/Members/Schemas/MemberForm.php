<?php

namespace App\Filament\Resources\Members\Schemas;

use App\Models\Member;
use App\Models\User;
use App\Rules\SecureImageUpload;
use App\Services\MemberUserAccountService;
use App\Support\PhoneNumber;
use App\Support\UploadHelper;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class MemberForm
{
    /**
     * Jenis dokumen anggota: kode di database => label.
     *
     * @var array<string, string>
     */
    public const DOCUMENT_TYPES = [
        'ktp' => 'KTP',
        'kk' => 'Kartu Keluarga',
        'npwp' => 'NPWP',
        'salary_slip' => 'Slip Gaji',
        'selfie_photo' => 'Foto Selfie',
        'other' => 'Lainnya',
    ];

    /**
     * Pekerjaan anggota: kode di database => label.
     *
     * @var array<string, string>
     */
    public const OCCUPATIONS = [
        'tidak_bekerja' => 'Tidak Bekerja',
        'pelajar' => 'Pelajar/Mahasiswa',
        'pns' => 'Pegawai Negeri Sipil (PNS)',
        'tni' => 'TNI',
        'polri' => 'Polri',
        'karyawan_swasta' => 'Karyawan Swasta',
        'karyawan_bumn' => 'Karyawan BUMN',
        'karyawan_bumd' => 'Karyawan BUMD',
        'buruh' => 'Buruh',
        'petani' => 'Petani',
        'peternak' => 'Peternak',
        'nelayan' => 'Nelayan',
        'wiraswasta' => 'Wiraswasta',
        'pedagang' => 'Pedagang',
        'guru' => 'Guru',
        'dosen' => 'Dosen',
        'dokter' => 'Dokter',
        'bidan' => 'Bidan',
        'perawat' => 'Perawat',
        'apoteker' => 'Apoteker',
        'tenaga_kesehatan_lain' => 'Tenaga Kesehatan Lain',
        'sopir' => 'Sopir',
        'tukang_bangunan' => 'Tukang Bangunan',
        'tukang_ojek' => 'Tukang Ojek',
        'tukang_listrik' => 'Tukang Listrik',
        'tukang_kayu' => 'Tukang Kayu',
        'tukang_jahit' => 'Tukang Jahit',
        'tukang_cukur' => 'Tukang Cukur',
        'tukang_kebun' => 'Tukang Kebun',
        'tukang_parkir' => 'Tukang Parkir',
        'tukang_sapu' => 'Tukang Sapu',
        'pensiunan' => 'Pensiunan',
        'seniman' => 'Seniman',
        'artis' => 'Artis',
        'atlet' => 'Atlet',
        'pengacara' => 'Pengacara',
        'notaris' => 'Notaris',
        'akuntan' => 'Akuntan',
        'arsitek' => 'Arsitek',
        'konsultan' => 'Konsultan',
        'ustadz' => 'Ustadz/Ustadzah',
        'pendeta' => 'Pendeta',
        'pastor' => 'Pastor',
        'biksu' => 'Biksu',
        'biarawati' => 'Biarawati',
        'politis' => 'Politisi',
        'pejabat_pemerintah' => 'Pejabat Pemerintah',
        'pengusaha' => 'Pengusaha',
        'manajer' => 'Manajer',
        'direktur' => 'Direktur',
        'staf_administrasi' => 'Staf Administrasi',
        'pramugari' => 'Pramugari',
        'pramugara' => 'Pramugara',
        'pramusaji' => 'Pramusaji',
        'pramuniaga' => 'Pramuniaga',
        'satpam' => 'Satpam',
        'security' => 'Security',
        'pemulung' => 'Pemulung',
        'asisten_rumah_tangga' => 'Asisten Rumah Tangga',
        'pembantu' => 'Pembantu',
        'baby_sitter' => 'Baby Sitter',
        'suster' => 'Suster',
        'montir' => 'Montir',
        'mekanik' => 'Mekanik',
        'driver_online' => 'Driver Online',
        'desainer' => 'Desainer',
        'programmer' => 'Programmer',
        'teknisi' => 'Teknisi',
        'peneliti' => 'Peneliti',
        'penulis' => 'Penulis',
        'editor' => 'Editor',
        'fotografer' => 'Fotografer',
        'videografer' => 'Videografer',
        'lainnya' => 'Lainnya',
    ];

    /**
     * Pendidikan terakhir anggota: kode di database => label.
     *
     * @var array<string, string>
     */
    public const EDUCATIONS = [
        'tidak_sekolah' => 'Tidak Sekolah',
        'paud' => 'PAUD',
        'tk' => 'TK/RA',
        'sd' => 'SD/MI/Sederajat',
        'smp' => 'SMP/MTs/Sederajat',
        'sma' => 'SMA/MA/SMK/Sederajat',
        'd1' => 'Diploma 1 (D1)',
        'd2' => 'Diploma 2 (D2)',
        'd3' => 'Diploma 3 (D3)',
        's1' => 'Sarjana (S1/D4)',
        's2' => 'Magister (S2)',
        's3' => 'Doktor (S3)',
        'lainnya' => 'Lainnya',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Tambah dan ubah anggota memakai susunan yang sama: satu halaman berisi bagian-bagian
                // yang bisa dilipat. Dokumen, rekening bank, dan alamat pengiriman ada di tab halaman
                // (relation manager) pada halaman Ubah dan Lihat.
                Group::make([
                    self::personalSection(),
                    self::additionalSection()
                        ->collapsible()
                        ->collapsed(fn (string $operation): bool => $operation === 'create'),
                    // Akses login terlipat kecuali anggota sudah punya akun.
                    self::accountSection()
                        ->collapsible()
                        ->collapsed(fn (string $operation, $record): bool => $operation === 'create' || blank($record?->user_id)),
                ])->columnSpanFull(),
            ]);
    }

    private static function personalSection(): Section
    {
        return Section::make('Data Diri')
            ->schema([
                TextInput::make('nik')
                    ->label('NIK')
                    ->placeholder('Contoh: 3201234567890123')
                    ->rule(function ($get, $record) {
                        $cooperativeId = $get('cooperative_id')
                            ?? Filament::getTenant()?->id
                            ?? Auth::user()?->cooperative_id
                            ?? $record?->cooperative_id;

                        // Aktif saja; soft-deleted NIK di-restore di CreateMember.
                        $rule = Rule::unique('members', 'nik')
                            ->whereNull('deleted_at')
                            ->ignore($record?->id);

                        if ($cooperativeId) {
                            $rule->where('cooperative_id', $cooperativeId);
                        }

                        return $rule;
                    })
                    ->maxLength(16)
                    ->minLength(16)
                    ->required(),
                TextInput::make('full_name')
                    ->label('Nama Lengkap')
                    ->placeholder('Contoh: John Doe')
                    ->required()
                    ->maxLength(255),
                TextInput::make('phone')
                    ->label('No. Telepon')
                    ->placeholder('Contoh: 081234567890')
                    ->tel()
                    ->maxLength(20)
                    ->required()
                    ->helperText(fn (?Member $record): ?string => match (true) {
                        blank($record?->user?->phone) => null,
                        $record->user->phone_verified_at !== null => 'Nomor login anggota (sudah diverifikasi). Jika diubah, anggota masuk memakai nomor baru dan harus verifikasi ulang.',
                        default => 'Nomor login anggota (belum diverifikasi). Jika diubah, anggota masuk memakai nomor baru.',
                    })
                    ->rules(fn (?Member $record): array => blank($record?->user?->phone) ? [] : [
                        function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                            $phone = PhoneNumber::normalize((string) $value);

                            if (! $phone) {
                                $fail('Format nomor HP tidak valid.');
                            } elseif (User::withTrashed()->where('phone', $phone)->whereKeyNot($record->user_id)->exists()) {
                                $fail('Nomor HP sudah dipakai akun lain.');
                            }
                        },
                    ]),
                TextInput::make('birth_place')
                    ->label('Tempat Lahir')
                    ->placeholder('Contoh: Bandung')
                    ->maxLength(100),
                Radio::make('gender')
                    ->label('Jenis Kelamin')
                    ->options([
                        'male' => 'Laki-laki',
                        'female' => 'Perempuan',
                    ])
                    ->inline()
                    ->required(),
                DatePicker::make('birth_date')
                    ->label('Tanggal Lahir')
                    ->maxDate(now()),
                DatePicker::make('join_date')
                    ->label('Tanggal Bergabung')
                    // Anggota yang ditambahkan umumnya bergabung hari ini; tidak mengubah data yang sudah ada.
                    ->default(now())
                    ->maxDate(now())
                    ->required(),
                Textarea::make('address')
                    ->label('Alamat')
                    ->placeholder('Contoh: Jl. Raya Kosambi No. 789, Desa Kosambi, Kecamatan Sukadiri, Kabupaten Tangerang')
                    ->rows(3)
                    ->maxLength(500)
                    ->required(),
            ])->columns(2);
    }

    private static function additionalSection(): Section
    {
        return Section::make('Informasi Tambahan')
            ->schema([
                Select::make('occupation')
                    ->label('Pekerjaan')
                    ->options(self::OCCUPATIONS)
                    ->searchable(),
                Select::make('education')
                    ->label('Pendidikan')
                    ->options(self::EDUCATIONS)
                    ->searchable(),
                TextInput::make('monthly_income')
                    ->label('Penghasilan Bulanan')
                    ->prefix('Rp')
                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                    ->numeric()
                    ->minValue(0)
                    ->nullable(),
                TextInput::make('emergency_contact_name')
                    ->label('Nama Kontak Darurat')
                    ->placeholder('Contoh: Budi Santoso')
                    ->maxLength(255),
                TextInput::make('emergency_contact_phone')
                    ->label('No. Telepon Kontak Darurat')
                    ->placeholder('Contoh: 081234567890')
                    ->tel()
                    ->maxLength(20),
                FileUpload::make('profile_photo')
                    ->label('Foto Profil')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                    ->rules([new SecureImageUpload])
                    ->validationMessages([
                        'mimetypes' => 'File harus berupa gambar yang valid (JPG, PNG, GIF, atau WEBP).',
                    ])
                    ->directory('members/profile_photos')
                    ->disk('s3-proxy')
                    ->visibility('public')
                    ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute()),
            ])->columns(2);
    }

    private static function accountSection(): Section
    {
        return Section::make('Informasi Akun')
            ->description(fn ($record) => filled($record?->user_id)
                ? 'Akun ini dipakai untuk panel dan aplikasi. Kosongkan kata sandi jika tidak ingin mengubahnya.'
                : 'Anggota biasa tidak perlu akun. Pengurus adalah anggota yang sama: tautkan akun yang sudah ada, atau buat login baru.')
            ->schema([
                Radio::make('user.account_mode')
                    ->label('Akses login')
                    ->options([
                        'none' => 'Tidak perlu login',
                        'link' => 'Tautkan akun yang sudah ada',
                        'create' => 'Buat akun baru',
                    ])
                    ->descriptions([
                        'none' => 'Untuk anggota biasa. Tidak bisa masuk panel atau aplikasi.',
                        'link' => 'Pengurus yang sudah punya akun pengelola. Satu orang, satu akun.',
                        'create' => 'Pengurus atau anggota yang belum punya akun login.',
                    ])
                    ->default('none')
                    ->live()
                    ->dehydrated(false)
                    ->visible(fn ($record): bool => blank($record?->user_id))
                    ->afterStateUpdated(function (mixed $state, Set $set, Get $get): void {
                        if ($state !== 'link') {
                            $set('user.link_user_id', null);
                        }

                        if ($state !== 'create') {
                            $set('user.email', null);
                            $set('user.password', null);
                        }

                        if ($state === 'create' && blank($get('user.name'))) {
                            $set('user.name', $get('full_name'));
                        }

                        if ($state === 'none') {
                            $set('user.name', null);
                        }
                    }),
                Select::make('user.link_user_id')
                    ->label('Akun pengelola')
                    ->options(function (Get $get, $record): array {
                        $cooperativeId = self::resolveCooperativeId($get, $record);

                        if (! $cooperativeId) {
                            return [];
                        }

                        return app(MemberUserAccountService::class)
                            ->linkableManagerOptions($cooperativeId);
                    })
                    ->searchable()
                    ->preload()
                    ->required(fn (Get $get, $record): bool => blank($record?->user_id) && $get('user.account_mode') === 'link')
                    ->visible(fn (Get $get, $record): bool => blank($record?->user_id) && $get('user.account_mode') === 'link')
                    ->dehydrated(fn (Get $get, $record): bool => blank($record?->user_id) && $get('user.account_mode') === 'link')
                    ->helperText('Hanya pengelola koperasi ini yang belum tertaut ke anggota lain.'),
                TextInput::make('user.name')
                    ->label('Nama pada akun')
                    ->placeholder('Contoh: John Doe')
                    ->maxLength(255)
                    ->visible(fn (Get $get, $record): bool => filled($record?->user_id) || $get('user.account_mode') === 'create')
                    ->dehydrated(fn (Get $get, $record): bool => filled($record?->user_id) || $get('user.account_mode') === 'create')
                    ->required(fn (Get $get, $record): bool => filled($record?->user_id) || $get('user.account_mode') === 'create'),
                TextInput::make('user.email')
                    ->label('Email')
                    ->placeholder('Contoh: john.doe@example.com')
                    ->email()
                    ->maxLength(255)
                    ->visible(fn (Get $get, $record): bool => filled($record?->user_id) || $get('user.account_mode') === 'create')
                    ->dehydrated(fn (Get $get, $record): bool => filled($record?->user_id) || $get('user.account_mode') === 'create')
                    ->required(fn (Get $get): bool => $get('user.account_mode') === 'create')
                    ->rules(fn (Get $get, $record) => [
                        'nullable',
                        'email',
                        function (string $attribute, mixed $value, \Closure $fail) use ($get, $record): void {
                            if (blank($value)) {
                                return;
                            }

                            if (blank($record?->user_id) && $get('user.account_mode') !== 'create') {
                                return;
                            }

                            self::validateMemberUserEmail((string) $value, $get, $record, $fail);
                        },
                    ]),
                TextInput::make('user.password')
                    ->label('Kata Sandi')
                    ->password()
                    ->revealable()
                    ->maxLength(255)
                    ->minLength(8)
                    ->autocomplete('new-password')
                    ->visible(fn (Get $get, $record): bool => filled($record?->user_id) || $get('user.account_mode') === 'create')
                    ->required(fn (Get $get, $record): bool => blank($record?->user_id) && $get('user.account_mode') === 'create')
                    ->dehydrated(fn ($state, Get $get, $record): bool => filled($state) && (filled($record?->user_id) || $get('user.account_mode') === 'create'))
                    ->helperText(fn ($record) => filled($record?->user_id)
                        ? 'Kosongkan jika tidak ingin mengubah kata sandi.'
                        : 'Wajib diisi untuk akun login baru.'),
            ]);
    }

    protected static function resolveCooperativeId(mixed $get, mixed $record): ?int
    {
        $cooperativeId = $get('cooperative_id')
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id
            ?? $record?->cooperative_id;

        return $cooperativeId ? (int) $cooperativeId : null;
    }

    protected static function validateMemberUserEmail(string $email, mixed $get, mixed $record, \Closure $fail): void
    {
        $existing = User::query()
            ->where('email', strtolower(trim($email)))
            ->first();

        if (! $existing) {
            return;
        }

        if ($record?->user_id && (int) $existing->id === (int) $record->user_id) {
            return;
        }

        $fail('Email sudah digunakan. Jika ini pengelola yang sama, pilih tautkan akun.');
    }
}
