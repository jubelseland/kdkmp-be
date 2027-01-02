<?php

namespace App\Filament\Resources\Members\Schemas;

use App\Enums\EmploymentStatus;
use App\Models\Agency;
use App\Models\Cooperative;
use App\Models\Member;
use App\Services\Employment\MemberEmploymentService;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/** Isian, detail, kolom, dan filter kepegawaian anggota; semuanya tersembunyi bila fitur pegawai koperasinya mati. */
final class MemberEmploymentFields
{
    public static function enabled(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Cooperative && $tenant->employee_features_enabled;
    }

    public static function formSection(): Section
    {
        $status = fn (Get $get): ?EmploymentStatus => self::status($get('employment.status'));

        return Section::make('Data Kepegawaian')
            ->description('Dasar plafon pinjaman dan daftar potongan per OPD.')
            ->visible(fn (): bool => self::enabled())
            ->schema([
                Select::make('employment.status')
                    ->label('Status Pegawai')
                    ->options(EmploymentStatus::options())
                    ->native(false)
                    ->live()
                    // Anggota lama yang datanya belum ada tetap bisa diubah tanpa mengisi bagian ini.
                    ->required(fn (?Member $record): bool => $record === null || $record->employment !== null)
                    ->afterStateUpdated(fn (Set $set) => $set('employment.grade', null)),
                Select::make('employment.agency_id')
                    ->label('OPD')
                    ->options(fn (?Member $record): array => self::agencyOptions($record))
                    ->searchable()
                    ->required(fn (Get $get): bool => $status($get) !== null)
                    ->helperText(fn (?Member $record): ?string => self::agencyOptions($record) === []
                        ? 'Belum ada OPD aktif. Tambahkan dulu di menu Data OPD.'
                        : null),
                TextInput::make('employment.nip')
                    ->label('NIP')
                    ->placeholder('Contoh: 198501012010011001')
                    ->helperText(fn (Get $get): ?string => $status($get)?->requiresNip() === false ? 'Opsional untuk non-ASN.' : '18 angka, boleh ditulis dengan spasi.')
                    ->maxLength(30)
                    ->required(fn (Get $get): bool => $status($get)?->requiresNip() ?? false)
                    ->rules(fn (Get $get, ?Member $record): array => [
                        function (string $attribute, mixed $value, Closure $fail) use ($get, $status, $record): void {
                            $nip = MemberEmploymentService::normalizeNip((string) $value);

                            if ($nip === null) {
                                return;
                            }

                            if ($status($get)?->requiresNip() && ! preg_match('/^\d{'.EmploymentStatus::NIP_LENGTH.'}$/', $nip)) {
                                $fail('NIP harus '.EmploymentStatus::NIP_LENGTH.' angka.');
                            } elseif (MemberEmploymentService::nipTaken($nip, (int) Filament::getTenant()?->getKey(), $record?->id)) {
                                $fail('NIP sudah dipakai anggota lain di koperasi ini.');
                            }
                        },
                    ]),
                Select::make('employment.grade')
                    ->label('Golongan')
                    ->options(function (Get $get) use ($status): array {
                        $grades = $status($get)?->grades() ?? [];

                        return array_combine($grades, $grades);
                    })
                    ->searchable()
                    ->placeholder('Opsional')
                    ->visible(fn (Get $get): bool => ($status($get)?->grades() ?? []) !== []),
            ])
            ->columns(2);
    }

    /**
     * @return array{status: string, agency_id: int, nip: string|null, grade: string|null}|null
     */
    public static function formState(Member $member): ?array
    {
        $employment = $member->employment;

        return $employment === null ? null : [
            'status' => $employment->status->value,
            'agency_id' => $employment->agency_id,
            'nip' => $employment->nip,
            'grade' => $employment->grade,
        ];
    }

    public static function infolistSection(): Section
    {
        return Section::make('Data Kepegawaian')
            ->description('Status pegawai dan OPD tempat bekerja')
            ->icon(Heroicon::OutlinedBuildingLibrary)
            ->visible(fn (): bool => self::enabled())
            ->columns(2)
            ->schema([
                TextEntry::make('employment.status')
                    ->label('Status Pegawai')
                    ->formatStateUsing(fn (EmploymentStatus $state): string => $state->label())
                    ->placeholder('Belum diisi'),
                TextEntry::make('employment.agency.name')
                    ->label('OPD')
                    ->placeholder('Belum diisi'),
                TextEntry::make('employment.nip')
                    ->label('NIP')
                    ->copyable()
                    ->copyMessage('NIP disalin!')
                    ->placeholder('-'),
                TextEntry::make('employment.grade')
                    ->label('Golongan')
                    ->placeholder('-'),
            ]);
    }

    public static function tableColumn(): TextColumn
    {
        return TextColumn::make('employment.agency.name')
            ->label('OPD')
            ->description(fn (Member $record): ?string => $record->employment?->status->label())
            ->placeholder('Belum diisi')
            ->wrap()
            // Cari nama OPD atau NIP.
            ->searchable(query: fn (Builder $query, string $search): Builder => $query
                ->whereHas('employment', fn (Builder $employment): Builder => $employment
                    ->where('nip', 'like', '%'.(MemberEmploymentService::normalizeNip($search) ?? $search).'%')
                    ->orWhereHas('agency', fn (Builder $agency): Builder => $agency->where('name', 'like', "%{$search}%"))))
            ->visible(fn (): bool => self::enabled());
    }

    /**
     * @return array<int, SelectFilter>
     */
    public static function tableFilters(): array
    {
        return [
            SelectFilter::make('employment_status')
                ->label('Status Pegawai')
                ->options(EmploymentStatus::options())
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['value'] ?? null,
                    fn (Builder $query, string $status): Builder => $query->whereRelation('employment', 'status', $status),
                ))
                ->visible(fn (): bool => self::enabled()),
            SelectFilter::make('agency')
                ->label('OPD')
                ->options(fn (): array => self::agencyOptions(activeOnly: false))
                ->searchable()
                ->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['value'] ?? null,
                    fn (Builder $query, string $agencyId): Builder => $query->whereRelation('employment', 'agency_id', $agencyId),
                ))
                ->visible(fn (): bool => self::enabled()),
        ];
    }

    private static function status(mixed $state): ?EmploymentStatus
    {
        return $state instanceof EmploymentStatus ? $state : EmploymentStatus::tryFrom((string) $state);
    }

    /**
     * OPD aktif, ditambah OPD anggota ini bila sudah dinonaktifkan.
     *
     * @return array<int, string>
     */
    private static function agencyOptions(?Member $record = null, bool $activeOnly = true): array
    {
        $currentId = $record?->employment?->agency_id;

        return Agency::query()
            ->where('cooperative_id', Filament::getTenant()?->getKey())
            ->when($activeOnly, fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query
                ->active()
                ->when($currentId, fn (Builder $query): Builder => $query->orWhere('id', $currentId))))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
