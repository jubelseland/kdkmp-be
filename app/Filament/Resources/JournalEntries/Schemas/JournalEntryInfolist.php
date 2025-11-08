<?php

namespace App\Filament\Resources\JournalEntries\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class JournalEntryInfolist
{
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make('Informasi Jurnal')
          ->collapsible()
          ->schema([
            TextEntry::make('journal_number')
              ->label('Nomor Jurnal')
              ->weight('bold')
              ->color('primary'),

            TextEntry::make('journal_date')
              ->label('Tanggal Jurnal')
              ->date('d/m/Y'),

            TextEntry::make('journal_type')
              ->label('Tipe Jurnal')
              ->badge()
              ->formatStateUsing(fn($state) => match ($state) {
                'general' => 'Jurnal Umum',
                'auto' => 'Jurnal Otomatis',
                'adjusting' => 'Jurnal Penyesuaian',
                'closing' => 'Jurnal Penutup',
                default => $state,
              })
              ->color(fn($state) => match ($state) {
                'general' => 'primary',
                'auto' => 'info',
                'adjusting' => 'warning',
                'closing' => 'danger',
                default => 'gray',
              }),

            TextEntry::make('status')
              ->label('Status')
              ->badge()
              ->formatStateUsing(fn($state) => match ($state) {
                'draft' => 'Draft',
                'posted' => 'Posted',
                'reversed' => 'Reversed',
                default => $state,
              })
              ->color(fn($state) => match ($state) {
                'draft' => 'gray',
                'posted' => 'success',
                'reversed' => 'danger',
                default => 'gray',
              }),

            TextEntry::make('description')
              ->label('Keterangan')
              ->wrap(),

            TextEntry::make('notes')
              ->label('Catatan')
              ->placeholder('-')
              ->wrap(),
          ])
          ->columns(2),

        Section::make('Ringkasan')
          ->collapsible()
          ->schema([
            TextEntry::make('total_debit')
              ->label('Total Debit')
              ->prefix('Rp ')
              ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
              ->weight('bold')
              ->size('lg'),

            TextEntry::make('total_credit')
              ->label('Total Kredit')
              ->prefix('Rp ')
              ->formatStateUsing(fn($state) => number_format($state, 0, ',', '.'))
              ->weight('bold')
              ->size('lg'),

            TextEntry::make('balance_status')
              ->label('Status Balance')
              ->state(fn($record) => $record->isBalanced() ? 'Seimbang ✓' : 'Tidak Seimbang ✗')
              ->badge()
              ->color(fn($record) => $record->isBalanced() ? 'success' : 'danger'),
          ])
          ->columns(3),

        Section::make('Informasi Posting')
          ->collapsed()
          ->schema([
            TextEntry::make('postedByUser.name')
              ->label('Posted By')
              ->placeholder('-')
              ->default('-')
              ->formatStateUsing(fn($state) => $state ?: '-'),

            TextEntry::make('posted_at')
              ->label('Posted At')
              ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y H:i') : '-')
              ->placeholder('-'),

            TextEntry::make('reversedByUser.name')
              ->label('Reversed By')
              ->placeholder('-')
              ->default('-')
              ->formatStateUsing(fn($state) => $state ?: '-'),

            TextEntry::make('reversed_at')
              ->label('Reversed At')
              ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y H:i') : '-')
              ->placeholder('-'),
          ])
          ->columns(2)
          ->visible(fn($record) => $record->status !== 'draft'),
      ])
      ->columns(1);
  }
}
