<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use App\Models\Village;
use App\Support\PermissionTeam;
use App\Support\UserDirectory;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    Step::make('Asal Akun')
                        ->description('Jenis pengguna dan koperasi, jika diperlukan')
                        ->visible(fn (): bool => UserDirectory::showsOriginStep())
                        ->schema([
                            Select::make('affiliation')
                                ->label('Jenis akun')
                                ->options(collect(Affiliation::cases())->mapWithKeys(
                                    fn (Affiliation $affiliation): array => [$affiliation->value => $affiliation->label()]
                                ))
                                ->default(fn (): string => UserDirectory::defaultAffiliation()->value)
                                ->required()
                                ->live()
                                ->visible(fn (): bool => self::actorCanChangeAffiliation())
                                ->helperText('Hanya ops yang boleh membuat akun dinas, pimpinan, atau ops.'),
                            Select::make('province_id')
                                ->label('Provinsi')
                                ->options(Province::query()->orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->live()
                                ->dehydrated(false)
                                ->visible(fn (Get $get): bool => self::needsCooperative($get))
                                ->afterStateUpdated(function (mixed $state, callable $set): void {
                                    $set('regency_id', null);
                                    $set('district_id', null);
                                    $set('village_id', null);
                                    $set('cooperative_id', null);
                                }),
                            Select::make('regency_id')
                                ->label('Kabupaten/Kota')
                                ->options(function (Get $get) {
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
                                ->visible(fn (Get $get): bool => self::needsCooperative($get))
                                ->disabled(fn (Get $get): bool => blank($get('province_id')))
                                ->afterStateUpdated(function (mixed $state, callable $set): void {
                                    $set('district_id', null);
                                    $set('village_id', null);
                                    $set('cooperative_id', null);
                                }),
                            Select::make('district_id')
                                ->label('Kecamatan')
                                ->options(function (Get $get) {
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
                                ->visible(fn (Get $get): bool => self::needsCooperative($get))
                                ->disabled(fn (Get $get): bool => blank($get('regency_id')))
                                ->afterStateUpdated(function (mixed $state, callable $set): void {
                                    $set('village_id', null);
                                    $set('cooperative_id', null);
                                }),
                            Select::make('village_id')
                                ->label('Desa/Kelurahan')
                                ->options(function (Get $get) {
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
                                ->dehydrated(false)
                                ->visible(fn (Get $get): bool => self::needsCooperative($get))
                                ->disabled(fn (Get $get): bool => blank($get('district_id')))
                                ->afterStateUpdated(function (mixed $state, callable $set): void {
                                    $set('cooperative_id', null);
                                }),
                            Select::make('cooperative_id')
                                ->label('Koperasi')
                                ->options(function (Get $get) {
                                    $villageId = $get('village_id');
                                    if (! $villageId) {
                                        return [];
                                    }

                                    return Cooperative::query()
                                        ->where('village_id', $villageId)
                                        ->when(
                                            UserDirectory::cooperativeTypeForPanel(),
                                            fn (Builder $query, CooperativeType $type): Builder => $query->where('type', $type),
                                        )
                                        ->orderBy('name')
                                        ->pluck('name', 'id');
                                })
                                ->searchable()
                                ->required(fn (Get $get): bool => self::needsCooperative($get))
                                ->visible(fn (Get $get): bool => self::needsCooperative($get))
                                ->live()
                                ->disabled(fn (Get $get): bool => blank($get('village_id')))
                                ->afterStateUpdated(function (mixed $state, callable $set): void {
                                    if ($state) {
                                        $cooperative = Cooperative::with('village.district.regency.province')->find($state);
                                        if ($cooperative && $cooperative->village) {
                                            $set('province_id', $cooperative->village->district->regency->province_id);
                                            $set('regency_id', $cooperative->village->district->regency_id);
                                            $set('district_id', $cooperative->village->district_id);
                                            $set('village_id', $cooperative->village_id);
                                        }
                                    }
                                }),
                        ]),
                    Step::make('Data Akun')
                        ->description('Informasi pengguna untuk login')
                        ->schema([
                            TextInput::make('name')
                                ->label('Nama Lengkap')
                                ->placeholder('Contoh: John Doe')
                                ->maxLength(255)
                                ->required(),
                            TextInput::make('email')
                                ->label('Email')
                                ->email()
                                ->rule(fn ($record) => Rule::unique('users', 'email')
                                    ->whereNull('deleted_at')
                                    ->ignore($record?->id))
                                ->placeholder('Contoh: john.doe@example.com')
                                ->maxLength(255)
                                ->readonly(fn ($context) => $context === 'edit')
                                ->required(fn ($context) => $context === 'create'),
                            TextInput::make('password')
                                ->label('Kata Sandi')
                                ->password()
                                ->revealable()
                                ->maxLength(255)
                                ->confirmed()
                                ->hiddenOn('view')
                                ->autocomplete('new-password')
                                ->required(fn ($context) => $context === 'create')
                                ->dehydrated(fn ($state) => filled($state))
                                ->helperText(fn ($context) => $context === 'edit' ? 'Kosongkan jika tidak ingin mengubah password' : null),
                            TextInput::make('password_confirmation')
                                ->label('Konfirmasi Kata Sandi')
                                ->password()
                                ->revealable()
                                ->maxLength(255)
                                ->required(fn (Get $get): bool => filled($get('password')))
                                ->hiddenOn('view')
                                ->dehydrated(false),
                            Select::make('roles')
                                ->relationship(
                                    'assignedRoles',
                                    'name',
                                    function (Builder $query, Get $get): Builder {
                                        $actor = Auth::user();

                                        if (! $actor instanceof User) {
                                            return $query->whereRaw('1 = 0');
                                        }

                                        return UserDirectory::constrainRoles(
                                            $query,
                                            $actor,
                                            self::formAffiliation($get, $actor),
                                            self::formCooperativeId($get, $actor),
                                        );
                                    },
                                )
                                ->saveRelationshipsUsing(function (Model $record, mixed $state, Get $get): void {
                                    if (! $record instanceof User) {
                                        return;
                                    }

                                    $actor = Auth::user();
                                    $roleIds = is_array($state) ? $state : [];

                                    if ($actor instanceof User) {
                                        $roleIds = UserDirectory::syncableRoleIds(
                                            $actor,
                                            $roleIds,
                                            self::formAffiliation($get, $actor),
                                            self::formCooperativeId($get, $actor),
                                        );
                                    } else {
                                        $roleIds = [];
                                    }

                                    PermissionTeam::syncUserRoles($record, $roleIds);
                                })
                                ->multiple()
                                ->preload()
                                ->searchable()
                                ->helperText(fn (): string => self::actorCanChangeAffiliation()
                                    ? 'Pilihan role menyesuaikan jenis akun. Role khusus koperasi hanya tampil untuk koperasi terkait.'
                                    : 'Hanya role pengelola koperasi yang tersedia di portal ini.'),
                        ]),
                ]),
            ])->columns(1);
    }

    private static function formAffiliation(Get $get, User $actor): Affiliation
    {
        if (! UserDirectory::showsOriginStep() || ! self::actorCanChangeAffiliation()) {
            return Affiliation::Cooperative;
        }

        $raw = $get('affiliation');

        if ($raw instanceof Affiliation) {
            return $raw;
        }

        if (filled($raw)) {
            return Affiliation::from((string) $raw);
        }

        return $actor->affiliation ?? UserDirectory::defaultAffiliation();
    }

    private static function formCooperativeId(Get $get, User $actor): ?int
    {
        if (UserDirectory::showsOriginStep() && filled($get('cooperative_id'))) {
            return (int) $get('cooperative_id');
        }

        return UserDirectory::tenantCooperativeId($actor);
    }

    private static function actorCanChangeAffiliation(): bool
    {
        $actor = Auth::user();

        return $actor instanceof User && UserDirectory::canChangeAffiliation($actor);
    }

    private static function needsCooperative(Get $get): bool
    {
        if (! UserDirectory::showsOriginStep()) {
            return false;
        }

        if (! self::actorCanChangeAffiliation()) {
            return true;
        }

        $affiliation = $get('affiliation');

        if ($affiliation instanceof Affiliation) {
            return $affiliation === Affiliation::Cooperative;
        }

        return (string) $affiliation === Affiliation::Cooperative->value;
    }
}
