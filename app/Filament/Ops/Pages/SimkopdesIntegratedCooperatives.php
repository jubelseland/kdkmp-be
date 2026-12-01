<?php

namespace App\Filament\Ops\Pages;

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\MediaUrl;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class SimkopdesIntegratedCooperatives extends Page implements HasActions, HasTable
{
    use InteractsWithActions;
    use InteractsWithTable;

    protected string $view = 'filament.ops.pages.simkopdes-integrated-cooperatives';

    protected static ?string $title = 'Koperasi Terintegrasi';

    protected static ?string $navigationLabel = 'Koperasi Terintegrasi';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = 'Integrasi SIMKOPDES';

    protected static ?int $navigationSort = 0;

    protected static ?string $slug = 'simkopdes-integrated-cooperatives';

    public static function canAccess(): bool
    {
        if (! (bool) config('simkopdes.enabled')) {
            return false;
        }

        $user = Auth::user();

        return $user instanceof User && $user->isSuperAdmin();
    }

    public function getHeading(): string
    {
        return 'Koperasi Terintegrasi SIMKOPDES';
    }

    public function getSubheading(): ?string
    {
        return 'Daftar koperasi yang sudah terverifikasi partnership dengan SIMKOPDES.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->getIntegratedCooperativesQuery())
            ->columns([
                ImageColumn::make('logo')
                    ->label('Logo')
                    ->getStateUsing(fn (Cooperative $record): ?string => MediaUrl::fromKey($record->logo))
                    ->imageHeight(40)
                    ->defaultImageUrl(url('/assets/logos/avatar-kdkmp.png')),
                TextColumn::make('name')
                    ->label('Nama Koperasi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->searchable()
                    ->placeholder('Belum diisi')
                    ->copyable(),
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
                TextColumn::make('simkopdes_partnership_verified_at')
                    ->label('Terverifikasi')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->badge()
                    ->color('success'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                        'suspended' => 'Ditangguhkan',
                        default => ucfirst((string) $state),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'gray',
                        'suspended' => 'warning',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('district')
                    ->label('Kecamatan')
                    ->relationship('village.district', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                        'suspended' => 'Ditangguhkan',
                    ]),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    // Data Koperasi tetap di panel Dinas; Ops juga bisa membukanya di sana.
                    ->url(fn (Cooperative $record): string => CooperativeResource::getUrl('view', [
                        'record' => $record,
                    ], panel: 'superadmin')),
            ])
            ->defaultSort('simkopdes_partnership_verified_at', 'desc')
            ->paginated([10, 25, 50, 100])
            ->emptyStateHeading('Belum ada koperasi terintegrasi')
            ->emptyStateDescription('Koperasi akan muncul di sini setelah partnership SIMKOPDES terverifikasi.');
    }

    protected function getIntegratedCooperativesQuery(): Builder
    {
        return Cooperative::query()
            ->where('type', CooperativeType::KDKMP->value)
            ->whereNotNull('simkopdes_partnership_verified_at')
            ->with(['village.district']);
    }
}
