<?php

namespace App\Filament\Superadmin\Widgets;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use Cheesegrits\FilamentGoogleMaps\Actions\GoToAction;
use Cheesegrits\FilamentGoogleMaps\Filters\MapIsFilter;
use Cheesegrits\FilamentGoogleMaps\Widgets\MapTableWidget;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

class LocationsMapWidget extends MapTableWidget
{
    protected string $view = 'filament.widgets.locations-map-table-widget';

    /** View kustom tidak memakai wire:poll; tetap null agar tidak ikut default 5 detik bila view berubah. */
    protected ?string $pollingInterval = null;

    protected static ?string $heading = 'Peta & Daftar Lokasi Koperasi';

    protected static ?bool $clustering = true;

    protected static ?int $sort = 10;

    /** Jangan auto-zoom ke semua pin — gunakan pusat & zoom awal Kab. Tangerang. */
    protected static ?bool $fitToBounds = false;

    /** Zoom awal setara wilayah kabupaten (±10–11), bukan level jalan. */
    protected static ?int $zoom = 10;

    /** Di-override di sub-kelas untuk memfilter tipe koperasi. */
    protected ?CooperativeType $cooperativeType = CooperativeType::KDKMP;

    /**
     * Pusat peta: Kabupaten Tangerang (sekitar Tigaraksa).
     * Zoom awal diatur lewat static::$zoom agar konsisten dengan getConfig().
     */
    protected array $mapConfig = [
        'draggable' => false,
        'center' => [
            'lat' => -6.2028,
            'lng' => 106.6381,
        ],
        'zoom' => 10,
        'fit' => false,
        'gmaps' => '',
        'clustering' => true,
        'mapConfig' => [],
    ];

    // -------------------------------------------------------------------------
    // Peta — pin lokasi koperasi
    // -------------------------------------------------------------------------

    protected function getData(): array
    {
        $data = [];

        foreach ($this->cooperativeQuery()->get() as $cooperative) {
            $lat = (float) $cooperative->latitude;
            $lng = (float) $cooperative->longitude;

            $data[] = [
                'location' => [
                    'lat' => $lat,
                    'lng' => $lng,
                ],
                'label' => $cooperative->name,
                'popup' => view('filament.widgets.map-popup', [
                    'title' => $cooperative->name,
                    'subtitle' => $cooperative->village?->district?->name
                        ? 'Kec. '.$cooperative->village->district->name
                        : null,
                    'address' => $cooperative->address,
                    'phone' => $cooperative->phone,
                    'email' => $cooperative->email,
                    'lat' => $lat,
                    'lng' => $lng,
                ])->render(),
                'icon' => [
                    'url' => 'https://maps.google.com/mapfiles/ms/icons/red-dot.png',
                    'type' => 'png',
                    'scale' => [32, 32],
                ],
                'id' => $cooperative->id,
            ];
        }

        return $data;
    }

    // -------------------------------------------------------------------------
    // Tabel — daftar koperasi dengan pencarian & filter
    // -------------------------------------------------------------------------

    protected function getTableQuery(): Builder
    {
        return $this->cooperativeQuery();
    }

    protected function getTableColumns(): array
    {
        return [
            TextColumn::make('name')
                ->label('Nama Koperasi')
                ->searchable()
                ->sortable()
                ->weight('bold'),

            TextColumn::make('village.district.name')
                ->label('Kecamatan')
                ->searchable()
                ->sortable()
                ->placeholder('—'),

            TextColumn::make('village.district.regency.name')
                ->label('Kab/Kota')
                ->searchable()
                ->toggleable(isToggledHiddenByDefault: true),

            TextColumn::make('address')
                ->label('Alamat')
                ->limit(40)
                ->tooltip(fn (Cooperative $record) => $record->address)
                ->toggleable(isToggledHiddenByDefault: true),

            TextColumn::make('phone')
                ->label('Telepon')
                ->searchable()
                ->placeholder('—'),

            TextColumn::make('status')
                ->label('Status')
                ->badge()
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'active' => 'Aktif',
                    'inactive' => 'Nonaktif',
                    'suspended' => 'Ditangguhkan',
                    default => $state,
                })
                ->color(fn (string $state): string => match ($state) {
                    'active' => 'success',
                    'inactive' => 'gray',
                    'suspended' => 'danger',
                    default => 'gray',
                }),

            TextColumn::make('latitude')
                ->label('Koordinat')
                ->state(
                    fn (Cooperative $record): string => $record->latitude
                        ? round((float) $record->latitude, 6).', '.round((float) $record->longitude, 6)
                        : '—'
                )
                ->toggleable(isToggledHiddenByDefault: true),
        ];
    }

    protected function getTableFilters(): array
    {
        return [
            SelectFilter::make('status')
                ->label('Status')
                ->options([
                    'active' => 'Aktif',
                    'inactive' => 'Nonaktif',
                    'suspended' => 'Ditangguhkan',
                ]),

            SelectFilter::make('district')
                ->label('Kecamatan')
                ->relationship('village.district', 'name')
                ->searchable()
                ->preload(),

            MapIsFilter::make('map'),
        ];
    }

    protected function getTableActions(): array
    {
        return [
            GoToAction::make()
                ->label('Ke lokasi peta')
                ->zoom(13)
                ->visible(fn (Cooperative $record): bool => filled($record->latitude) && filled($record->longitude)),
        ];
    }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    protected function cooperativeQuery(): Builder
    {
        return Cooperative::query()
            ->with(['village.district.regency'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('latitude', '!=', '')
            ->where('longitude', '!=', '')
            ->when($this->cooperativeType, fn (Builder $q) => $q->where('type', $this->cooperativeType->value));
    }
}
