<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\Province;
use App\Models\Regency;
use App\Models\District;
use App\Models\Village;
use App\Models\Cooperative;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    Step::make('Pilih Koperasi')
                        ->description('Filter wilayah hingga koperasi')
                        ->schema([
                            Select::make('province_id')
                                ->label('Provinsi')
                                ->options(Province::query()->orderBy('name')->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->live()
                                ->dehydrated(false)
                                ->afterStateUpdated(function ($state, callable $set) {
                                    $set('regency_id', null);
                                    $set('district_id', null);
                                    $set('village_id', null);
                                    $set('cooperative_id', null);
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
                                ->disabled(fn($get) => blank($get('province_id')))
                                ->afterStateUpdated(function ($state, callable $set) {
                                    $set('district_id', null);
                                    $set('village_id', null);
                                    $set('cooperative_id', null);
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
                                ->disabled(fn($get) => blank($get('regency_id')))
                                ->afterStateUpdated(function ($state, callable $set) {
                                    $set('village_id', null);
                                    $set('cooperative_id', null);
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
                                ->dehydrated(false)
                                ->disabled(fn($get) => blank($get('district_id')))
                                ->afterStateUpdated(function ($state, callable $set) {
                                    $set('cooperative_id', null);
                                }),
                            Select::make('cooperative_id')
                                ->label('Koperasi')
                                ->options(function ($get) {
                                    $villageId = $get('village_id');
                                    if (! $villageId) {
                                        return [];
                                    }
                                    return Cooperative::query()
                                        ->where('village_id', $villageId)
                                        ->orderBy('name')
                                        ->pluck('name', 'id');
                                })
                                ->searchable()
                                ->required()
                                ->live()
                                ->disabled(fn($get) => blank($get('village_id')))
                                ->afterStateUpdated(function ($state, callable $set) {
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
                                ->unique()
                                ->placeholder('Contoh: john.doe@example.com')
                                ->maxLength(255)
                                ->readonly(fn($context) => $context === 'edit')
                                ->required(),
                            TextInput::make('password')
                                ->label('Kata Sandi')
                                ->password()
                                ->revealable()
                                ->maxLength(255)
                                ->confirmed()
                                ->hiddenOn('view')
                                ->autocomplete('new-password')
                                ->required(fn($context) => $context === 'create')
                                ->dehydrated(fn($state) => filled($state))
                                ->helperText(fn($context) => $context === 'edit' ? 'Kosongkan jika tidak ingin mengubah password' : null),
                            TextInput::make('password_confirmation')
                                ->label('Konfirmasi Kata Sandi')
                                ->password()
                                ->revealable()
                                ->maxLength(255)
                                ->required(fn($get) => filled($get('password')))
                                ->hiddenOn('view')
                                ->dehydrated(false),

                            // Using Select Component
                            Select::make('roles')
                                ->relationship('roles', 'name')
                                ->afterStateHydrated(function (Select $component, ?Model $record) {
                                    // Set team context when loading form
                                    if ($record && $record->cooperative_id) {
                                        setPermissionsTeamId($record->cooperative_id);

                                        // Reload roles with correct team context
                                        $roleIds = $record->roles()->pluck('roles.id')->toArray();
                                        $component->state($roleIds);
                                    }
                                })
                                ->saveRelationshipsUsing(function (Model $record, $state) {
                                    // Use record's cooperative_id as team_id
                                    $teamId = $record->cooperative_id;

                                    // Fallback to current tenant if not set
                                    if (!$teamId) {
                                        $teamId = getPermissionsTeamId();
                                    }

                                    // Final fallback
                                    if (!$teamId) {
                                        $tenantSlug = request()->route('tenant');
                                        if ($tenantSlug) {
                                            $cooperative = Cooperative::where('slug', $tenantSlug)->first();
                                            $teamId = $cooperative ? $cooperative->id : 0;
                                        } else {
                                            $teamId = 0;
                                        }
                                    }

                                    // Set team context before sync
                                    setPermissionsTeamId($teamId);

                                    // Detach all existing roles first to prevent duplicate entry
                                    $record->roles()->detach();

                                    // Then sync with new team_id
                                    if (!empty($state)) {
                                        $record->roles()->syncWithPivotValues($state, [
                                            config('permission.column_names.team_foreign_key') => $teamId
                                        ]);
                                    }
                                })
                                ->multiple()
                                ->preload()
                                ->searchable(),
                        ]),
                ])
            ])->columns(1);
    }
}
