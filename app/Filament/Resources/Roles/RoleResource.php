<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles;

use App\Enums\RoleAudience;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\ViewRole;
use App\Models\Cooperative;
use App\Models\Role;
use App\Support\Shield\ShieldPermissionUi;
use BezhanSalleh\FilamentShield\Resources\Roles\RoleResource as ShieldRoleResource;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Panel;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Component as Livewire;

class RoleResource extends ShieldRoleResource
{
    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Peran';

    protected static ?string $modelLabel = 'Peran';

    protected static ?string $pluralModelLabel = 'Peran';

    /**
     * Role katalog memakai team_id=0. Scope tenant Filament (admin_tenancy)
     * memfilter roles.team_id = cooperative_id dan memutus hasPermissionViaRole.
     */
    public static function isScopedToTenant(): bool
    {
        return false;
    }

    public static function registerTenancyModelGlobalScope(Panel $panel): void
    {
        // no-op: jangan pasang admin_tenancy / koperasi_tenancy pada model Role
    }

    public static function shouldRegisterNavigation(): bool
    {
        return Filament::getCurrentPanel()?->getId() === 'ops';
    }

    public static function canAccess(): bool
    {
        return Filament::getCurrentPanel()?->getId() === 'ops'
            && parent::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make()
                    ->schema([
                        Section::make()
                            ->schema([
                                TextInput::make('name')
                                    ->label(__('filament-shield::filament-shield.field.name'))
                                    ->required()
                                    ->maxLength(255)
                                    ->unique(ignoreRecord: true),

                                TextInput::make('guard_name')
                                    ->label(__('filament-shield::filament-shield.field.guard_name'))
                                    ->default('web')
                                    ->nullable()
                                    ->maxLength(255),

                                Select::make('audience')
                                    ->label('Audiens')
                                    ->options(collect(RoleAudience::cases())->mapWithKeys(
                                        fn (RoleAudience $audience): array => [$audience->value => $audience->label()]
                                    ))
                                    ->default(RoleAudience::Cooperative->value)
                                    ->required()
                                    ->live()
                                    ->helperText('Menyaring tab Resources (domain) dan Pages/Widgets (portal) yang relevan.'),

                                Select::make('cooperative_ids')
                                    ->label('Batasi ke koperasi')
                                    ->options(
                                        fn (): array => Cooperative::query()
                                            ->orderBy('name')
                                            ->pluck('name', 'id')
                                            ->all()
                                    )
                                    ->multiple()
                                    ->searchable()
                                    ->preload()
                                    ->visible(fn (Get $get): bool => self::audienceAllowsVisibility($get('audience')))
                                    ->dehydrated(fn (Get $get): bool => self::audienceAllowsVisibility($get('audience')))
                                    ->helperText('Kosongkan = tampil di semua koperasi. Isi = hanya koperasi terpilih.'),

                                static::getSelectAllFormComponent(),
                            ])
                            ->columns([
                                'sm' => 2,
                                'lg' => 3,
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                static::getShieldFormComponents(),
            ]);
    }

    public static function getShieldFormComponents(): Component
    {
        return Grid::make(1)
            ->schema([
                View::make('filament.resources.roles.permission-search'),
                parent::getShieldFormComponents(),
            ])
            ->columnSpanFull();
    }

    /**
     * Tombol pilih semua/batalkan semua bergantian tampil (x-show). Bila tombol yang
     * sedang fokus tersembunyi, komponen Tabs Filament memindahkan fokus ke header tab dan
     * men-scroll halaman ke atas. Mencegah fokus saat mousedown menghindari lompatan itu.
     */
    public static function bulkToggleableAction(Action $action, Component $component, Livewire $livewire, Set $set, bool $resetState = false): void
    {
        parent::bulkToggleableAction($action, $component, $livewire, $set, $resetState);

        $action->extraAttributes(['x-on:mousedown.prevent' => ''], merge: true);
    }

    public static function getTabFormComponentForResources(): Component
    {
        return static::shield()->hasSimpleResourcePermissionView()
            ? static::getTabFormComponentForSimpleResourcePermissionsView()
            : Tab::make('resources')
                ->label(__('filament-shield::filament-shield.resources'))
                ->visible(fn (): bool => Utils::isResourceTabEnabled())
                ->badge(static::getResourceTabBadgeCount())
                ->schema(self::domainResourceSections());
    }

    public static function getTabFormComponentForPage(): Component
    {
        $grouped = ShieldPermissionUi::groupedPageOptions();
        $count = collect($grouped)->sum(fn (array $options): int => count($options));

        return Tab::make('pages')
            ->label(__('filament-shield::filament-shield.pages'))
            ->visible(fn (): bool => Utils::isPageTabEnabled() && $count > 0)
            ->badge($count)
            ->schema(self::pagePermissionSections($grouped));
    }

    public static function getTabFormComponentForWidget(): Component
    {
        $grouped = ShieldPermissionUi::groupedWidgetOptions();
        $count = collect($grouped)->sum(fn (array $options): int => count($options));

        return Tab::make('widgets')
            ->label(__('filament-shield::filament-shield.widgets'))
            ->visible(fn (): bool => Utils::isWidgetTabEnabled() && $count > 0)
            ->badge($count)
            ->schema(self::portalPermissionSections('widgets', $grouped));
    }

    public static function getTabFormComponentForCustomPermissions(): Component
    {
        $options = ShieldPermissionUi::opsCustomPermissionOptions();
        $count = count($options);

        return Tab::make('custom_permissions')
            ->label('Sistem')
            ->visible(fn (Get $get): bool => Utils::isCustomPermissionTabEnabled()
                && $count > 0
                && self::portalVisibleForAudience(ShieldPermissionUi::PORTAL_OPS, $get('audience')))
            ->badge($count)
            ->schema([
                Section::make('Operasional platform')
                    ->description('Backup dan permission kustom khusus portal ops.')
                    ->compact()
                    ->collapsible()
                    ->schema([
                        static::getCheckboxListFormComponent(
                            name: 'custom_permissions_tab',
                            options: $options,
                        ),
                    ]),
            ]);
    }

    /**
     * @return array<int, Component>
     */
    private static function domainResourceSections(): array
    {
        $grouped = ShieldPermissionUi::groupedResourceEntities();
        $resourceExtras = ShieldPermissionUi::resourceExtraPermissionOptions();
        $labels = ShieldPermissionUi::domainLabels();
        $sections = [];

        foreach ($labels as $domain => $label) {
            $entities = $grouped[$domain] ?? [];
            $extraOptions = $resourceExtras[$domain] ?? [];
            $menuSections = $domain === ShieldPermissionUi::DOMAIN_STORE ? self::storeMenuSections() : [];

            if ($entities === [] && $extraOptions === []) {
                continue;
            }

            $resourceSections = collect($entities)
                ->map(function (array $entity): Section {
                    $sectionLabel = ShieldPermissionUi::resourceSectionLabel(
                        (string) $entity['resourceFqcn'],
                        isset($entity['model']) ? (string) $entity['model'] : null,
                    );

                    return Section::make($sectionLabel)
                        ->compact()
                        ->collapsible()
                        ->schema([
                            static::getCheckBoxListComponentForResource($entity),
                        ])
                        ->columnSpan(static::shield()->getSectionColumnSpan());
                })
                ->values();

            if ($menuSections !== []) {
                $resourceSections->push(...$menuSections);
            } elseif ($extraOptions !== []) {
                $resourceSections->push(
                    Section::make(match ($domain) {
                        ShieldPermissionUi::DOMAIN_SAVINGS => 'Laporan simpanan',
                        ShieldPermissionUi::DOMAIN_FINANCE => 'Laporan keuangan',
                        ShieldPermissionUi::DOMAIN_COOPERATIVE => 'Input dinas (tab profil KDKMP)',
                        default => 'Permission tambahan',
                    })
                        ->description(match ($domain) {
                            ShieldPermissionUi::DOMAIN_SAVINGS => 'Halaman laporan simpanan anggota.',
                            ShieldPermissionUi::DOMAIN_FINANCE => 'Posisi keuangan, ekuitas, perhitungan hasil usaha, arus kas, buku besar, dan neraca saldo.',
                            ShieldPermissionUi::DOMAIN_COOPERATIVE => 'Dokumen, monitoring/monev, skor kinerja, dan unggah bukti tindak lanjut oleh koperasi. Bukan bagian dari izin Data Koperasi.',
                            default => null,
                        })
                        ->compact()
                        ->collapsible()
                        ->schema([
                            static::getCheckboxListFormComponent(
                                name: "resource_extra_{$domain}",
                                options: $extraOptions,
                            ),
                        ])
                        ->columnSpan(static::shield()->getSectionColumnSpan())
                );
            }

            $sections[] = Section::make($label)
                ->description(match ($domain) {
                    ShieldPermissionUi::DOMAIN_MEMBERSHIP => 'Anggota, pengunduran diri, OPD, dan akun pengelola.',
                    ShieldPermissionUi::DOMAIN_SAVINGS => 'Data simpanan dan laporan simpanan anggota.',
                    ShieldPermissionUi::DOMAIN_PROGRAM => 'Program tabungan, paket, mitra, dan transaksi program.',
                    ShieldPermissionUi::DOMAIN_LOANS => 'Pinjaman, jadwal, dan pembayaran.',
                    ShieldPermissionUi::DOMAIN_STORE => 'Produk, stok, POS, pesanan, toko, dan metode pembayaran.',
                    ShieldPermissionUi::DOMAIN_COURIER => 'Kurir/driver, edukasi, dompet, dan penarikan kurir.',
                    ShieldPermissionUi::DOMAIN_FINANCE => 'Jurnal, aset tetap, dan laporan keuangan.',
                    ShieldPermissionUi::DOMAIN_SHU => 'Periode, alokasi, dan distribusi Sisa Hasil Usaha.',
                    ShieldPermissionUi::DOMAIN_COOPERATIVE => 'Master koperasi, dokumen, periode laporan, akuntansi, dan log aktivitas.',
                    ShieldPermissionUi::DOMAIN_REGION => 'Provinsi hingga desa (portal dinas).',
                    ShieldPermissionUi::DOMAIN_PLATFORM => 'Peran Shield dan integrasi Simkopdes.',
                    default => null,
                })
                ->compact()
                ->collapsible()
                ->visible(fn (Get $get): bool => self::domainVisibleForAudience($domain, $get('audience')))
                ->schema([
                    Grid::make()
                        ->schema($resourceSections->all())
                        ->columns(static::shield()->getGridColumns()),
                ]);
        }

        return $sections;
    }

    /**
     * Menu toko yang memakai izin khusus, ditampilkan seperti kotak resource lain: satu menu satu kotak.
     *
     * @return list<Section>
     */
    private static function storeMenuSections(): array
    {
        $menus = [
            'resource_extra_store_operations' => ['Operasional Toko', ShieldPermissionUi::storeOperationPermissionOptions()],
            'resource_extra_'.ShieldPermissionUi::DOMAIN_STORE => ['Piutang Anggota', ShieldPermissionUi::memberCreditPermissionOptions()],
            'resource_extra_consignment' => ['Konsinyasi', ShieldPermissionUi::consignmentPermissionOptions()],
        ];
        $sections = [];

        foreach ($menus as $name => [$label, $options]) {
            if ($options === []) {
                continue;
            }

            $sections[] = Section::make($label)
                ->compact()
                ->collapsible()
                ->schema([
                    static::getCheckboxListFormComponent(
                        name: $name,
                        options: $options,
                        searchable: false,
                        columns: static::shield()->getResourceCheckboxListColumns(),
                        columnSpan: static::shield()->getResourceCheckboxListColumnSpan(),
                    ),
                ])
                ->columnSpan(static::shield()->getSectionColumnSpan());
        }

        return $sections;
    }

    /**
     * @param  array<string, array<string, string>>  $grouped
     * @return array<int, Component>
     */
    private static function pagePermissionSections(array $grouped): array
    {
        $sections = [];

        foreach (ShieldPermissionUi::pageSectionLabels() as $group => $label) {
            $options = $grouped[$group] ?? [];

            if ($options === []) {
                continue;
            }

            $sections[] = Section::make($label)
                ->description(match ($group) {
                    ShieldPermissionUi::PORTAL_COOPERATIVE => 'Halaman operasional panel admin & koperasi.',
                    ShieldPermissionUi::PORTAL_DINAS => 'Halaman portal dinas (KDKMP & umum).',
                    ShieldPermissionUi::PORTAL_PIMPINAN => 'Halaman portal pimpinan.',
                    ShieldPermissionUi::PORTAL_OPS => 'Halaman portal operasional platform.',
                    ShieldPermissionUi::PORTAL_SHARED => 'Profil dan halaman bersama.',
                    default => null,
                })
                ->compact()
                ->collapsible()
                ->visible(fn (Get $get): bool => ShieldPermissionUi::isPageGroupVisibleForAudience(
                    $group,
                    self::resolveAudienceValue($get('audience')),
                ))
                ->schema([
                    static::getCheckboxListFormComponent(
                        name: "pages_{$group}",
                        options: $options,
                    ),
                ]);
        }

        return $sections;
    }

    /**
     * @param  array<string, array<string, string>>  $grouped
     * @return array<int, Component>
     */
    private static function portalPermissionSections(string $prefix, array $grouped): array
    {
        $labels = ShieldPermissionUi::portalLabels();
        $sections = [];

        foreach ($labels as $portal => $label) {
            $options = $grouped[$portal] ?? [];

            if ($options === []) {
                continue;
            }

            $sections[] = Section::make($label)
                ->description(match ($portal) {
                    ShieldPermissionUi::PORTAL_COOPERATIVE => 'Halaman/widget panel admin & koperasi.',
                    ShieldPermissionUi::PORTAL_DINAS => 'Halaman/widget portal dinas (KDKMP & umum).',
                    ShieldPermissionUi::PORTAL_PIMPINAN => 'Halaman portal pimpinan.',
                    ShieldPermissionUi::PORTAL_OPS => 'Halaman portal operasional platform.',
                    ShieldPermissionUi::PORTAL_SHARED => 'Profil dan halaman bersama.',
                    default => null,
                })
                ->compact()
                ->collapsible()
                ->visible(fn (Get $get): bool => self::portalVisibleForAudience($portal, $get('audience')))
                ->schema([
                    static::getCheckboxListFormComponent(
                        name: "{$prefix}_{$portal}",
                        options: $options,
                    ),
                ]);
        }

        return $sections;
    }

    private static function portalVisibleForAudience(string $portal, mixed $audience): bool
    {
        $resolved = self::resolveAudienceValue($audience);

        return in_array($portal, ShieldPermissionUi::portalsForAudience($resolved), true);
    }

    private static function domainVisibleForAudience(string $domain, mixed $audience): bool
    {
        $resolved = self::resolveAudienceValue($audience);

        return in_array($domain, ShieldPermissionUi::domainsForAudience($resolved), true);
    }

    private static function resolveAudienceValue(mixed $audience): ?RoleAudience
    {
        if ($audience instanceof RoleAudience) {
            return $audience;
        }

        return filled($audience) ? RoleAudience::tryFrom((string) $audience) : null;
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->label(__('filament-shield::filament-shield.column.name'))
                    ->formatStateUsing(fn (string $state): string => Str::headline($state))
                    ->searchable(),
                TextColumn::make('audience')
                    ->label('Audiens')
                    ->badge()
                    ->formatStateUsing(fn (?RoleAudience $state): string => $state?->label() ?? '-')
                    ->color(fn (?RoleAudience $state): string => match ($state) {
                        RoleAudience::Cooperative => 'success',
                        RoleAudience::Platform => 'info',
                        RoleAudience::Ops => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('cooperatives_count')
                    ->label('Cakupan koperasi')
                    ->counts('cooperatives')
                    ->formatStateUsing(function (mixed $state, Role $record): string {
                        if ($record->audience !== RoleAudience::Cooperative) {
                            return '—';
                        }

                        return ((int) $state) === 0
                            ? 'Semua koperasi'
                            : "{$state} koperasi";
                    }),
                TextColumn::make('permissions_count')
                    ->badge()
                    ->label(__('filament-shield::filament-shield.column.permissions'))
                    ->counts('permissions')
                    ->color('primary'),
                TextColumn::make('updated_at')
                    ->label(__('filament-shield::filament-shield.column.updated_at'))
                    ->dateTime(),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'view' => ViewRole::route('/{record}'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('cooperatives');
    }

    private static function audienceAllowsVisibility(mixed $audience): bool
    {
        if ($audience instanceof RoleAudience) {
            return $audience->allowsCooperativeVisibility();
        }

        if (! filled($audience)) {
            return true;
        }

        return RoleAudience::tryFrom((string) $audience)?->allowsCooperativeVisibility() ?? false;
    }
}
