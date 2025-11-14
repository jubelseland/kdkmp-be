<?php

namespace App\Filament\Resources\Articles\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Artikel')
                    ->description('Informasi dasar artikel atau berita')
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul Artikel')
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, callable $set) => $set('slug', Str::slug($state)))
                            ->columnSpanFull(),

                        TextInput::make('slug')
                            ->label('Slug (URL)')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->helperText('URL-friendly version dari judul. Akan di-generate otomatis.')
                            ->columnSpanFull(),

                        Select::make('category')
                            ->label('Kategori')
                            ->required()
                            ->options([
                                'Tips Koperasi' => 'Tips Koperasi',
                                'Keuangan' => 'Keuangan',
                                'Komunitas' => 'Komunitas',
                                'Teknologi' => 'Teknologi',
                                'Edukasi' => 'Edukasi',
                                'Bisnis' => 'Bisnis',
                            ])
                            ->searchable()
                            ->native(false),

                        Select::make('author_id')
                            ->label('Penulis')
                            ->relationship('author', 'name')
                            ->required()
                            ->searchable()
                            ->preload()
                            ->default(fn () => auth()->id())
                            ->helperText('User yang menulis artikel ini'),

                        Textarea::make('excerpt')
                            ->label('Ringkasan')
                            ->rows(3)
                            ->maxLength(500)
                            ->helperText('Ringkasan singkat artikel (maks. 500 karakter)')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Konten Artikel')
                    ->description('Isi lengkap artikel')
                    ->schema([
                        RichEditor::make('content')
                            ->label('Konten')
                            ->required()
                            ->toolbarButtons([
                                'bold',
                                'italic',
                                'strike',
                                'link',
                                'h2',
                                'h3',
                                'bulletList',
                                'orderedList',
                                'blockquote',
                                'codeBlock',
                                'undo',
                                'redo',
                            ])
                            ->columnSpanFull(),
                    ]),

                Section::make('Gambar Unggulan')
                    ->description('Upload gambar utama artikel')
                    ->schema([
                        FileUpload::make('featured_image')
                            ->label('Gambar Unggulan')
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatios([
                                '16:9',
                                '4:3',
                                '1:1',
                            ])
                            ->directory('articles')
                            ->visibility('public')
                            ->disk('public')
                            ->maxSize(2048)
                            ->helperText('Ukuran maksimal 2MB. Rasio yang disarankan: 16:9')
                            ->columnSpanFull(),
                    ]),

                Section::make('Pengaturan Publikasi')
                    ->description('Atur status dan waktu publikasi artikel')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                Toggle::make('is_published')
                                    ->label('Publikasikan')
                                    ->helperText('Artikel akan tampil di website')
                                    ->default(false)
                                    ->live(),

                                Toggle::make('is_featured')
                                    ->label('Artikel Unggulan')
                                    ->helperText('Tampilkan di halaman utama')
                                    ->default(false),

                                DateTimePicker::make('published_at')
                                    ->label('Tanggal Publikasi')
                                    ->default(now())
                                    ->required(fn ($get) => $get('is_published'))
                                    ->helperText('Kapan artikel ini dipublikasikan'),
                            ]),
                    ]),
            ]);
    }
}
