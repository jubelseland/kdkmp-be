<?php

namespace App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts\RelationManagers;

use App\Models\ChartOfAccount;
use App\Models\SimkopdesFinancialAccountMapping;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class MappingsRelationManager extends RelationManager
{
    protected static string $relationship = 'mappings';

    protected static ?string $title = 'Pemetaan Kode COA KDMP';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Pemetaan Kode COA KDMP';
    }

    public function isReadOnly(): bool
    {
        // Resource sengaja tanpa halaman Edit; pengelolaan mapping dilakukan
        // pada halaman View, jadi paksa mode tulis agar aksi CRUD tetap aktif.
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('cooperative_id')
                    ->label('Lingkup Koperasi')
                    ->relationship('cooperative', 'name', fn ($query) => $query->orderBy('name'))
                    ->searchable()
                    ->preload()
                    ->nullable()
                    ->placeholder('Global — berlaku untuk semua koperasi')
                    ->helperText('Kosongkan untuk pemetaan global. Pilih koperasi untuk override khusus koperasi tersebut.')
                    ->live(),
                Select::make('coa_code')
                    ->label('Kode COA KDMP')
                    ->options(fn (Get $get): array => $this->coaOptions($get('cooperative_id')))
                    ->searchable()
                    ->required()
                    ->helperText('Saldo akun ini (beserta sub-akunnya) dijumlahkan ke akun SIMKOPDES.'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('coa_code')
            ->columns([
                TextColumn::make('coa_code')
                    ->label('Kode COA')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('coa_name')
                    ->label('Nama COA')
                    ->state(fn (SimkopdesFinancialAccountMapping $record): string => $this->coaName($record->coa_code, $record->cooperative_id))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('cooperative.name')
                    ->label('Lingkup')
                    ->badge()
                    ->placeholder('Global')
                    ->color(fn (SimkopdesFinancialAccountMapping $record): string => $record->cooperative_id === null ? 'gray' : 'info'),
            ])
            ->defaultSort('coa_code')
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Pemetaan')
                    ->icon('heroicon-o-plus-circle')
                    ->modalHeading('Tambah Pemetaan COA')
                    ->using(fn (array $data): Model => $this->persistMapping($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(fn (SimkopdesFinancialAccountMapping $record, array $data): Model => $this->persistMapping($data, $record)),
                DeleteAction::make(),
            ])
            ->toolbarActions([])
            ->emptyStateHeading('Belum ada pemetaan')
            ->emptyStateDescription('Tambahkan kode COA KDMP yang dijumlahkan ke akun SIMKOPDES ini.')
            ->emptyStateIcon('heroicon-o-link');
    }

    private function persistMapping(array $data, ?SimkopdesFinancialAccountMapping $record = null): Model
    {
        $cooperativeId = $data['cooperative_id'] ?? null;
        $coaCode = (string) ($data['coa_code'] ?? '');

        $duplicate = $this->getRelationship()
            ->where('coa_code', $coaCode)
            ->when(
                $cooperativeId === null,
                fn ($query) => $query->whereNull('cooperative_id'),
                fn ($query) => $query->where('cooperative_id', $cooperativeId),
            )
            ->when($record, fn ($query) => $query->whereKeyNot($record->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'coa_code' => 'Kode COA ini sudah dipetakan untuk lingkup yang sama.',
            ]);
        }

        if ($record !== null) {
            $record->update($data);

            return $record->fresh() ?? $record;
        }

        return $this->getRelationship()->create($data);
    }

    /**
     * @return array<string, string>
     */
    private function coaOptions(mixed $cooperativeId): array
    {
        $query = ChartOfAccount::query();

        if ($cooperativeId !== null && $cooperativeId !== '') {
            $query->forCooperative((int) $cooperativeId);
        } else {
            $query->whereNull('cooperative_id');
        }

        return $query->orderBy('code')
            ->get(['code', 'name'])
            ->mapWithKeys(fn (ChartOfAccount $account): array => [
                $account->code => "{$account->code} — {$account->name}",
            ])
            ->all();
    }

    private function coaName(string $code, mixed $cooperativeId): string
    {
        $query = ChartOfAccount::query()->where('code', $code);

        if ($cooperativeId !== null && $cooperativeId !== '') {
            $query->forCooperative((int) $cooperativeId);
        } else {
            $query->whereNull('cooperative_id');
        }

        return (string) ($query->value('name') ?? '-');
    }
}
