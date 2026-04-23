<?php

namespace App\Filament\Resources\ProductCategories\Schemas;

use App\Models\ProductCategory;
use App\Support\UploadHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data Kategori')
                    ->description('Informasi dasar kategori produk')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Kategori')
                            ->placeholder('Contoh: Makanan Pokok')
                            ->required()
                            ->maxLength(100),

                        ToggleButtons::make('type')
                            ->label('Tipe Kategori')
                            ->options([
                                'grocery' => 'Sembako',
                                'pharmacy' => 'Apotek',
                                'general' => 'General Store',
                            ])
                            ->colors([
                                'grocery' => 'primary',
                                'pharmacy' => 'info',
                                'general' => 'gray',
                            ])
                            ->icons([
                                'grocery' => 'heroicon-o-shopping-bag',
                                'pharmacy' => 'heroicon-o-beaker',
                                'general' => 'heroicon-o-building-storefront',
                            ])
                            ->default('grocery')
                            ->inline()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, $set) {
                                // Reset parent ketika tipe berubah
                                $set('parent_id', null);
                            }),

                        TextInput::make('display_order')
                            ->label('Urutan Tampil')
                            ->numeric()
                            ->default(0)
                            ->helperText('Angka untuk mengurutkan kategori (0 = paling atas)'),

                        Select::make('parent_id')
                            ->label('Kategori Induk')
                            ->relationship('parent', 'name', modifyQueryUsing: function ($query, $get) {
                                $type = $get('type');
                                if ($type) {
                                    return $query->where('type', $type);
                                }
                                return $query;
                            })
                            ->searchable()
                            ->preload()
                            ->placeholder('Pilih kategori induk (opsional)')
                            ->helperText('Kosongkan jika ini adalah kategori utama')
                            ->live()
                            ->afterStateUpdated(function ($state, $set, $get) {
                                // Validasi parent harus sesuai dengan tipe
                                $type = $get('type');
                                if ($state && $type) {
                                    // Cek apakah parent yang dipilih sesuai dengan tipe
                                    $parent = ProductCategory::find($state);
                                    if ($parent && $parent->type !== $type) {
                                        $set('parent_id', null);
                                    }
                                }
                            }),

                        Textarea::make('description')
                            ->label('Deskripsi Kategori')
                            ->rows(3)
                            ->columnSpanFull()
                            ->placeholder('Deskripsikan kategori ini secara singkat...'),

                        FileUpload::make('icon')
                            ->label('Ikon / Gambar Kategori')
                            ->image()
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                            ->rules([new \App\Rules\SecureImageUpload()])
                            ->validationMessages([
                                'mimetypes' => 'File harus berupa gambar yang valid (JPG, PNG, GIF, atau WEBP).',
                            ])
                            ->imageEditor()
                            ->imageEditorAspectRatios([
                                '1:1',
                                '16:9',
                                '4:3',
                            ])
                            ->maxSize(1024)
                            ->directory('categories/icons')
                            ->disk('s3-proxy')
                            ->visibility('public')
                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                            ->helperText('Format: JPG, PNG, WEBP. Maksimal 1MB. Rekomendasi: 1:1 untuk icon')
                            ->columnSpanFull(),
                    ]),
            ])->columns(1);
    }
}
