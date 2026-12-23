<?php

namespace App\Filament\Resources\Loans\RelationManagers;

use App\Filament\Resources\LoanSchedules\Actions\BulkMarkAsPaidAction;
use App\Models\LoanSchedule;
use Filament\Actions\AssociateAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DissociateAction;
use Filament\Actions\DissociateBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class LoanSchedulesRelationManager extends RelationManager
{
    protected static string $relationship = 'loanSchedules';

    public function isReadOnly(): bool
    {
        return true;
    }

    protected static bool $isLazy = false;

    protected static ?string $title = 'Jadwal Angsuran';

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        return Tab::make('Jadwal Angsuran')
            ->badge($ownerRecord->loanSchedules()->count())
            ->badgeTooltip("Total: {$ownerRecord->loanSchedules()->count()} Angsuran | Belum Lunas: {$ownerRecord->loanSchedules()->where('status', 'pending')->count()} | Sudah Lunas: {$ownerRecord->loanSchedules()->where('status', 'paid')->count()} | Terlambat: {$ownerRecord->loanSchedules()->where('status', 'overdue')->count()}")
            ->icon('heroicon-o-calendar-days');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('installment_number')
            ->columns([
                TextColumn::make('installment_number')
                    ->label('Angsuran Ke')
                    ->sortable()
                    ->formatStateUsing(fn ($state) => "Angsuran ke-{$state}"),

                TextColumn::make('due_date')
                    ->label('Jatuh Tempo')
                    ->date('d M Y')
                    ->sortable()
                    ->color(fn ($record) => $record->isOverdue() ? 'danger' : null),

                TextColumn::make('principal_amount')
                    ->alignEnd()
                    ->label('Pokok')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('interest_amount')
                    ->alignEnd()
                    ->label('Bunga')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('total_amount')
                    ->alignEnd()
                    ->label('Total Angsuran')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('paid_amount')
                    ->alignEnd()
                    ->label('Sudah Dibayar')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('remaining_amount')
                    ->alignEnd()
                    ->label('Sisa')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->color(fn ($state) => $state > 0 ? 'warning' : 'success'),

                TextColumn::make('amount_due')
                    ->label('Tagihan Saat Ini')
                    ->state(fn (LoanSchedule $record): ?float => $record->status === 'paid' ? null : $record->amount_due)
                    ->placeholder('Lunas')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->alignEnd()
                    ->weight('bold')
                    ->tooltip(fn (LoanSchedule $record): ?string => (float) $record->penalty_remaining > 0
                        ? 'Termasuk sisa denda Rp '.number_format((float) $record->penalty_remaining, 0, ',', '.')
                        : null),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'paid' => 'success',
                        'overdue' => 'danger',
                        'partial' => 'info',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'paid' => 'heroicon-o-check-circle',
                        'overdue' => 'heroicon-o-exclamation-triangle',
                        'partial' => 'heroicon-o-minus-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Belum Lunas',
                        'paid' => 'Sudah Lunas',
                        'overdue' => 'Terlambat',
                        'partial' => 'Sebagian',
                        default => $state,
                    })
                    ->sortable(),

                TextColumn::make('paid_date')
                    ->label('Tanggal Bayar')
                    ->date('d M Y')
                    ->placeholder('Belum dibayar')
                    ->sortable(),

                TextColumn::make('penalty_fee')
                    ->alignEnd()
                    ->label('Denda')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable()
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->options([
                        'pending' => 'Belum Lunas',
                        'paid' => 'Sudah Lunas',
                        'overdue' => 'Terlambat',
                        'partial' => 'Sebagian',
                    ]),

                Filter::make('overdue')
                    ->label('Lewat jatuh tempo (belum lunas)')
                    ->query(fn (Builder $query): Builder => $query->whereDateBefore('due_date', now()->toDateString())
                        ->where('status', '!=', 'paid')),

                Filter::make('due_today')
                    ->label('Jatuh Tempo Hari Ini')
                    ->query(fn (Builder $query): Builder => $query->whereOnDate('due_date', now()->toDateString())
                        ->where('status', '!=', 'paid')),
                TrashedFilter::make(),
            ])
            ->headerActions([
                CreateAction::make(),
                AssociateAction::make(),
            ])
            ->recordActions([
                // ViewAction::make(),
                EditAction::make(),
                DissociateAction::make(),
                DeleteAction::make(),
                ForceDeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkMarkAsPaidAction::make(),
                    DissociateBulkAction::make(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
    }
}
