<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Suppliers\Pages;

use App\Enums\ConsignmentCountTiming;
use App\Filament\Clusters\Konsinyasi\KonsinyasiCluster;
use App\Filament\Clusters\Konsinyasi\OrdersKonsinyasiMenu;
use App\Filament\Resources\Consignments\Actions\ConsignmentForms;
use App\Filament\Resources\Consignments\Actions\PrintConsignmentAction;
use App\Filament\Resources\Consignments\Actions\ReturnGoodsAction;
use App\Filament\Resources\Consignments\Receipts\ConsignmentReceiptResource;
use App\Filament\Resources\Consignments\Returns\ConsignmentReturnResource;
use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use App\Filament\Resources\Consignments\Suppliers\SupplierResource;
use App\Filament\Support\ConsignmentScreen;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentCountItem;
use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentReturn;
use App\Models\ConsignmentSettlement;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentCountService;
use App\Services\Consignment\ConsignmentProductService;
use App\Services\Consignment\ConsignmentReceivingService;
use App\Services\Consignment\ConsignmentReturnService;
use App\Services\Consignment\ConsignmentSettlementService;
use App\Support\ConcurrentUpdate;
use App\Support\ConsignmentQuantity;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use RuntimeException;

/**
 * Melayani satu penitip dari atas ke bawah: penitipan barang, hitung sisa barang, lalu pembayaran. Tiap langkah disimpan sendiri dan
 * boleh dilewati.
 *
 * Catatan yang dilihat petugas disimpan di properti terkunci. Bila berubah sebelum disimpan, misalnya karena ada
 * penjualan, layanan menolaknya dan petugas melihat angka yang baru.
 */
class ServeConsignor extends Page
{
    use InteractsWithRecord;
    use OrdersKonsinyasiMenu;

    /** Kekurangan yang sebabnya lebih dari satu; jumlahnya diketik per sebab. */
    public const SEVERAL_CAUSES = 'several';

    /** Nama pendek untuk tombol. */
    public const PAYMENT_METHODS = [
        ConsignmentSettlement::METHOD_CASH => 'Tunai',
        ConsignmentSettlement::METHOD_BANK_TRANSFER => 'Transfer',
        ConsignmentSettlement::METHOD_SAVING_DEPOSIT => 'Simpanan Sukarela',
    ];

    /** Sisanya dibuka lewat "Tampilkan … barang lainnya", supaya daftarnya tidak panjang. */
    public const VISIBLE_GOODS = 3;

    protected static string $resource = SupplierResource::class;

    protected string $view = 'filament.consignment.serve-consignor';

    /** @var array<int, string> Sisa di rak seperti diketik, menurut nomor barang. */
    public array $shelf = [];

    /** @var array<int, string> Kunci `ConsignmentCountService::CAUSES`. */
    public array $causes = [];

    /** @var array<int, bool> Toggle "Lebih dari satu penyebab". */
    public array $hasSeveralCauses = [];

    /** @var array<int, array<string, string>> Dipakai hanya bila sebabnya lebih dari satu. */
    public array $causeQuantities = [];

    /** Penitip mengambil uangnya sebelum akhir periode. */
    public bool $early = false;

    /** Penitip meminta semua sisanya, walau periodenya belum berakhir. */
    public bool $returnAll = false;

    public string $paymentMethod = ConsignmentSettlement::METHOD_CASH;

    /** @var array<int, string> Jumlah yang dititipkan seperti diketik, menurut nomor barang. */
    public array $deliveries = [];

    /** @var array<int, string> */
    public array $expiryDates = [];

    /** @var list<int> Nomor barang yang ditaruh di atas: yang baru didaftarkan, lalu isi titipan terakhir. */
    #[Locked]
    public array $leadingGoods = [];

    public bool $showsAllGoods = false;

    /** Jumlahnya terisi dari titipan terakhir. */
    #[Locked]
    public bool $isPrefilled = false;

    /** @var array<int, array{name: string, unit: string, is_weighed: bool, sold: int, expected: int, timing: string, due_on: string|null, can_count_early: bool}> */
    #[Locked]
    public array $sheet = [];

    /** @var array{amount: float, uncounted: float, store_debt: float} */
    #[Locked]
    public array $due = ['amount' => 0.0, 'uncounted' => 0.0, 'store_debt' => 0.0];

