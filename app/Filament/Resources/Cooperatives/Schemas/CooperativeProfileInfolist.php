<?php

namespace App\Filament\Resources\Cooperatives\Schemas;

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\Concerns\NormalizesCooperativeCoordinatesForSave;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Profil koperasi di panel pengelola: kartu bento (Identitas, Kontak, Lokasi),
 * masing-masing diubah lewat panel samping yang hanya berisi kolom kartu itu. Berkas koperasi,
 * termasuk AD dan ART, dikelola di tab Dokumen.
 */
class CooperativeProfileInfolist
{
    use NormalizesCooperativeCoordinatesForSave;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                self::identityCard()->columnSpan(['default' => 1, 'lg' => 2]),
                self::contactCard(),
                self::locationCard()->columnSpanFull(),
            ]);
    }

    private static function identityCard(): Section
    {
        return Section::make('Identitas Koperasi')
            ->key('identity')
            ->icon(Heroicon::OutlinedBuildingOffice2)
            ->headerActions([
                self::editAction('editIdentity', 'Ubah identitas koperasi', fn (): array => [
                    ...CooperativeForm::logoFields(),
                    ...CooperativeForm::registrationFields(),
                    ...CooperativeForm::establishedDateFields(),
                ], ['logo', 'nik', 'legal_number', 'name', 'established_date']),
            ])
            ->schema([
                ImageEntry::make('logo_url')
                    ->hiddenLabel()
                    ->imageHeight('5rem')
                    ->defaultImageUrl(fn (Cooperative $record): string => $record->type === CooperativeType::Umum
                        ? url('/assets/logos/logo-koperasi.png')
                        : url('/assets/logos/logo-kdkmp.png'))
                    ->columnSpanFull(),
                TextEntry::make('name')
                    ->hiddenLabel()
                    ->size(TextSize::Large)
                    ->weight('bold')
                    ->columnSpanFull(),
                TextEntry::make('nik')
                    ->label('Nomor Induk Koperasi')
                    ->copyable()
                    ->copyMessage('NIK disalin!')
                    ->placeholder('Belum diisi'),
                TextEntry::make('legal_number')
                    ->label('Nomor Badan Hukum')
                    ->copyable()
                    ->copyMessage('Nomor badan hukum disalin!')
                    ->placeholder('Belum diisi'),
                TextEntry::make('established_date')
                    ->label('Tanggal Berdiri')
                    ->date('d F Y')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->placeholder('Belum diisi'),
                TextEntry::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Aktif',
                        'suspended' => 'Ditangguhkan',
                        default => 'Tidak Aktif',
                    }),
                TextEntry::make('simkopdes_partnership_verified_at')
                    ->label('Partnership SIMKOPDES')
                    ->badge()
                    ->state(fn (Cooperative $record): string => $record->simkopdes_partnership_verified_at
                        ? 'Terverifikasi — '.self::formatDateTime($record->simkopdes_partnership_verified_at)
                        : 'Belum terverifikasi')
                    ->color(fn (Cooperative $record): string => $record->simkopdes_partnership_verified_at ? 'success' : 'gray')
                    ->visible(fn (): bool => (bool) config('simkopdes.enabled'))
                    ->columnSpanFull(),
            ])
            ->columns(['default' => 1, 'sm' => 2]);
    }

    private static function contactCard(): Section
    {
        return Section::make('Kontak')
            ->key('contact')
            ->icon(Heroicon::OutlinedPhone)
            ->headerActions([
                self::editAction('editContact', 'Ubah kontak', fn (): array => CooperativeForm::contactFields(), ['phone', 'email']),
            ])
            ->schema([
                TextEntry::make('phone')
                    ->label('Nomor Telepon')
                    ->icon(Heroicon::OutlinedPhone)
                    ->copyable()
                    ->copyMessage('Nomor telepon disalin!')
                    ->placeholder('Belum diisi'),
                TextEntry::make('email')
                    ->label('Email')
                    ->icon(Heroicon::OutlinedEnvelope)
                    ->copyable()
                    ->copyMessage('Email disalin!')
                    ->placeholder('Belum diisi'),
            ]);
    }

    private static function locationCard(): Section
    {
        return Section::make('Lokasi')
            ->key('location')
            ->icon(Heroicon::OutlinedMapPin)
            ->headerActions([
                self::editAction('editLocation', 'Ubah lokasi', fn (): array => [
                    ...CooperativeForm::regionFields(),
                    ...CooperativeForm::addressFields(),
                    ...CooperativeForm::mapFields(),
                ], ['village_id', 'address', 'rt', 'rw', 'postal_code', 'latitude', 'longitude'])
                    ->modalWidth(Width::ThreeExtraLarge),
            ])
            ->schema([
                TextEntry::make('address')
                    ->label('Alamat Lengkap')
                    ->placeholder('Belum diisi')
                    ->columnSpanFull(),
                TextEntry::make('village.district.regency.province.name')
                    ->label('Provinsi')
                    ->placeholder('Tidak dipetakan'),
                TextEntry::make('village.district.regency.name')
                    ->label('Kabupaten/Kota')
                    ->placeholder('Tidak dipetakan'),
                TextEntry::make('village.district.name')
                    ->label('Kecamatan')
                    ->placeholder('Tidak dipetakan'),
                TextEntry::make('village.name')
                    ->label('Desa/Kelurahan')
                    ->placeholder('Tidak dipetakan'),
                Grid::make(3)
                    ->schema([
                        TextEntry::make('rt')->label('RT')->placeholder('-'),
                        TextEntry::make('rw')->label('RW')->placeholder('-'),
                        TextEntry::make('postal_code')->label('Kode Pos')->placeholder('-'),
                    ])
                    ->columnSpanFull(),
                TextEntry::make('map_link')
                    ->label('Titik Peta')
                    ->state(fn (Cooperative $record): ?string => filled($record->latitude) && filled($record->longitude)
                        ? 'Buka di Google Maps'
                        : null)
                    ->url(fn (Cooperative $record): ?string => filled($record->latitude) && filled($record->longitude)
                        ? "https://www.google.com/maps/search/?api=1&query={$record->latitude},{$record->longitude}"
                        : null, shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedMap)
                    ->color('primary')
                    ->placeholder('Belum ditandai')
                    ->columnSpanFull(),
            ])
            ->columns(['default' => 1, 'sm' => 2]);
    }

    /**
     * Ikon pensil di kepala kartu. Hanya kolom pada $columns yang diisi dan disimpan.
     *
     * @param  \Closure(): array<int, Component>  $fields
     * @param  array<int, string>  $columns
     */
    private static function editAction(string $name, string $heading, \Closure $fields, array $columns): Action
    {
        return Action::make($name)
            ->label($heading)
            ->icon(Heroicon::OutlinedPencilSquare)
            ->iconButton()
            ->color('gray')
            ->slideOver()
            ->modalHeading($heading)
            ->modalSubmitActionLabel('Simpan')
            ->visible(fn (Cooperative $record): bool => CooperativeResource::canEdit($record))
            ->schema($fields)
            ->fillForm(function (Cooperative $record) use ($columns): array {
                $data = Arr::only($record->attributesToArray(), $columns);

                return in_array('village_id', $columns, true)
                    ? CooperativeForm::fillLocationState($data, $record)
                    : $data;
            })
            ->action(function (array $data, Cooperative $record) use ($columns): void {
                $record->update(Arr::only(self::normalizeCooperativeCoordinatesForSave($data), $columns));
            })
            ->successNotificationTitle('Data koperasi tersimpan');
    }

    private static function formatDateTime(mixed $value): string
    {
        return ($value instanceof CarbonInterface ? $value : Carbon::parse((string) $value))->format('d M Y H:i');
    }
}
