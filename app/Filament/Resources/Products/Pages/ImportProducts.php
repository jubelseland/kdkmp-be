<?php

namespace App\Filament\Resources\Products\Pages;

use App\Exports\ProductImportTemplateExport;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Models\Store;
use App\Services\ProductImportService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Impor produk dan stok awal dari Excel: periksa dulu (pratinjau, belum ada yang tersimpan), baru simpan.
 */
class ImportProducts extends Page
{
    use WithFileUploads;

    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.resources.products.pages.import-products';

    protected static ?string $title = 'Impor Produk dan Stok Awal';

    private const PREVIEW_NEW_ROWS = 100;

    public ?int $storeId = null;

    public $file = null;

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
    }

    public function check(): void
    {
        $this->reset(['token', 'summary', 'previewRows', 'result']);

        $this->validate([
            'storeId' => 'required',
            'file' => 'required|file|mimes:xlsx,xls|max:5120',
        ], [
            'storeId.required' => 'Pilih toko resmi tujuan impor.',
            'file.required' => 'Pilih berkas Excel terlebih dahulu.',
            'file.mimes' => 'Berkas harus berformat .xlsx atau .xls.',
            'file.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        $store = $this->resolveStore();
        if (! $store) {
            return;
        }

        /** @var TemporaryUploadedFile $upload */
        $upload = $this->file;

        try {
            $analysis = app(ProductImportService::class)->analyze($store, $upload->getRealPath());
        } catch (Throwable $e) {
            Notification::make()->title('Berkas tidak bisa dibaca')->body($e->getMessage())->danger()->send();

            return;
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
