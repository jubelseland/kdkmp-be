<?php

namespace App\Filament\Resources\CourierEducationContents\Schemas;

use App\Models\CourierEducationContent;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CourierEducationContentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Konten')
                    ->description('Informasi dasar konten edukasi untuk kurir')
                    ->schema([
                        TextInput::make('title')
                            ->label('Judul')
                            ->placeholder('Contoh: Panduan Tata Tertib Berkendara untuk Kurir')
                            ->required()
                            ->maxLength(255)
                            ->helperText('Judul konten edukasi yang akan ditampilkan. Slug akan otomatis dibuat dari judul.'),

                        Textarea::make('description')
                            ->label('Deskripsi Singkat')
                            ->placeholder('Deskripsi singkat yang muncul di daftar konten...')
                            ->rows(2)
                            ->maxLength(500)
                            ->helperText('Deskripsi singkat yang akan muncul di list (maksimal 500 karakter)'),

                        RichEditor::make('content')
                            ->label('Konten Lengkap')
                            ->required()
                            ->fileAttachmentsDisk('s3-proxy')
                            ->fileAttachmentsDirectory('courier_education_contents')
                            ->fileAttachmentsVisibility('public')
                            ->helperText('Isi lengkap artikel edukasi. Dapat menggunakan format teks, heading, list, dan link.'),

                        Select::make('status')
                            ->label('Status')
                            ->required()
                            ->options([
                                CourierEducationContent::STATUS_DRAFT => 'Draft',
                                CourierEducationContent::STATUS_PUBLISHED => 'Published',
                                CourierEducationContent::STATUS_ARCHIVED => 'Archived',
                            ])
                            ->default(CourierEducationContent::STATUS_DRAFT)
                            ->helperText('Draft: Belum dipublikasikan | Published: Tampil di aplikasi kurir | Archived: Diarsipkan')
                            ->native(false),
                    ]),
            ])->columns(1);
    }
}
