<?php

namespace App\Filament\Resources\Products\Pages;

use App\Exports\ProductImportTemplateExport;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\Store;
use App\Services\ProductImportService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Impor produk dan stok awal dari Excel: periksa dulu (pratinjau, belum ada yang tersimpan), baru simpan.
 */
class ImportProducts extends Page
{
    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.resources.products.pages.import-products';

    protected static ?string $title = 'Impor Produk dan Stok Awal';

    private const PREVIEW_NEW_ROWS = 100;

    public ?int $storeId = null;

    /** @var array<string, TemporaryUploadedFile>|null */
    public ?array $file = [];

    public ?string $token = null;

    /** @var array<string, mixed>|null */
    public ?array $summary = null;

    /** @var array<int, array<string, mixed>> */
    public array $previewRows = [];

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', Product::class) ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $stores = $this->officialStores();
        $this->storeId = $stores->count() === 1 ? $stores->first()->id : null;
    }

    /** @return Collection<int, Store> */
    public function officialStores()
    {
        return Store::query()
            ->where('cooperative_id', Filament::getTenant()?->getKey())
            ->where('is_official', true)
            ->orderBy('name')
            ->get();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                Select::make('storeId')
                    ->label('Toko resmi tujuan')
                    ->options(fn (): array => $this->officialStores()->pluck('name', 'id')->all())
                    ->placeholder('Pilih toko…')
                    ->native(false)
                    ->markAsRequired(),
                FileUpload::make('file')
                    ->label('Berkas Excel')
                    ->placeholder('Seret berkas ke sini atau <span class="filepond--label-action">pilih berkas</span>')
                    ->acceptedFileTypes([
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->helperText('Format .xlsx atau .xls, maksimal 5 MB.')
                    ->markAsRequired(),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')
                ->label('Unduh Templat')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => Excel::download(new ProductImportTemplateExport, 'Templat_Impor_Produk.xlsx')),
        ];
    }

    public function updatedFile(): void
    {
        $this->reset(['token', 'summary', 'previewRows', 'result']);
        $this->resetValidation();
    }

    public function check(): void
    {
        $this->reset(['token', 'summary', 'previewRows', 'result']);
        $this->resetValidation();

        /** @var TemporaryUploadedFile|null $upload */
        $upload = Arr::first($this->file ?? []);

        Validator::make(['storeId' => $this->storeId, 'file' => $upload], [
            'storeId' => 'required',
            'file' => 'required|file|mimes:xlsx,xls|max:5120',
        ], [
            'storeId.required' => 'Pilih toko resmi tujuan impor.',
            'file.required' => 'Pilih berkas Excel terlebih dahulu.',
            'file.mimes' => 'Berkas harus berformat .xlsx atau .xls.',
            'file.max' => 'Ukuran berkas maksimal 5 MB.',
        ])->validate();

        $store = $this->resolveStore();
        if (! $store) {
            return;
        }

        // Disalin ke berkas lokal: disk unggahan sementara bisa berupa S3.
        $path = sys_get_temp_dir().'/produk-'.Str::uuid().'.'.($upload->getClientOriginalExtension() ?: 'xlsx');

        try {
            file_put_contents($path, $upload->get());
            $analysis = app(ProductImportService::class)->analyze($store, $path);
        } catch (Throwable $e) {
            Notification::make()->title('Berkas tidak bisa dibaca')->body($e->getMessage())->danger()->send();

            return;
        } finally {
            @unlink($path);
        }

        $this->token = (string) Str::uuid();
        Cache::put($this->cacheKey($this->token), [
            'user_id' => Auth::id(),
            'store_id' => $store->id,
            'rows' => $analysis['rows'],
        ], now()->addHour());

        $this->summary = $analysis['summary'];

        // Baris bermasalah dan dilewati tampil semua; baris baru dibatasi agar halaman tetap ringan.
        $rows = collect($analysis['rows']);
        $new = $rows->where('status', ProductImportService::STATUS_NEW);
        $this->summary['hidden_new'] = max(0, $new->count() - self::PREVIEW_NEW_ROWS);
        $this->previewRows = $rows->where('status', ProductImportService::STATUS_ERROR)
            ->concat($rows->where('status', ProductImportService::STATUS_SKIPPED))
            ->concat($new->take(self::PREVIEW_NEW_ROWS))
            ->values()
            ->all();
    }

    public function import(): void
    {
        abort_unless(static::canAccess(), 403);

        $cached = $this->token ? Cache::get($this->cacheKey($this->token)) : null;

        if (! $cached || $cached['user_id'] !== Auth::id()) {
            Notification::make()->title('Pratinjau kedaluwarsa')->body('Periksa berkasnya lagi sebelum menyimpan.')->warning()->send();

            return;
        }

        $store = Store::query()
            ->where('cooperative_id', Filament::getTenant()?->getKey())
            ->where('is_official', true)
            ->find($cached['store_id']);

        if (! $store) {
            return;
        }

        // Token dipakai sekali: menekan tombol dua kali tidak menyimpan dua kali.
        Cache::forget($this->cacheKey($this->token));

        try {
            $this->result = app(ProductImportService::class)->commit($store, $cached['rows'], Auth::user());
        } catch (Throwable $e) {
            Notification::make()->title('Impor gagal')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->reset(['token', 'summary', 'previewRows', 'file']);

        Notification::make()
            ->title('Impor selesai')
            ->body("{$this->result['created']} produk ditambahkan, {$this->result['skipped']} dilewati.")
            ->success()
            ->send();
    }

    private function resolveStore(): ?Store
    {
        $store = $this->storeId ? $this->officialStores()->firstWhere('id', $this->storeId) : null;

        if (! $store) {
            $this->addError('storeId', 'Pilih toko resmi tujuan impor.');
        }

        return $store;
    }

    private function cacheKey(string $token): string
    {
        return 'product-import:'.$token;
    }
}
