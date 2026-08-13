<?php

namespace App\Filament\Superadmin\Resources\SimkopdesOutboxes\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SimkopdesOutboxInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ringkasan')
                    ->schema([
                        TextEntry::make('correlation_id')
                            ->label('ID Korelasi')
                            ->copyable(),
                        TextEntry::make('status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => match ($state) {
                                'pending' => 'Menunggu',
                                'processing' => 'Memproses',
                                'sent' => 'Berhasil',
                                'failed' => 'Gagal',
                                default => ucfirst($state),
                            })
                            ->color(fn (string $state): string => match ($state) {
                                'sent' => 'success',
                                'failed' => 'danger',
                                'processing' => 'info',
                                default => 'warning',
                            }),
                        TextEntry::make('http_method')
                            ->label('HTTP Method')
                            ->badge(),
                        TextEntry::make('endpoint')
                            ->label('Endpoint')
                            ->copyable()
                            ->columnSpanFull(),
                        TextEntry::make('cooperative_label')
                            ->label('Koperasi Terkait')
                            ->state(fn ($record): ?string => $record->cooperativeLabel())
                            ->placeholder('-'),
                        TextEntry::make('attempts')
                            ->label('Jumlah Percobaan'),
                        TextEntry::make('last_response_status')
                            ->label('HTTP Status Terakhir')
                            ->placeholder('-'),
                        TextEntry::make('next_attempt_at')
                            ->label('Jadwal Percobaan Berikutnya')
                            ->dateTime('d M Y H:i:s')
                            ->placeholder('-'),
                        TextEntry::make('created_at')
                            ->label('Dibuat')
                            ->dateTime('d M Y H:i:s'),
                        TextEntry::make('updated_at')
                            ->label('Diperbarui')
                            ->dateTime('d M Y H:i:s'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Error')
                    ->schema([
                        TextEntry::make('last_error')
                            ->label('Pesan Error')
                            ->placeholder('Tidak ada error')
                            ->columnSpanFull()
                            ->prose(),
                    ])
                    ->visible(fn ($record): bool => filled($record->last_error))
                    ->columnSpanFull(),

                Section::make('Payload Request')
                    ->schema([
                        TextEntry::make('payload_json')
                            ->label('JSON')
                            ->formatStateUsing(fn ($state): string => self::formatJson($state))
                            ->columnSpanFull()
                            ->prose(),
                    ])
                    ->collapsible()
                    ->collapsed()
                    ->columnSpanFull(),

                Section::make('Respons API')
                    ->schema([
                        TextEntry::make('last_response_json')
                            ->label('JSON (terdekripsi jika sync koperasi)')
                            ->formatStateUsing(fn ($state): string => self::formatJson($state))
                            ->columnSpanFull()
                            ->prose(),
                    ])
                    ->collapsible()
                    ->columnSpanFull(),
            ]);
    }

    private static function formatJson(mixed $state): string
    {
        if ($state === null || $state === []) {
            return '{}';
        }

        if (is_string($state)) {
            return $state;
        }

        return json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }
}
