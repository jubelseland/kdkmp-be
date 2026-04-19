<?php

namespace App\Filament\Resources\Articles\Schemas;

use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Filesystem\FilesystemAdapter;
use League\Flysystem\UnableToCheckFileExistence;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Artikel')
                    ->description('Informasi dasar artikel atau berita')
                    ->schema([
                        Select::make('category')
                            ->label('Kategori')
                            ->required()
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
                            ->searchable()
                            ->placeholder('Pilih kategori utama artikel')
                            ->helperText('Pilih kategori yang paling sesuai dengan topik artikel'),

                        TextInput::make('title')
                            ->label('Judul Artikel')
                            ->placeholder('Contoh: Cara Mengembangkan Usaha Koperasi di Era Digital')
                            ->required()
                            ->maxLength(255),

                        FileUpload::make('featured_image')
                            ->label('Gambar Thumbnail')
                            ->required()
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatios([
                                '16:9',
                                '4:3',
                                '1:1',
                            ])
                            ->getUploadedFileUsing(function (BaseFileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                                /** @var FilesystemAdapter $storage */
                                $storage = $component->getDisk();
                                $shouldFetchFileInformation = $component->shouldFetchFileInformation();

                                if ($shouldFetchFileInformation) {
                                    try {
                                        if (! $storage->exists($file)) {
                                            return null;
                                        }
                                    } catch (UnableToCheckFileExistence $exception) {
                                        return null;
                                    }
                                }

                                $url = route('media.show', ['path' => $file]);

                                return [
                                    'name' => ($component->isMultiple() ? ($storedFileNames[$file] ?? null) : $storedFileNames) ?? basename($file),
                                    'size' => $shouldFetchFileInformation ? $storage->size($file) : 0,
                                    'type' => $shouldFetchFileInformation ? $storage->mimeType($file) : null,
                                    'url' => $url,
                                ];
                            })
                            ->directory('articles')
                            ->visibility('public')
                            ->disk('s3-proxy')
                            ->maxSize(5120)
                            ->helperText('Ukuran maksimal 5MB. Rasio yang disarankan: 16:9'),

                        RichEditor::make('content')
                            ->label('Konten')
                            ->required()
                            ->toolbarButtons([
                                ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
                                ['h2', 'h3', 'alignStart', 'alignCenter', 'alignEnd'],
                                ['blockquote', 'codeBlock', 'bulletList', 'orderedList'],
                                ['table', 'attachFiles'],
                                ['undo', 'redo'],
                            ])
                            ->fileAttachmentsDisk('s3-proxy')
                            ->fileAttachmentsDirectory('articles')
                            ->fileAttachmentsVisibility('public'),

                        Toggle::make('is_published')
                            ->label('Publikasikan')
                            ->helperText('Artikel akan tampil di website')
                            ->default(true),

                        Toggle::make('is_featured')
                            ->label('Artikel Unggulan')
                            ->onIcon(Heroicon::Star)
                            ->offIcon(Heroicon::Star)
                            ->helperText('Tampilkan artikel ini di halaman utama')
                            ->default(false),
                    ]),
            ])->columns(1);
    }
}
