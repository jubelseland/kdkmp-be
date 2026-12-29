<?php

namespace App\Filament\Resources\JournalEntries\Schemas;

use App\Filament\Support\JournalSource;
use App\Models\JournalEntry;
use Carbon\Carbon;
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
                            ->formatStateUsing(fn ($state) => match ($state) {
                                'general' => 'Jurnal Umum',
                                'auto' => 'Jurnal Otomatis',
                                'adjusting' => 'Jurnal Penyesuaian',
                                'closing' => 'Jurnal Penutup',
                                'opening_balance' => 'Saldo Awal',
                                default => $state,
                            })
                            ->color(fn ($state) => match ($state) {
                                'general' => 'primary',
                                'auto' => 'info',
                                'adjusting' => 'warning',
                                'closing' => 'danger',
                                'opening_balance' => 'info',
                                default => 'gray',
                            }),

                        TextEntry::make('status')
                            ->label('Status')
                            ->state(fn (JournalEntry $record): string => $record->display_status)
                            ->badge()
                            ->formatStateUsing(fn ($state) => match ($state) {
                                'draft' => 'Draft',
                                'posted' => 'Posted',
                                'reversed' => 'Reversed',
                                default => $state,
                            })
                            ->color(fn ($state) => match ($state) {
                                'draft' => 'gray',
                                'posted' => 'success',
                                'reversed' => 'danger',
                                default => 'gray',
                            }),

                        TextEntry::make('description')
                            ->label('Keterangan')
                            ->wrap(),

                        TextEntry::make('source')
                            ->label('Asal')
                            ->state(fn (JournalEntry $record): ?string => ($label = JournalSource::label($record)) === null
                                ? null
                                : collect([$label, JournalSource::number($record)])->unique()->implode(' · '))
                            ->url(fn (JournalEntry $record): ?string => JournalSource::url($record))
                            ->openUrlInNewTab()
                            ->color(fn (JournalEntry $record): ?string => JournalSource::url($record) ? 'primary' : null)
                            ->placeholder('Dibuat manual'),

                        TextEntry::make('notes')
                            ->label('Catatan')
                            ->placeholder('-')
                            ->wrap(),
                    ])
                    ->columns(3),

                Section::make('Informasi Posting')
                    ->collapsed()
                    ->schema([
                        TextEntry::make('postedByUser.name')
                            ->label('Posted By')
                            ->placeholder('-')
                            ->default('-')
                            ->formatStateUsing(fn ($state) => $state ?: '-'),

                        TextEntry::make('posted_at')
                            ->label('Posted At')
                            ->formatStateUsing(fn ($state) => $state ? Carbon::parse($state)->format('d/m/Y H:i') : '-')
                            ->placeholder('-'),

                        TextEntry::make('reversedByUser.name')
                            ->label('Reversed By')
                            ->placeholder('-')
                            ->default('-')
                            ->formatStateUsing(fn ($state) => $state ?: '-'),

                        TextEntry::make('reversed_at')
                            ->label('Reversed At')
                            ->formatStateUsing(fn ($state) => $state ? Carbon::parse($state)->format('d/m/Y H:i') : '-')
                            ->placeholder('-'),
                    ])
                    ->columns(2)
                    ->visible(fn ($record) => $record->status !== 'draft'),
            ])
            ->columns(1);
    }
}
