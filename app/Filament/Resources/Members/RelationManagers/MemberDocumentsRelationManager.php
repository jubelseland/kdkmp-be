<?php

namespace App\Filament\Resources\Members\RelationManagers;

use App\Filament\Resources\Members\Schemas\MemberForm;
use App\Models\MemberDocument;
use App\Rules\SecureMixedUpload;
use App\Support\MediaUrl;
use App\Support\UploadHelper;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Tab Dokumen pada halaman Ubah dan Lihat anggota (KTP, KK, NPWP, dan sebagainya).
 */
class MemberDocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'memberDocuments';

    protected static ?string $title = 'Dokumen';

    protected static ?string $modelLabel = 'dokumen';

    protected static string|BackedEnum|null $icon = Heroicon::OutlinedDocumentText;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Dokumen';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('document_type')
                ->label('Jenis Dokumen')
                ->options(MemberForm::DOCUMENT_TYPES)
                ->searchable()
                ->required(),
            FileUpload::make('file_path')
                ->label('File Dokumen')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'])
                ->rules([new SecureMixedUpload])
                ->validationMessages([
                    'mimetypes' => 'File harus berupa PDF atau gambar yang valid (JPG, PNG, GIF, WEBP).',
                ])
                ->maxSize(2048)
                ->helperText('Maksimal 2MB. Format yang diperbolehkan: PDF, JPG, PNG, JPEG.')
                ->directory('members/documents')
                ->disk('s3-proxy')
                ->visibility('private')
                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                ->downloadable()
                ->openable()
                ->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('document_type')
            ->columns([
                TextColumn::make('document_type')
                    ->label('Jenis Dokumen')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (?string $state): string => MemberForm::DOCUMENT_TYPES[$state] ?? (string) $state)
                    ->sortable(),
                // Tabel hanya menyimpan jenis dan path file, jadi nama file diambil dari path-nya.
                TextColumn::make('file_path')
                    ->label('Nama File')
                    ->formatStateUsing(fn (?string $state): string => basename((string) $state))
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Tanggal Unggah')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada dokumen')
            ->emptyStateDescription('Unggah KTP, Kartu Keluarga, atau dokumen lain milik anggota ini.')
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Dokumen')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->modalHeading('Tambah Dokumen'),
            ])
            ->recordActions([
                Action::make('lihat')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (MemberDocument $record): ?string => MediaUrl::fromKey($record->file_path))
                    ->openUrlInNewTab()
                    ->visible(fn (MemberDocument $record): bool => filled($record->file_path)),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
