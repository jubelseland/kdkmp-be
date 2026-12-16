<?php

namespace App\Filament\Resources\Partners\Schemas;

use App\Models\ProgramType;
use App\Support\UploadHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class PartnerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Mitra')
                    ->description('Informasi data mitra')
                    ->icon('heroicon-o-user')
                    ->collapsible()
                    ->schema([
                        Select::make('program_type_id')
                            ->label('Jenis Tabungan')
                            ->options(fn () => ProgramType::query()->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                        TextInput::make('name')
                            ->label('Nama')
                            ->placeholder('Contoh: PT. Travel Indonesia')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('license_number')
                            ->label('Nomor Izin Berusaha')
                            ->numeric()
                            ->placeholder('Contoh: 9120000792674')
                            ->maxLength(255)
                            ->required(),
                        TextInput::make('sk_number')
                            ->label('Nomor SK Kemenkumham')
                            ->placeholder('Contoh: AHU-0027149.AH.01.01.TAHUN 2021')
                            ->maxLength(255),
                        TextInput::make('contact_person')
                            ->label('Nama PIC')
                            ->placeholder('Contoh: John Doe')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('phone')
                            ->label('Nomor Telepon')
                            ->tel()
                            ->placeholder('Contoh: 081234567890')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Email')
                            ->placeholder('Contoh: john.doe@example.com')
                            ->email()
                            ->maxLength(255),
                        TextInput::make('website')
                            ->label('Website')
                            ->url()
                            ->placeholder('Contoh: https://www.travelindonesia.com')
                            ->suffixIcon(Heroicon::GlobeAlt)
                            ->maxLength(255),
                        Textarea::make('address')
                            ->label('Alamat')
                            ->placeholder('Contoh: Jl. Raya No. 123, Jakarta')
                            ->required()
                            ->maxLength(500)
                            ->autosize()
                            ->columnSpanFull(),
                        FileUpload::make('logo')
                            ->label('Logo')
                            ->disk('s3-proxy')
                            ->directory('partners/logos')
                            ->acceptedFileTypes(UploadHelper::IMAGE_TYPES)
                            ->visibility('public')
                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatios([
                                '16:9',
                                '4:3',
                                '1:1',
                            ])
                            ->maxSize(2048)
                            ->columnSpanFull(),
                        RichEditor::make('description')
                            ->label('Deskripsi')
                            ->placeholder('Opsional')
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ])->columns(1);
    }
}