    /** @var array<string, string> Penanda per simpanan, supaya tombol yang tertekan dua kali tidak mencatat dua kali. */
    #[Locked]
    public array $keys = [];

    #[Locked]
    public ?string $countResult = null;

    public static function canAccess(array $parameters = []): bool
    {
        return SupplierResource::canViewAny();
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->keys = array_map(fn (): string => (string) Str::uuid(), ['count' => null, 'payment' => null, 'delivery' => null]);
        $this->loadSheet();
        $this->fillDeliveries();
    }

    /** Pesan kesalahan hilang begitu isiannya diperbaiki. */
    public function updated(string $property): void
    {
        if (! str_starts_with($property, 'mountedActions')) {
            $this->resetErrorBag();
        }
    }

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function getSubheading(): string
    {
        return implode(' · ', array_filter([$this->record->kindLabel(), $this->record->phone]));
    }

    public function getBreadcrumb(): string
    {
        return $this->record->name;
    }

    public function getSubNavigation(): array
    {
        return $this->generateNavigationItems(KonsinyasiCluster::getClusteredComponents());
    }

    protected function getHeaderActions(): array
    {
        return [
            ReturnGoodsAction::make(supplier: fn (): Supplier => $this->record)
                ->color('gray')
                ->hidden(fn (): bool => max([0, ...array_column($this->sheet, 'expected')]) === 0)
                ->after(fn () => $this->loadSheet()),
            SupplierResource::editAction()
                ->label('Ubah data')
                ->color('gray')
                ->after(fn () => $this->record->refresh()),
            Action::make('back')
                ->label('Kembali')
                ->color('gray')
                ->url(SupplierResource::getUrl()),
        ];
    }

    /** Tutup pesan berhasil. Yang tersimpan diingat selama sesi login; simpanan berikutnya menampilkan pesan baru. */
    public function dismissMessage(string $step, ?int $id = null): void
    {
        if ($step === 'count') {
            $this->countResult = null;
        } elseif (in_array($step, ['payment', 'delivery'], true)) {
            session()->put($this->dismissedKey($step), $id);
        }
    }

    private function isDismissed(string $step, ?Model $saved): bool
    {
        return $saved !== null && session($this->dismissedKey($step)) === $saved->getKey();
    }

