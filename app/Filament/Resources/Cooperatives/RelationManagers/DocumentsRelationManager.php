<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Models\User;
use App\Rules\SecurePdfUpload;
use App\Support\MediaUrl;
use App\Support\UploadHelper;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Tab Dokumen: daftar semua jenis dokumen beserta berkas milik koperasi, sehingga pengguna
 * tinggal mengunggah yang belum ada tanpa memilih jenisnya dulu.
 */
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

    public function table(Table $table): Table
    {
        return $table
            // Barisnya adalah jenis dokumen, bukan relasi, agar yang belum diunggah ikut tampil.
            ->query(fn (): Builder => CooperativeDocumentType::query()
                ->with([
                    'documents' => fn ($query) => $query
                        ->where('cooperative_id', $this->getOwnerRecord()->getKey())
                        ->with('uploadedBy:id,name'),
                ])
                ->orderBy('sort_order')
                ->orderBy('id'))
            ->recordTitleAttribute('name')
            ->heading('Dokumen')
            ->description($this->getSummaryDescription(...))
            ->paginated(false)
            ->emptyStateHeading('Belum ada jenis dokumen')
            ->emptyStateIcon(Heroicon::OutlinedDocumentText)
            ->columns([
                TextColumn::make('name')
                    ->label('Dokumen')
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (CooperativeDocumentType $record): string => $record->is_required ? 'Wajib' : 'Opsional'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (CooperativeDocumentType $record): string => match (true) {
                        $this->documentFor($record) !== null => 'Sudah diunggah',
                        $this->legacyPath($record) !== null => 'Berkas lama',
                        default => 'Belum diunggah',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Sudah diunggah' => 'success',
                        'Berkas lama' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('uploaded_at')
                    ->label('Tanggal Unggah')
                    ->state(fn (CooperativeDocumentType $record) => $this->documentFor($record)?->uploaded_at)
                    ->dateTime('d M Y H:i')
                    ->placeholder('-'),
                TextColumn::make('uploaded_by')
                    ->label('Diunggah Oleh')
                    ->state(fn (CooperativeDocumentType $record): ?string => $this->documentFor($record)?->uploadedBy?->name)
                    ->placeholder('-'),
                TextColumn::make('notes')
                    ->label('Catatan')
                    ->state(fn (CooperativeDocumentType $record): ?string => $this->documentFor($record)?->notes)
                    ->limit(50)
                    ->placeholder('-'),
            ])
            ->recordActions([
                Action::make('lihat')
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->url(fn (CooperativeDocumentType $record): ?string => MediaUrl::fromKey($this->filePath($record)))
                    ->openUrlInNewTab()
                    ->visible(fn (CooperativeDocumentType $record): bool => $this->filePath($record) !== null),
                Action::make('upload')
                    ->label('Unggah')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->button()
                    ->visible(fn (CooperativeDocumentType $record): bool => $this->documentFor($record) === null
                        && $this->userCan('create', CooperativeDocument::class))
                    ->modalHeading(fn (CooperativeDocumentType $record): string => "Unggah {$record->name}")
                    ->modalSubmitActionLabel('Unggah')
                    ->schema($this->documentFields())
                    ->action(fn (CooperativeDocumentType $record, array $data) => $this->saveDocument($record, $data))
                    ->successNotificationTitle('Dokumen terunggah'),
                Action::make('ganti')
                    ->label('Ganti')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (CooperativeDocumentType $record): bool => $this->documentFor($record) !== null
                        && $this->userCan('update', $this->documentFor($record)))
                    ->modalHeading(fn (CooperativeDocumentType $record): string => "Ganti {$record->name}")
                    ->modalSubmitActionLabel('Simpan')
                    ->schema($this->documentFields())
                    ->fillForm(fn (CooperativeDocumentType $record): array => [
                        'file_path' => $this->documentFor($record)?->file_path,
                        'notes' => $this->documentFor($record)?->notes,
                    ])
                    ->action(fn (CooperativeDocumentType $record, array $data) => $this->saveDocument($record, $data))
                    ->successNotificationTitle('Dokumen tersimpan'),
                Action::make('hapus')
                    ->label('Hapus')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (CooperativeDocumentType $record): bool => $this->documentFor($record) !== null
                        && $this->userCan('delete', $this->documentFor($record)))
                    ->requiresConfirmation()
                    ->modalHeading(fn (CooperativeDocumentType $record): string => "Hapus {$record->name}")
                    ->action(fn (CooperativeDocumentType $record) => $this->documentFor($record)?->delete())
                    ->successNotificationTitle('Dokumen dihapus'),
            ]);
    }

    /**
     * @return array<int, Component>
     */
    private function documentFields(): array
    {
        return [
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
                ->helperText('Format PDF, maksimal 5MB')
                ->downloadable()
                ->openable()
                ->required(),
            Textarea::make('notes')
                ->label('Catatan')
                ->maxLength(500),
        ];
    }

    private function documentFor(CooperativeDocumentType $type): ?CooperativeDocument
    {
        return $type->documents->first();
    }

    /** Berkas AD/ART dari kolom lama koperasi yang belum diunggah ulang di tab ini. */
    private function legacyPath(CooperativeDocumentType $type): ?string
    {
        if (! in_array($type->code, ['ad', 'art'], true)) {
            return null;
        }

        return $this->getOwnerRecord()->getAttribute("{$type->code}_file") ?: null;
    }

    private function filePath(CooperativeDocumentType $type): ?string
    {
        return ($this->documentFor($type)?->file_path ?: null) ?? $this->legacyPath($type);
    }

    private function userCan(string $ability, CooperativeDocument|string|null $subject): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->can($ability, $subject);
    }

    /**
     * @param  array{file_path: string, notes?: ?string}  $data
     */
    private function saveDocument(CooperativeDocumentType $type, array $data): void
    {
        CooperativeDocument::updateOrCreate(
            [
                'cooperative_id' => $this->getOwnerRecord()->getKey(),
                'cooperative_document_type_id' => $type->getKey(),
            ],
            [
                'file_path' => $data['file_path'],
                'notes' => $data['notes'] ?? null,
                'uploaded_by' => Auth::id(),
                'uploaded_at' => now(),
            ],
        );

        $type->unsetRelation('documents');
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
