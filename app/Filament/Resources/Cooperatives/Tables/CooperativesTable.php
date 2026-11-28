<?php

namespace App\Filament\Resources\Cooperatives\Tables;

use App\Enums\ConditionClassification;
use App\Enums\CooperativeType;
use App\Enums\MonitoringStatus;
use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Pimpinan\ConditionClassificationService;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Services\Pimpinan\SystemUsageService;
use App\Support\MediaUrl;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class CooperativesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query) {
                /** @var User|null $user */
                $user = Auth::user();

                if (! $user) {
                    return;
                }

                // Superadmin (cooperative_id = null) atau user dengan role super_admin bisa melihat semua koperasi
                $isSuperAdmin = (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                    || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'));

                // Admin koperasi hanya bisa melihat koperasinya sendiri
                if (! $isSuperAdmin && $user->cooperative_id) {
                    $query->where('id', $user->cooperative_id);
                }
            })
            ->modifyQueryUsing(fn (Builder $query): Builder => app(SystemUsageService::class)->scopeQuery($query))
            ->defaultSort(fn (Builder $query): Builder => $query->orderedByRegion())
            ->columns([
                ImageColumn::make('logo')
                    ->label('Logo')
                    ->getStateUsing(fn ($record) => MediaUrl::fromKey($record->logo))
                    ->imageHeight(40)
                    ->defaultImageUrl(fn ($record) => match ($record->type ?? null) {
                        CooperativeType::Umum => url('/assets/logos/avatar-koperasi.png'),
                        default => url('/assets/logos/avatar-kdkmp.png'),
                    }),
                TextColumn::make('name')
                    ->label('Nama Koperasi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('village.district.name')
                    ->label('Kecamatan')
                    ->searchable()
                    ->sortable()
                    ->placeholder('Tidak dipetakan'),
                TextColumn::make('village.name')
                    ->label('Desa/Kelurahan')
                    ->searchable()
                    ->sortable()
                    ->placeholder('Tidak dipetakan'),
                TextColumn::make('members_count')
                    ->label('Anggota')
                    ->counts('members')
                    ->numeric()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('pengurus_count')
                    ->label('Pengurus')
                    ->counts('pengurus')
                    ->numeric()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('pengawas_count')
                    ->label('Pengawas')
                    ->counts('pengawas')
                    ->numeric()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('system_usage')
                    ->label('Pemakaian Sistem')
                    ->badge()
                    ->state(fn (Cooperative $record) => app(SystemUsageService::class)->levelFromRecord($record))
                    ->formatStateUsing(fn ($state) => $state->label())
                    ->color(fn ($state) => $state->color()),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('simkopdes_partnership_verified_at')
                    ->label('Partnership')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => $state ? 'Terverifikasi' : 'Belum')
                    ->color(fn ($state): string => $state ? 'success' : 'gray')
                    ->sortable()
                    ->toggleable()
                    ->placeholder('Belum terverifikasi')
                    ->visible(fn (): bool => (bool) config('simkopdes.enabled')),
                TextColumn::make('legal_number')
                    ->label('Nomor Badan Hukum')
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('phone')
                    ->label('Nomor Telepon')
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('email')
                    ->label('Email Koperasi')
                    ->searchable()
                    ->placeholder('Belum diisi'),
                TextColumn::make('established_date')
                    ->label('Tanggal Berdiri')
                    ->date('d M Y')
                    ->sortable()
                    ->placeholder('Belum diisi'),
                SelectColumn::make('status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                        'suspended' => 'Ditangguhkan',
                    ])
                    ->selectablePlaceholder(false)
                    ->disabled(fn (): bool => ! (Auth::user()?->can('Update:Cooperative') ?? false)),
                TextColumn::make('created_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                        'suspended' => 'Ditangguhkan',
                        'not_active' => 'Tidak Aktif (selain aktif)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        if ($value === 'not_active') {
                            return $query->where('status', '!=', 'active');
                        }

                        return $query->where('status', $value);
                    }),
                SelectFilter::make('district_id')
                    ->label('Kecamatan')
                    ->options(fn (): array => app(KdkmpOverviewService::class)
                        ->perDistrict()
                        ->pluck('district', 'district_id')
                        ->all())
                    ->searchable()
                    ->query(function (Builder $query, array $data): Builder {
                        $districtId = $data['value'] ?? null;

                        if (blank($districtId)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'village',
                            fn (Builder $villageQuery): Builder => $villageQuery->where('district_id', $districtId),
                        );
                    }),
                SelectFilter::make('system_usage')
                    ->label('Pemakaian Sistem')
                    ->options(collect(SystemUsageLevel::cases())->mapWithKeys(
                        fn (SystemUsageLevel $level): array => [$level->value => $level->label()],
                    )->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        $level = SystemUsageLevel::tryFrom((string) $value);

                        if ($level === null) {
                            return $query;
                        }

                        return app(SystemUsageService::class)->constrainToLevel($query, $level);
                    }),
                Filter::make('monitoring')
                    ->label('Monitoring periode')
                    ->schema([
                        Select::make('reporting_period_id')
                            ->label('Periode')
                            ->options(fn (): array => ReportingPeriod::optionsForSelect())
                            ->searchable()
                            ->native(false),
                        Select::make('status')
                            ->label('Status monitoring')
                            ->options([
                                'sudah' => 'Sudah dimonitor',
                                'belum' => 'Belum dimonitor',
                            ])
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $periodId = $data['reporting_period_id'] ?? null;
                        $status = $data['status'] ?? null;

                        if (blank($periodId) || blank($status)) {
                            return $query;
                        }

                        $periodId = (int) $periodId;

                        if ($status === 'sudah') {
                            return $query->whereHas(
                                'monitorings',
                                fn (Builder $monitoringQuery): Builder => $monitoringQuery
                                    ->where('reporting_period_id', $periodId)
                                    ->where('status', MonitoringStatus::Sudah->value),
                            );
                        }

                        return $query->whereDoesntHave(
                            'monitorings',
                            fn (Builder $monitoringQuery): Builder => $monitoringQuery
                                ->where('reporting_period_id', $periodId)
                                ->where('status', MonitoringStatus::Sudah->value),
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        $periodId = $data['reporting_period_id'] ?? null;
                        $status = $data['status'] ?? null;

                        if (blank($periodId) || blank($status)) {
                            return [];
                        }

                        $period = ReportingPeriod::query()->find((int) $periodId);
                        $statusLabel = $status === 'sudah' ? 'Sudah dimonitor' : 'Belum dimonitor';

                        return [
                            $statusLabel.($period ? ' — '.$period->label() : ''),
                        ];
                    }),
                Filter::make('condition')
                    ->label('Kondisi 4 warna')
                    ->schema([
                        Select::make('level')
                            ->label('Klasifikasi')
                            ->options(ConditionClassification::options())
                            ->native(false),
                        Select::make('reporting_period_id')
                            ->label('Periode (opsional)')
                            ->placeholder('Penilaian terbaru')
                            ->options(fn (): array => ReportingPeriod::optionsForSelect())
                            ->searchable()
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $level = $data['level'] ?? null;

                        if (blank($level)) {
                            return $query;
                        }

                        $classification = ConditionClassification::tryFrom((string) $level);

                        if ($classification === null) {
                            return $query;
                        }

                        $periodId = $data['reporting_period_id'] ?? null;
                        $period = filled($periodId)
                            ? ReportingPeriod::query()->find((int) $periodId)
                            : null;

                        return app(ConditionClassificationService::class)
                            ->constrainToClassification($query, $classification, $period);
                    })
                    ->indicateUsing(function (array $data): array {
                        $level = $data['level'] ?? null;

                        if (blank($level)) {
                            return [];
                        }

                        $classification = ConditionClassification::tryFrom((string) $level);
                        $periodId = $data['reporting_period_id'] ?? null;
                        $period = filled($periodId)
                            ? ReportingPeriod::query()->find((int) $periodId)
                            : null;

                        $label = $classification?->label() ?? (string) $level;

                        return [
                            'Kondisi: '.$label.($period ? ' — '.$period->label() : ''),
                        ];
                    }),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
