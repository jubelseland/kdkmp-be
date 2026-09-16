<?php

namespace App\Filament\Resources\Members\Schemas;

use App\Models\User;
use App\Rules\SecureImageUpload;
use App\Rules\SecureMixedUpload;
use App\Services\MemberUserAccountService;
use App\Support\UploadHelper;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class MemberForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Data Member')
                    ->tabs([
                        // Tab 1: Data Akun User
                        Tab::make('Data Akun')
                            ->icon(Heroicon::UserCircle)
                            ->schema([
                                Section::make('Informasi Akun')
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
                                            ->required(fn (Get $get, $record): bool => filled($record?->user_id) || $get('user.account_mode') === 'create')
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
                                    ]),
                            ]),

                        // Tab 2: Informasi Pribadi
                        Tab::make('Data Anggota')
                            ->icon(Heroicon::Identification)
                            ->schema([
                                Section::make('Data Diri')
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
                                            ->required(),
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
                                            ->maxDate(now())
                                            ->required(),
                                        Textarea::make('address')
                                            ->label('Alamat')
                                            ->placeholder('Contoh: Jl. Raya Kosambi No. 789, Desa Kosambi, Kecamatan Sukadiri, Kabupaten Tangerang')
                                            ->rows(3)
                                            ->maxLength(500)
                                            ->required(),
                                    ])->columns(2),

                                Section::make('Informasi Tambahan')
                                    ->schema([
                                        Select::make('occupation')
                                            ->label('Pekerjaan')
                                            ->options([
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
                                            ])
                                            ->searchable(),
                                        Select::make('education')
                                            ->label('Pendidikan')
                                            ->options([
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
                                            ])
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
                                    ])->columns(2),
                            ]),

                        // Tab 3: Dokumen
                        Tab::make('Dokumen')
                            ->icon(Heroicon::Document)
                            ->schema([
                                Section::make('Dokumen Anggota')
                                    ->description('Anda bisa menambahkan dokumen sekarang atau nanti. Jika Anda mulai mengisi salah satu kolom, pastikan kolom lainnya juga diisi')
                                    ->schema([
                                        Repeater::make('member_documents')
                                            ->hiddenLabel()
                                            ->relationship('memberDocuments')
                                            ->schema([
                                                Select::make('document_type')
                                                    ->label('Jenis Dokumen')
                                                    ->options([
                                                        'ktp' => 'KTP',
                                                        'kk' => 'Kartu Keluarga',
                                                        'npwp' => 'NPWP',
                                                        'salary_slip' => 'Slip Gaji',
                                                        'selfie_photo' => 'Foto Selfie',
                                                        'other' => 'Lainnya',
                                                    ])
                                                    ->searchable()
                                                    ->required(fn ($get) => ! empty($get('file_path'))),
                                                FileUpload::make('file_path')
                                                    ->label('File Dokumen')
                                                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                                                    ->rules([new SecureMixedUpload])
                                                    ->validationMessages([
                                                        'mimetypes' => 'File harus berupa PDF atau gambar yang valid (JPG, PNG, GIF, WEBP).',
                                                    ])
                                                    ->maxSize(2048)
                                                    ->helperText('Maksimal 2MB. Format yang diperbolehkan: PDF, JPG, PNG, JPEG.')
                                                    ->directory('members/documents')
                                                    ->disk('s3-proxy')
                                                    ->visibility('public')
                                                    ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                                                    ->required(fn ($get) => ! empty($get('document_type'))),
                                            ])
                                            ->itemLabel(fn (array $state): ?string => $state['document_type'] ?? 'Dokumen')
                                            ->addActionLabel('Tambah Dokumen')
                                            ->mutateRelationshipDataBeforeCreateUsing(function (array $data): ?array {
                                                // Skip jika tidak ada data yang diisi
                                                if (empty($data['document_type']) && empty($data['file_path'])) {
                                                    return null; // Return null untuk skip
                                                }

                                                return $data;
                                            })
                                            ->mutateRelationshipDataBeforeSaveUsing(function (array $data): ?array {
                                                // Skip jika tidak ada data yang diisi
                                                if (empty($data['document_type']) && empty($data['file_path'])) {
                                                    return null; // Return null untuk skip
                                                }

                                                return $data;
                                            }),
                                    ]),
                            ]),

                        // Tab 5: Rekening Bank
                        Tab::make('Rekening Bank')
                            ->icon(Heroicon::Banknotes)
                            ->schema([
                                Section::make('Rekening Bank Anggota')
                                    ->description('Anda bisa menambahkan rekening bank sekarang atau nanti. Jika Anda mulai mengisi salah satu kolom, pastikan kolom lainnya juga diisi')
                                    ->schema([
                                        Repeater::make('member_bank_accounts')
                                            ->hiddenLabel()
                                            ->relationship('memberBankAccounts')
                                            ->schema([
                                                TextInput::make('bank_name')
                                                    ->label('Nama Bank')
                                                    ->placeholder('Contoh: BCA')
                                                    ->maxLength(100)
                                                    ->required(fn ($get) => ! empty($get('account_number')) || ! empty($get('account_holder_name'))),
                                                TextInput::make('account_number')
                                                    ->label('Nomor Rekening')
                                                    ->placeholder('Contoh: 1234567890')
                                                    ->maxLength(50)
                                                    ->required(fn ($get) => ! empty($get('bank_name')) || ! empty($get('account_holder_name'))),
                                                TextInput::make('account_holder_name')
                                                    ->label('Nama Pemegang Rekening')
                                                    ->placeholder('Contoh: John Doe')
                                                    ->maxLength(255)
                                                    ->required(fn ($get) => ! empty($get('bank_name')) || ! empty($get('account_number'))),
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
                                            ])
                                            ->addActionLabel('Tambah Rekening')
                                            ->itemLabel(fn (array $state): ?string => $state['bank_name'] ?? 'Rekening Bank')
                                            ->mutateRelationshipDataBeforeCreateUsing(function (array $data): ?array {
                                                // Skip jika tidak ada data yang diisi
                                                if (empty($data['bank_name']) && empty($data['account_number']) && empty($data['account_holder_name'])) {
                                                    return null; // Return null untuk skip
                                                }

                                                return $data;
                                            })
                                            ->mutateRelationshipDataBeforeSaveUsing(function (array $data): ?array {
                                                // Skip jika tidak ada data yang diisi
                                                if (empty($data['bank_name']) && empty($data['account_number']) && empty($data['account_holder_name'])) {
                                                    return null; // Return null untuk skip
                                                }

                                                return $data;
                                            }),
                                    ]),
                            ]),

                    ])
                    ->activeTab(2)
                    ->columnSpanFull(),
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
