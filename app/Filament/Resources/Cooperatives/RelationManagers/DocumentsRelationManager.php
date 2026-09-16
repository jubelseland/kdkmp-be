<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Rules\SecurePdfUpload;
use App\Support\MediaUrl;
use App\Support\UploadHelper;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Dokumen';

    protected static ?string $modelLabel = 'dokumen';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Dokumen';
    }

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        /** @var Cooperative $ownerRecord */
        [$uploaded, $required] = static::completeness($ownerRecord);

        return Tab::make('Dokumen')
            ->icon(Heroicon::OutlinedDocumentText)
            ->badge("{$uploaded}/{$required}");
    }

    /**
     * Pembina tidak punya izin ubah master koperasi, jadi input arsip
     * dilakukan di halaman Lihat — jangan paksa relation manager read-only.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('cooperative_document_type_id')
                ->label('Jenis Dokumen')
                ->relationship('documentType', 'name')
                ->options(function (string $operation): array {
                    $query = CooperativeDocumentType::query()->orderBy('sort_order');

                    if ($operation === 'create') {
                        /** @var Cooperative $owner */
                        $owner = $this->getOwnerRecord();
                        $query->whereNotIn('id', $owner->documents()->pluck('cooperative_document_type_id'));
                    }

                    return $query->pluck('name', 'id')->all();
                })
                ->required()
                ->searchable()
                ->disabled(fn (string $operation): bool => $operation === 'edit')
                ->dehydrated(),
            FileUpload::make('file_path')
                ->label('File (PDF)')
                ->directory('cooperatives/documents')
                ->disk('s3-proxy')
                ->visibility('public')
                ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                ->acceptedFileTypes(['application/pdf'])
                ->rules([new SecurePdfUpload])
                ->validationMessages([
                    'mimetypes' => 'File harus berupa PDF yang valid.',
                ])
                ->maxSize(5120)
                ->downloadable()
                ->openable()
                ->required(),
            Textarea::make('notes')
                ->label('Catatan')
                ->maxLength(500),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->heading('Dokumen')
            ->description($this->getSummaryDescription())
            ->emptyStateHeading('Belum ada dokumen diunggah')
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->columns([
                TextColumn::make('documentType.name')
                    ->label('Jenis Dokumen')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('uploaded_at')
                    ->label('Tanggal Unggah')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                TextColumn::make('uploadedBy.name')
                    ->label('Diunggah Oleh')
                    ->placeholder('-'),
                TextColumn::make('notes')
                    ->label('Catatan')
                    ->limit(50)
                    ->placeholder('-'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Unggah Dokumen')
                    ->modalHeading('Unggah Dokumen')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['uploaded_by'] = Auth::id();
                        $data['uploaded_at'] = now();

                        return $data;
                    }),
            ])
            ->recordActions([
                Action::make('lihat')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (CooperativeDocument $record): ?string => MediaUrl::fromKey($record->file_path))
                    ->openUrlInNewTab()
                    ->visible(fn (CooperativeDocument $record): bool => filled($record->file_path)),
                EditAction::make()
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['uploaded_by'] = Auth::id();
                        $data['uploaded_at'] = now();

                        return $data;
                    }),
                DeleteAction::make(),
            ]);
    }

    private function getSummaryDescription(): string
    {
        /** @var Cooperative $cooperative */
        $cooperative = $this->getOwnerRecord();

        [$uploaded, $required] = static::completeness($cooperative);
        $percentage = $required > 0 ? round(($uploaded / $required) * 100) : 0;

        return "Kelengkapan: {$uploaded}/{$required} dokumen wajib ({$percentage}%)";
    }

    /**
     * @return array{0: int, 1: int} [jumlah tertaut, jumlah wajib]
     */
    private static function completeness(Cooperative $cooperative): array
    {
        $required = CooperativeDocumentType::query()->where('is_required', true)->pluck('id');

        $uploaded = CooperativeDocument::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->whereIn('cooperative_document_type_id', $required)
            ->count();

        return [$uploaded, $required->count()];
    }
}