    private function dismissedKey(string $step): string
    {
        return "consignment_dismissed.{$step}.{$this->record->id}";
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $settlement = $this->settlements()->whereDateFrom('paid_at', today())->latest('id')->first();
        $receipt = $this->receipts()->whereDateFrom('received_at', today())->latest('id')->first();

        return [
            'canCount' => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RECEIVE),
            'canReturn' => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RETURN),
            'canPay' => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_SETTLE),
            'countRows' => $this->countRows(),
            'hasDueGoods' => $this->hasDueGoods(),
            'returns' => $this->waitingReturns(),
            'methods' => $this->paymentMethods(),
            'settlement' => $settlement,
            'isPaymentMessageShown' => $settlement && ! $this->isDismissed('payment', $settlement),
            'goods' => $this->goods(),
            'receipt' => $receipt,
            'isDeliveryMessageShown' => $receipt && ! $this->isDismissed('delivery', $receipt),
        ];
    }

    // ---- 2. Hitung sisa barang

    public function saveCount(): void
    {
        $this->resetErrorBag();
        $items = [];

        foreach ($this->countRows() as $id => $row) {
            if ($row['is_blocked'] || (! $row['is_required'] && $row['is_blank'])) {
                continue;
            }

            if ($row['is_blank']) {
                $this->reject("Sisa {$row['name']} belum diisi.", "shelf.{$id}");

                return;
            }

            if ($row['shelf'] === null) {
                $this->reject("Jumlah sisa {$row['name']} belum benar. Mohon periksa kembali.", "shelf.{$id}");

                return;
            }

            if ($row['missing'] > 0 && $row['cause'] === null) {
                $this->reject("Pilih penyebab {$row['name']} berkurang.", "causes.{$id}");

                return;
            }

            $items[$row['reason']][] = [
                'product_id' => $id,
                'expected' => $row['expected'],
                'shelf' => $this->shelf[$id],
                ...$this->explain($id, $row),
            ];
        }

        if ($items === []) {
            $this->reject('Isi jumlah sisa barang terlebih dahulu.', 'count');

            return;
        }

        try {
            $counts = app(ConsignmentCountService::class)->recordByReason($this->record, $items, ConsignmentScreen::user(), idempotencyKey: $this->keys['count']);
        } catch (RuntimeException $e) {
            $this->loadSheet();
            $this->reject(ConcurrentUpdate::messageFor($e), 'count');

            return;
        }

        $this->countResult = $this->describe($counts);
        $this->keys['count'] = (string) Str::uuid();
        $this->reset('sheet', 'shelf', 'causes', 'hasSeveralCauses', 'causeQuantities', 'early', 'returnAll');
        $this->loadSheet();
    }

    /** @param  Collection<int, ConsignmentCount>  $counts */
    private function describe(Collection $counts): string
    {
        $items = $counts->flatMap(fn (ConsignmentCount $count): Collection => $count->items);
        $hasReturns = $items->sum('returned_quantity') > 0;
        $staysOnSale = $items->contains(fn (ConsignmentCountItem $item): bool => $item->shelf_quantity > $item->returned_quantity);
        $compensation = (float) $items->sum('compensation_amount');

        return implode(' ', array_filter([
            'Hasil hitungan tersimpan.',
            match (true) {
                $hasReturns && $staysOnSale => 'Sisa barang yang periodenya berakhir dicatat sebagai retur, sisa lainnya tetap dijual.',
                $hasReturns => 'Sisa barang dicatat sebagai retur.',
                $staysOnSale => 'Sisa barang tetap dijual.',
                default => null,
            },
            $compensation > 0 ? 'Ganti rugi '.ConsignmentScreen::money($compensation).' ditambahkan ke pembayaran.' : null,
        ]));
    }

    /**
     * Barang di langkah hitung sisa beserta kekurangannya menurut angka yang diketik. Yang belum waktunya hanya tampil bila
     * penitip mau mengambil uangnya sekarang.
     *
     * @return array<int, array<string, mixed>>
     */
    private function countRows(): array
    {
        $rows = [];

        foreach ($this->sheet as $id => $row) {
            $timing = ConsignmentCountTiming::from($row['timing']);

            if ($timing === ConsignmentCountTiming::Later && ! $this->early) {
                continue;
            }

            // Akhir periode mengembalikan semua sisanya; uang yang diambil lebih awal tidak.
            $isPayout = $this->early && ! $this->returnAll && $timing !== ConsignmentCountTiming::Due;
            $typed = trim((string) ($this->shelf[$id] ?? ''));
            $shelf = ConsignmentQuantity::parse($row['is_weighed'], $typed);
            $missing = $shelf === null ? 0 : $row['expected'] - $shelf;
            $cause = $this->causes[$id] ?? '';

            $rows[$id] = [
                ...$row,
                'timing' => $timing,
                'reason' => $isPayout ? ConsignmentCount::REASON_PAYOUT : ConsignmentCount::REASON_PERIOD_END,
                'is_required' => $timing === ConsignmentCountTiming::Due || ($this->early && $this->returnAll),
                'is_blocked' => $isPayout && ! $row['can_count_early'],
                'is_blank' => $typed === '',
                'shelf' => $shelf,
                'missing' => $missing,
                'cause' => match (true) {
                    $missing > 1 && ($this->hasSeveralCauses[$id] ?? false) => self::SEVERAL_CAUSES,
                    array_key_exists($cause, ConsignmentCountService::CAUSES) => $cause,
                    default => null,
                },
                'goods' => new Product(['unit' => $row['unit'], 'is_weighed' => $row['is_weighed']]),
            ];
        }

        return $rows;
    }

    /**
     * Jumlah per sebab untuk layanan hitung.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function explain(int $productId, array $row): array
    {
        return match (true) {
            $row['missing'] <= 0 => [],
            $row['cause'] === self::SEVERAL_CAUSES => array_intersect_key($this->causeQuantities[$productId] ?? [], ConsignmentCountService::CAUSES),
            default => [$row['cause'] => ConsignmentQuantity::toPriceUnits($row['goods'], $row['missing'])],
        };
    }

    private function hasDueGoods(): bool
    {
        return in_array(ConsignmentCountTiming::Due->value, array_column($this->sheet, 'timing'), true);
    }

    /** Ambil catatan terbaru. Ketikan untuk barang yang catatannya berubah dikosongkan, supaya dihitung lagi. */
    private function loadSheet(): void
    {
        $previous = $this->sheet;
        $this->sheet = [];

        foreach (app(ConsignmentCountService::class)->sheet($this->record) as $row) {
            $product = $row['product'];
            $this->sheet[$product->id] = [
                'name' => $product->name,
                'unit' => ConsignmentQuantity::unitLabel($product),
                'is_weighed' => (bool) $product->is_weighed,
                'sold' => $row['sold'],
                'expected' => $row['expected'],
                'timing' => $row['timing']->value,
                'due_on' => $row['due_on']?->toDateString(),
                'can_count_early' => $row['can_count_early'],
            ];

            if (($previous[$product->id]['expected'] ?? null) !== $row['expected']) {
                // Yang sudah habis tidak perlu diketik lagi.
                $this->shelf[$product->id] = $row['expected'] === 0 ? '0' : '';
                $this->causes[$product->id] = '';
                $this->hasSeveralCauses[$product->id] = false;
                $this->causeQuantities[$product->id] = array_fill_keys(array_keys(ConsignmentCountService::CAUSES), '');
            }
        }

        $this->due = array_intersect_key(app(ConsignmentSettlementService::class)->preview($this->record), $this->due);
    }

    // ---- Retur yang belum diambil

    public function markPickedUpAction(): Action
    {
        return $this->returnStep(ConsignmentReturnResource::markPickedUpAction());
    }

    public function markNotifiedAction(): Action
    {
        return $this->returnStep(ConsignmentReturnResource::markNotifiedAction());
    }

    public function discardAction(): Action
    {
        return $this->returnStep(ConsignmentReturnResource::discardAction());
    }

    public function markAllPickedUpAction(): Action
    {
        return Action::make('markAllPickedUp')
            ->label('Semua barang sudah diambil')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RETURN))
            ->requiresConfirmation()
            ->modalDescription('Semua barang retur ini sudah diambil oleh penitip.')
            ->action(function (): void {
                foreach ($this->waitingReturns() as $return) {
                    ConsignmentScreen::attempt('Status belum diubah', fn () => app(ConsignmentReturnService::class)->markPickedUp($return, ConsignmentScreen::user()));
                }

                ConsignmentScreen::success('Semua barang retur sudah diambil');
            });
    }

    private function returnStep(Action $action): Action
    {
        return $action
            ->record(fn (array $arguments): ConsignmentReturn => $this->returns()->findOrFail($arguments['return'] ?? 0));
    }

    /** @return Collection<int, ConsignmentReturn> */
    private function waitingReturns(): Collection
    {
        return $this->returns()->where('status', ConsignmentReturn::STATUS_WAITING)->oldest('id')->get();
    }

    /** @return Builder<ConsignmentReturn> */
    private function returns(): Builder
    {
        return ConsignmentReturn::query()->with('product')->where('supplier_id', $this->record->id);
    }

    // ---- 3. Pembayaran

    /** Periksa dulu, baru buka jendela konfirmasinya. */
    public function askPayment(): void
    {
        $this->resetErrorBag();

        if ($this->due['amount'] > 0) {
            $this->openWindow('pay');

            return;
        }

        $this->reject($this->due['uncounted'] > 0 ? 'Hitung sisa barang terlebih dahulu sebelum membayar.' : 'Tidak ada yang perlu dibayar.', 'payment');
    }

    public function payAction(): Action
    {
        return Action::make('pay')
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_SETTLE))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedBanknotes)
            ->modalHeading(fn (): string => 'Bayar '.ConsignmentScreen::money($this->due['amount']).'?')
            ->modalDescription(fn (): string => $this->record->name.', '.match ($this->paymentMethod) {
                ConsignmentSettlement::METHOD_CASH => 'tunai dari kas bendahara.',
                ConsignmentSettlement::METHOD_BANK_TRANSFER => 'melalui transfer bank.',
                default => 'disetor ke Simpanan Sukarela.',
            }.($this->waitingReturns()->isNotEmpty() ? ' Barang retur ikut dicatat sudah diambil.' : ''))
            ->modalSubmitActionLabel('Ya, bayar')
            ->modalCancelActionLabel('Batal')
            ->modalAutofocus(fn (): bool => $this->paymentMethod === ConsignmentSettlement::METHOD_BANK_TRANSFER)
            ->schema([
                TextInput::make('reference')
                    ->label('Nomor bukti transfer')
                    ->maxLength(100)
                    ->required()
                    ->visible(fn (): bool => $this->paymentMethod === ConsignmentSettlement::METHOD_BANK_TRANSFER),
                TextInput::make('representative_name')
                    ->label('Diambil oleh')
                    ->maxLength(150)
                    ->helperText('Diisi jika diwakili oleh orang lain.')
                    ->visible(fn (): bool => $this->paymentMethod === ConsignmentSettlement::METHOD_CASH),
            ])
            ->action(function (array $data): void {
                try {
                    $settlement = app(ConsignmentSettlementService::class)->pay(
                        $this->record,
                        $this->paymentMethod,
                        (float) $this->due['amount'],
                        ConsignmentScreen::user(),
                        $data,
                        $this->keys['payment'],
                    );
                } catch (RuntimeException $e) {
                    // Jumlah di layar ikut diperbarui, jadi bendahara bisa memeriksanya lalu menekan Bayar lagi.
                    $this->loadSheet();
                    $this->reject(ConcurrentUpdate::messageFor($e), 'payment');

                    return;
                }

                $this->keys['payment'] = (string) Str::uuid();
                $this->loadSheet();
                $this->replaceMountedAction('printSettlement', ['settlement' => $settlement->id]);
                $this->forceRender();
            });
    }

    public function paymentDetailsAction(): Action
    {
        return Action::make('paymentDetails')
            ->label('Lihat rincian')
            ->link()
            ->modalHeading('Rincian pembayaran')
            ->modalWidth('2xl')
            ->modalContent(fn () => view('filament.consignment.settlement-summary', ['due' => app(ConsignmentSettlementService::class)->preview($this->record)]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    public function printSettlementAction(): Action
    {
        return PrintConsignmentAction::make('printSettlement', 'Cetak bukti bayar', fn (array $arguments): array => ConsignmentSettlementResource::documents(
            $this->settlements()->findOrFail($arguments['settlement'] ?? 0),
        ))->modalDescription('Pembayaran sudah tersimpan.');
    }

    /** @return Builder<ConsignmentSettlement> */
    private function settlements(): Builder
    {
        return ConsignmentSettlement::query()->paid()->where('supplier_id', $this->record->id);
    }

    /**
     * Simpanan Sukarela hanya untuk penitip yang juga anggota.
     *
     * @return array<string, string>
     */
    private function paymentMethods(): array
    {
        return $this->record->isMember()
            ? self::PAYMENT_METHODS
            : array_diff_key(self::PAYMENT_METHODS, [ConsignmentSettlement::METHOD_SAVING_DEPOSIT => true]);
    }

    // ---- 1. Penitipan barang

    public function saveDelivery(): void
    {
        $this->resetErrorBag();
        $lines = [];

        foreach ($this->goods() as $position => $product) {
            $typed = trim((string) ($this->deliveries[$product->id] ?? ''));
            $quantity = ConsignmentQuantity::fromInput($product, $typed === '' ? 0 : $typed);

            if ($quantity === null) {
                $this->showsAllGoods = $this->showsAllGoods || $position >= self::VISIBLE_GOODS;
                $this->reject("Jumlah {$product->name} belum benar.", "deliveries.{$product->id}");

                return;
            }

            if ($quantity === 0) {
                continue;
            }

            $expiresOn = $this->expiryDates[$product->id] ?? null;

            if (blank($expiresOn) && $product->consignment_category->requiresExpiryDate()) {
                $this->showsAllGoods = $this->showsAllGoods || $position >= self::VISIBLE_GOODS;
                $this->reject("Isi tanggal kedaluwarsa {$product->name}.", "expiryDates.{$product->id}");

                return;
            }

            $lines[] = ['product_id' => $product->id, 'quantity' => $typed, 'expires_on' => $expiresOn];
        }

        if ($lines === []) {
            $this->reject('Isi jumlah barang yang dititipkan.', 'delivery');

            return;
        }

        try {
            $receipt = app(ConsignmentReceivingService::class)->receive($this->record, $lines, ConsignmentScreen::user(), idempotencyKey: $this->keys['delivery']);
        } catch (RuntimeException $e) {
            $this->reject(ConcurrentUpdate::messageFor($e), 'delivery');

            return;
        }

        $this->keys['delivery'] = (string) Str::uuid();
        $this->fillDeliveries();
        $this->loadSheet();
        $this->openWindow('printReceipt', ['receipt' => $receipt->id]);
    }

    public function registerGoodsAction(): Action
    {
        return Action::make('registerGoods')
            ->label('Daftarkan barang baru')
            ->icon(Heroicon::OutlinedPlus)
            ->color('gray')
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Simpan barang')
            ->modalCancelActionLabel('Batal')
            ->schema([
                Section::make('Barang')->compact()->schema(ConsignmentForms::details()),
                Section::make('Harga')->compact()->schema(ConsignmentForms::prices()),
            ])
            ->action(function (array $data): void {
                $product = ConsignmentScreen::attempt('Barang belum disimpan', fn () => app(ConsignmentProductService::class)->register($this->record, $data, $data, ConsignmentScreen::user()));
                $this->prepareDelivery($product, '');
                array_unshift($this->leadingGoods, $product->id);
                ConsignmentScreen::success("{$product->name} didaftarkan", 'Selanjutnya, isi jumlah barang yang dititipkan.');
            });
    }

    public function printReceiptAction(): Action
    {
        return PrintConsignmentAction::make('printReceipt', 'Cetak nota dan label', fn (array $arguments): array => ConsignmentReceiptResource::documents(
            $this->receipts()->findOrFail($arguments['receipt'] ?? 0),
        ))->modalDescription('Penitipan barang sudah tersimpan.');
    }

    /** Jumlahnya dari titipan terakhir. Dikosongkan bila hari ini sudah menitipkan, supaya tidak tercatat dua kali. */
    private function fillDeliveries(): void
    {
        $last = $this->receipts()->with('items')->latest('id')->first();
        $quantities = $last === null || $last->received_at->isToday() ? collect() : $last->items->groupBy('product_id')->map->sum('quantity');
        $this->isPrefilled = false;
        $this->showsAllGoods = false;
        $this->leadingGoods = $last?->items->pluck('product_id')->unique()->values()->all() ?? [];

        foreach ($this->goods() as $product) {
            $quantity = (int) $quantities->get($product->id);
            $this->isPrefilled = $this->isPrefilled || $quantity > 0;
            $this->prepareDelivery($product, $quantity > 0 ? ConsignmentQuantity::number($product, $quantity) : '');
        }
    }

    /** Makanan basah biasanya habis hari itu juga; tanggal barang lain dibaca dari kemasannya. */
    private function prepareDelivery(Product $product, string $quantity): void
    {
        $this->deliveries[$product->id] = $quantity;
        $this->expiryDates[$product->id] = $product->consignment_category->isCountedDaily() ? today()->toDateString() : '';
    }

    /** @return Builder<ConsignmentReceipt> */
    private function receipts(): Builder
    {
        return ConsignmentReceipt::query()->active()->where('supplier_id', $this->record->id);
    }

    /** @return Collection<int, Product> Yang biasa dititipkan lebih dahulu, lalu menurut nama. */
    private function goods(): Collection
    {
        $order = array_flip($this->leadingGoods);

        return $this->record->consignedProducts()->where('is_active', true)->orderBy('name')->get()
            ->sortBy(fn (Product $product): int => $order[$product->id] ?? PHP_INT_MAX)
            ->values();
    }

    /**
     * Buka jendela dan perbarui juga halaman di belakangnya; Filament biasanya hanya memperbarui jendelanya.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function openWindow(string $action, array $arguments = []): void
    {
        $this->mountAction($action, $arguments);
        $this->forceRender();
    }

    /** Pesan di atas tombol; isian yang salah disorot dan langsung bisa diperbaiki. */
    private function reject(string $message, string $field): void
    {
        $this->addError($field, $message);
        // Ditunda sebentar: isian yang tadinya tersembunyi baru bisa dipilih setelah daftarnya terbuka.
        $this->js("setTimeout(() => document.getElementById('{$field}')?.focus(), 200)");
    }
}
