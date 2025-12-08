<?php

namespace App\Filament\Resources\Articles\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('featured_image')
                    ->label('Thumbnail')
                    ->imageHeight(60)
                    ->disk('public')
                    ->circular()
                    ->defaultImageUrl(url('/assets/images/placeholder/cube.png')),

                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->weight(FontWeight::SemiBold)
                    ->limit(50)
                    ->tooltip(fn($record) => $record->title),

                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('views')
                    ->label('Views')
                    ->badge()
                    ->color('success')
                    ->alignCenter()
                    ->sortable(),

                ToggleColumn::make('is_published')
                    ->label('Status Publikasi')
                    ->alignCenter()
                    ->afterStateUpdated(function ($record, $state) {
                        if ($state && !$record->published_at) {
                            $record->update(['published_at' => now()]);
                        }
                    }),

                ToggleColumn::make('is_featured')
                    ->label('Unggulan')
                    ->alignCenter()
                    ->onIcon(Heroicon::Star)
                    ->offIcon(Heroicon::Star),

                TextColumn::make('author.name')
                    ->label('Penulis')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('published_at')
                    ->label('Tanggal Publikasi')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Diupdate')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options([
                        'Bisnis' => 'Bisnis',
                        'Edukasi' => 'Edukasi',
                        'Informasi' => 'Informasi',
                        'Keuangan' => 'Keuangan',
                        'Komunitas' => 'Komunitas',
                        'Regulasi & Kebijakan' => 'Regulasi & Kebijakan',
                        'Simpan Pinjam' => 'Simpan Pinjam',
                        'Teknologi' => 'Teknologi',
                        'Tips Koperasi' => 'Tips Koperasi',
                        'Lainnya' => 'Lainnya',
                    ])
                    ->multiple(),

                SelectFilter::make('is_published')
                    ->label('Status Publikasi')
                    ->options([
                        1 => 'Published',
                        0 => 'Draft',
                    ])
                    ->native(false),

                SelectFilter::make('is_featured')
                    ->label('Unggulan')
                    ->options([
                        1 => 'Ya',
                        0 => 'Tidak',
                    ])
                    ->native(false),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Lihat')
                    ->url(fn($record) => route('news.show', $record->slug))
                    ->openUrlInNewTab(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
