<?php

namespace App\Filament\Resources\ProgramPackages\Schemas;

use App\Models\Partner;
use App\Models\ProgramType;
use App\Support\UploadHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ProgramPackageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Paket')
                    ->description('Informasi dasar paket tabungan')
                    ->icon(Heroicon::RectangleStack)
                    ->collapsible()
                    ->schema([
                        Select::make('program_type_id')
                            ->label('Jenis Tabungan')
                            ->options(ProgramType::where('is_active', true)->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(fn ($set) => $set('partner_id', null)),
                        Select::make('partner_id')
                            ->label('Mitra Tabungan')
                            ->options(function ($get) {
                                $programTypeId = $get('program_type_id');
                                if (! $programTypeId) {
                                    return [];
                                }

                                return Partner::where('program_type_id', $programTypeId)
                                    ->where('is_active', true)
                                    ->pluck('name', 'id');
                            })
                            ->required()
                            ->searchable()
                            ->placeholder('Pilih mitra tabungan (opsional)')
                            ->helperText('Pilih mitra tabungan yang menyediakan paket ini'),
                        TextInput::make('name')
                            ->label('Nama Paket')
                            ->placeholder('Contoh: Paket Umrah Reguler 12 Hari')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('price')
                            ->label('Harga Dasar')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->numeric()
                            ->minValue(0)
                            ->placeholder('0')
                            ->required()
                            ->helperText('Harga dasar paket. Jika ada varian, harga varian akan digunakan'),
                        RichEditor::make('description')
                            ->label('Deskripsi')
                            ->placeholder('Deskripsi lengkap paket program')
                            ->columnSpanFull(),
                        FileUpload::make('images')
                            ->label('Gambar Paket')
                            ->disk('s3-proxy')
                            ->directory('program-packages/images')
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
                            ->multiple()
                            ->maxFiles(5)
                            ->maxSize(2048)
                            ->helperText('Maksimal 5 gambar, ukuran maksimal 2MB per gambar')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),

                Section::make('Varian Paket')
                    ->description('Tambahkan varian paket jika diperlukan (contoh: Quad, Triple, Double untuk umrah)')
                    ->icon(Heroicon::SquaresPlus)
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        Repeater::make('variants')
                            ->label('Varian')
                            ->relationship()
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nama Varian')
                                    ->placeholder('Contoh: Quad, Triple, Double')
                                    ->required()
                                    ->maxLength(255)
                                    ->helperText('Nama varian, contoh: Quad (4 orang, 1 kamar)'),
                                TextInput::make('price')
                                    ->label('Harga')
                                    ->prefix('Rp')
                                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                                    ->numeric()
                                    ->minValue(0)
                                    ->placeholder('0')
                                    ->required()
                                    ->helperText('Harga untuk varian ini'),
                            ])
                            ->columns(2)
                            ->addActionLabel('Tambah Varian')
                            ->reorderable()
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->collapsible()
                            ->defaultItems(0),
                    ]),
            ])->columns(1);
    }
}
