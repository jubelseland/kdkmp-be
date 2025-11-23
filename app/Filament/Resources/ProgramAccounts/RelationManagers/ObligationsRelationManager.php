<?php

namespace App\Filament\Resources\ProgramAccounts\RelationManagers;

use App\Models\ProgramObligation;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ObligationsRelationManager extends RelationManager
{
  protected static string $relationship = 'programObligations';

  protected static bool $isLazy = false;

  public static function getTitle(Model $ownerRecord, string $pageClass): string
  {
    return 'Jadwal Cicilan';
  }

  public function table(Table $table): Table
  {
    return $table
      ->recordTitleAttribute('period_label')
      ->columns([
        TextColumn::make('installment_number')
          ->label('Angsuran ke-')
          ->weight('bold')
          ->color('primary')
          ->formatStateUsing(fn($state) => "Angsuran ke-{$state}")
          ->sortable()
          ->searchable(false),

        TextColumn::make('period_label')
          ->label('Periode')
          ->weight('bold')
          ->state(fn($record) => $record->period_label)
          ->sortable(['period_year', 'period_month'])
          ->searchable(false),

        TextColumn::make('obligated_amount')
          ->label('Jumlah Tagihan')
          ->money('IDR', decimalPlaces: 0)
          ->sortable(),

        TextColumn::make('paid_amount')
          ->label('Sudah Dibayar')
          ->money('IDR', decimalPlaces: 0)
          ->color('success')
          ->sortable(),

        TextColumn::make('remaining_amount')
          ->label('Sisa Tagihan')
          ->money('IDR', decimalPlaces: 0)
          ->color('warning')
          ->sortable(),

        TextColumn::make('due_date')
          ->label('Jatuh Tempo')
          ->date('d M Y')
          ->sortable()
          ->color(fn($record) => $record->isOverdue() ? 'danger' : null),

        TextColumn::make('status')
          ->label('Status')
          ->badge()
          ->formatStateUsing(fn($state) => match ($state) {
            'pending' => 'Belum Dibayar',
            'paid' => 'Lunas',
            'overdue' => 'Terlambat',
            default => $state,
          })
          ->color(fn($state) => match ($state) {
            'pending' => 'warning',
            'paid' => 'success',
            'overdue' => 'danger',
            default => 'gray',
          })
          ->icon(fn($state) => match ($state) {
            'pending' => 'heroicon-o-clock',
            'paid' => 'heroicon-o-check-circle',
            'overdue' => 'heroicon-o-exclamation-triangle',
            default => 'heroicon-o-question-mark-circle',
          })
          ->sortable(),

        TextColumn::make('paid_off_date')
          ->label('Tanggal Lunas')
          ->date('d M Y')
          ->placeholder('-')
          ->sortable()
          ->toggleable(isToggledHiddenByDefault: true),
      ])
      ->filters([
        SelectFilter::make('status')
          ->label('Status')
          ->options([
            'pending' => 'Belum Dibayar',
            'paid' => 'Lunas',
            'overdue' => 'Terlambat',
          ]),
      ])
      ->emptyStateHeading('Belum ada tagihan')
      ->emptyStateDescription('Tagihan bulanan akan otomatis dibuat saat rekening dibuat.')
      ->emptyStateIcon('heroicon-o-document-text');
  }
}
