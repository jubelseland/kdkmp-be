<?php

namespace App\Livewire;

use App\Enums\PaymentMode;
use App\Exceptions\PaymentPinException;
use App\Exceptions\SavingOperationException;
use App\Filament\Pages\Pos as PosPage;
use App\Filament\Resources\MemberReceivables\Actions\ReceivePaymentAction;
use App\Filament\Resources\Products\ProductResource;
use App\Helpers\NumberGenerator;
use App\Livewire\Concerns\SellsConsignedGoods;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\PosShift;
use App\Models\PosTransaction;
use App\Models\PosTransactionDetail;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\SavingAccount;
use App\Models\Store;
use App\Models\User;
use App\Services\AutoJournalService;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentSaleService;
use App\Services\MemberCreditService;
use App\Services\MemberPaymentPinService;
use App\Services\PosReceiptPayloadBuilder;
use App\Services\PosShiftReportBuilder;
use App\Services\PosShiftService;
use App\Services\ProductFifoStockService;
use App\Services\SavingBalancePaymentService;
use App\Services\SavingBalanceUsageService;
use App\Support\ConcurrentUpdate;
use App\Support\MediaUrl;
use App\Support\SafePermission;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\WithPagination;

class Pos extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use SellsConsignedGoods;
    use WithPagination;

    /** Jumlah anggota yang ditampilkan per pencarian di pemilih pembeli. */
    public const MEMBER_SEARCH_LIMIT = 20;

    public int|string $perPage = 10;

    /** @var array<int, array{id: int|null, name: string}> Array biasa agar tidak di-query ulang tiap request. */
    public array $categories = [];

    public $selectedCategory;

    public $search = '';

    /** Tautan ke daftar produk untuk keadaan kosong; diisi saat halaman dibuka. */
    public ?string $productsUrl = null;

    public $name = 'Umum';

    public $member_id = null;

    /** @var array{id: int, name: string, number: string, phone: string}|null Anggota terpilih; daftar anggota dicari di server. */
    #[Locked]
    public ?array $selectedMember = null;

    public $payment_method_id;

    /** @var array<int, array{id: int, name: string, is_cash: bool, is_credit: bool, qr_url: string|null, merchant_name: string|null}> */
    public array $payment_methods = [];

    /** Metode terpilih adalah belanja kredit anggota (bayar belakangan). */
    public bool $is_credit = false;

    /** Metode terpilih adalah saldo simpanan anggota: dipotong dari satu rekening dan memerlukan PIN anggota. */
    public bool $is_saving_balance = false;

    /** Rekening simpanan yang dipotong; kosong berarti otomatis bila hanya satu rekening yang menutup total. */
    public ?int $saving_account_id = null;

    /**
     * Rekening simpanan anggota terpilih yang bisa membayar dan status PIN-nya; null untuk pembeli umum. PIN sendiri
     * tidak pernah disimpan di komponen: dikirim sekali lewat checkout().
     *
     * @var array{has_pin: bool, is_locked: bool, accounts: list<array{id: int, name: string, usable: float}>}|null
     */
    #[Locked]
    public ?array $savingBalance = null;

    /**
     * Limit kredit anggota terpilih; null untuk pembeli umum.
     *
     * @var array{limit: float, used: float, available: float, next_due_date: string|null, has_overdue: bool, eligible: bool, reason: string|null}|null
     */
    #[Locked]
    public ?array $memberCredit = null;

    /** Alasan persetujuan pengurus bila belanja kredit melewati sisa limit. */
    public string $credit_override_reason = '';

    /** Kasir boleh menjual kredit dan/atau menyetujui lewat limit; dihitung sekali saat halaman dibuka. */
    #[Locked]
    public bool $canSellOnCredit = false;

    #[Locked]
    public bool $canApproveOverLimit = false;

    /** Dikunci: isi keranjang (termasuk harga) hanya boleh diubah lewat method di server. */
    #[Locked]
    public $order_items = [];

    /** Subtotal keranjang (sebelum diskon). */
    public $total_price = 0;

    /** Input diskon: persen (0–100) dan/atau nominal Rp (format ribuan pakai titik). */
    public string $discount_percent_input = '';

    public string $discount_amount_input = '';

    /** Total setelah diskon — dipakai untuk bayar, validasi, dan jurnal. */
    public float $grand_total = 0;

    public float $applied_discount_amount = 0;

    public ?float $applied_discount_percentage = null;

    public $cash_received = '';

    public $change = 0;

    public $showConfirmationModal = false;

    public $showCheckoutModal = false;

    public $orderToPrint = null;

    public $is_cash = true;

    public ?int $pendingUnitProductId = null;

    /**
     * Shift kasir yang sedang terbuka. Tanpa shift, layar kasir menampilkan form buka shift.
     *
     * @var array{id: int, opened_at: string, opening_cash: float}|null
     */
    #[Locked]
    public ?array $activeShift = null;

    /** Modal awal di laci saat buka shift (format ribuan pakai titik). */
    public string $opening_cash_input = '';

    public string $opening_note = '';

    /** Shift yang baru ditutup; layar menampilkan rekapnya sampai kasir menekan Selesai. */
    #[Locked]
    public ?int $closedShiftId = null;

    public function mount()
    {
        $user = Auth::user();
        if (! $user instanceof User || ! $user->cooperative_id) {
            Notification::make()
                ->title('Akses ditolak')
                ->body('Akun Anda belum terhubung dengan koperasi. Hubungi admin untuk menghubungkan akun Anda.')
                ->danger()
                ->send();
            abort(403, 'Akun belum terhubung dengan koperasi');
        }

        $this->assertCanOperatePos($user);

        $this->refreshActiveShift();
        $this->consignmentEnabled = app(ConsignmentAccess::class)->enabledFor((int) $user->cooperative_id);

        $this->productsUrl = $this->resolveProductsUrl();

        // Mengambil data kategori dan menambahkan data 'Semua' sebagai pilihan pertama
        $this->categories = [
            ['id' => null, 'name' => 'Semua'],
            ...ProductCategory::query()
                ->where('cooperative_id', $user->cooperative_id)
                ->get(['id', 'name'])
                ->map(fn (ProductCategory $category): array => ['id' => $category->id, 'name' => $category->name])
                ->all(),
        ];

        // Jika session 'orderItems' ada, maka ambil data nya dan simpan ke dalam property $order_items
        if (session()->has('orderItems')) {
            $this->order_items = $this->normalizeOrderItemsFromSession(session('orderItems'));
        }

        if (session()->has('pos_discount_percent_input')) {
            $this->discount_percent_input = (string) session('pos_discount_percent_input', '');
        }
        if (session()->has('pos_discount_amount_input')) {
            $this->discount_amount_input = (string) session('pos_discount_amount_input', '');
        }

        if (session()->has('pos_member_id')) {
            $member = $this->findActiveMember((int) session('pos_member_id'));
            if ($member) {
                $this->member_id = $member->id;
                $this->name = $member->full_name;
                $this->selectedMember = $this->memberOption($member);
            } else {
                session()->forget('pos_member_id');
            }
        }

        $this->syncCartPricesToMemberContext();
        $this->calculateTotal();

        $this->canSellOnCredit = SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_SELL]);
        $this->canApproveOverLimit = SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_APPROVE_OVER_LIMIT]);
        $this->refreshMemberCredit();

        $this->payment_methods = $this->availablePaymentMethodsQuery()
            ->get()
            ->reject(fn (PaymentMethod $method): bool => $method->isMemberCredit() && ! $this->canSellOnCredit)
            ->reject(fn (PaymentMethod $method): bool => $method->isSavingBalance() && ! $method->isAvailableFor('pos'))
            ->map(fn (PaymentMethod $method): array => [
                'id' => $method->id,
                'name' => $method->name,
                'is_cash' => $this->isCashMethod($method),
                'is_credit' => $method->isMemberCredit(),
                'is_saving_balance' => $method->isSavingBalance(),
                'qr_url' => $method->type === 'qris' ? MediaUrl::fromKey($method->account_details['qr_image'] ?? null) : null,
                'merchant_name' => $method->type === 'qris' ? ($method->account_details['merchant_name'] ?? null) : null,
            ])
            ->values()
            ->all();

        $this->payment_method_id = $this->defaultPaymentMethodId();
        $this->refreshSavingBalance();
    }

    /**
     * Metode bayar yang ditampilkan: kredit anggota hanya untuk anggota aktif yang memenuhi syarat.
     *
     * @return array<int, array{id: int, name: string, is_cash: bool, is_credit: bool, qr_url: string|null, merchant_name: string|null}>
     */
    public function visiblePaymentMethods(): array
    {
        return collect($this->payment_methods)
            ->reject(fn (array $method): bool => $method['is_credit'] && ! ($this->memberCredit['eligible'] ?? false))
            ->reject(fn (array $method): bool => ($method['is_saving_balance'] ?? false) && ($this->savingBalance['accounts'] ?? []) === [])
            ->values()
            ->all();
    }

    /** Muat ulang limit, terpakai, dan sisa kredit anggota terpilih. */
    protected function refreshMemberCredit(): void
    {
        $member = $this->member_id ? Member::query()->find((int) $this->member_id) : null;

        $this->memberCredit = $member ? app(MemberCreditService::class)->summary($member) : null;

        // Anggota diganti atau tidak lagi memenuhi syarat: metode kredit tidak boleh tetap terpilih.
        if ($this->is_credit && ! ($this->memberCredit['eligible'] ?? false)) {
            $this->payment_method_id = $this->defaultPaymentMethodId();
            $this->is_credit = false;
            $this->is_cash = true;
            $this->credit_override_reason = '';
        }
    }

    /**
     * Muat rekening simpanan anggota terpilih yang bisa dipakai membayar, beserta status PIN-nya. Tanpa anggota atau
     * tanpa rekening, metode saldo simpanan disembunyikan dan tidak boleh tetap terpilih.
     */
    protected function refreshSavingBalance(): void
    {
        $cooperativeId = Auth::user()?->cooperative_id;
        $savingMethod = collect($this->payment_methods)->firstWhere('is_saving_balance', true);
        $paymentMethod = $savingMethod ? $this->availablePaymentMethodsQuery()->find($savingMethod['id']) : null;
        $member = $this->member_id
            ? Member::query()->where('cooperative_id', $cooperativeId)->where('membership_status', 'active')->find((int) $this->member_id)
            : null;

        if (! $member || ! $paymentMethod) {
            $this->savingBalance = null;
        } else {
            $this->savingBalance = [
                'has_pin' => $member->payment_pin !== null,
                'is_locked' => $member->payment_pin !== null && $member->payment_pin_locked_until?->isFuture() === true,
                'accounts' => app(SavingBalanceUsageService::class)->usableAccounts($member, $paymentMethod)
                    ->map(fn (SavingAccount $account): array => [
                        'id' => (int) $account->id,
                        'name' => (string) ($account->savingType?->name ?? 'Simpanan'),
                        'usable' => (float) $account->usable_amount,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        $accountIds = array_column($this->savingBalance['accounts'] ?? [], 'id');

        if ($this->saving_account_id !== null && ! in_array($this->saving_account_id, $accountIds, true)) {
            $this->saving_account_id = null;
        }

        // Anggota diganti atau tidak punya rekening yang bisa dipakai: metode ini tidak boleh tetap terpilih.
        if ($this->is_saving_balance && $accountIds === []) {
            $this->payment_method_id = $this->defaultPaymentMethodId();
            $this->is_saving_balance = false;
            $this->is_cash = true;
        }
    }

    /** Muat ulang shift terbuka milik kasir dari database. */
    protected function refreshActiveShift(): ?PosShift
    {
        $user = Auth::user();
        $shift = $user instanceof User ? app(PosShiftService::class)->currentShift($user) : null;

        $this->activeShift = $shift ? [
            'id' => (int) $shift->id,
            'opened_at' => $shift->opened_at->format('d/m/Y H:i'),
            'opening_cash' => (float) $shift->opening_cash,
        ] : null;

        return $shift;
    }

    /** Buka shift dengan modal awal yang diisi kasir. */
    public function openShift(): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->assertCanOperatePos($user);

        $this->validate([
            'opening_cash_input' => ['nullable', 'string', 'max:20'],
            'opening_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            app(PosShiftService::class)->open(
                $user,
                $this->parseIdRupiahInput($this->opening_cash_input),
                $this->opening_note,
            );
        } catch (\RuntimeException $e) {
            // Shift mungkin sudah dibuka dari tab lain; tampilkan keadaan terbaru.
            $this->refreshActiveShift();

            Notification::make()
                ->title('Shift tidak bisa dibuka')
                ->body($e->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->refreshActiveShift();
        $this->opening_cash_input = '';
        $this->opening_note = '';

        Notification::make()
            ->title('Shift dibuka')
            ->body('Modal awal Rp '.$this->formatNumber($this->activeShift['opening_cash'] ?? 0).'.')
            ->success()
            ->send();
    }

    /** Shift milik kasir yang sedang login (shift kasir lain tidak boleh dibuka atau dicetak dari sini). */
    protected function findOwnShift(int $shiftId): ?PosShift
    {
        $user = Auth::user();

        return PosShift::query()
            ->where('cooperative_id', $user?->cooperative_id)
            ->where('cashier_id', $user?->id)
            ->find($shiftId);
    }

    /**
     * Tombol Tutup kasir: tampilkan rekap shift, kasir mengisi uang yang dihitung di laci.
     */
    public function closeShiftAction(): Action
    {
        return Action::make('closeShift')
            ->label('Tutup kasir')
            ->icon(Heroicon::LockClosed)
            ->color('gray')
            ->link()
            ->disabled(fn (): bool => $this->order_items !== [])
            ->tooltip(fn (): ?string => $this->order_items !== []
                ? 'Selesaikan atau kosongkan keranjang sebelum tutup kasir.'
                : null)
            ->modalHeading('Tutup kasir')
            ->modalIcon(Heroicon::OutlinedLockClosed)
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Tutup shift')
            ->modalCancelActionLabel('Batal')
            ->modalContent(function () {
                $shift = $this->refreshActiveShift();

                return view('filament.pos.close-shift-summary', [
                    'summary' => $shift ? app(PosShiftService::class)->summarize($shift) : null,
                ]);
            })
            ->schema([
                TextInput::make('counted_cash')
                    ->label('Uang tunai di laci (hasil hitung)')
                    ->prefix('Rp')
                    ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                    ->numeric()
                    ->minValue(0)
                    ->required()
                    ->live(onBlur: true)
                    ->helperText(function (Get $get): ?string {
                        $difference = $this->closingCashDifference($get('counted_cash'));

                        return match (true) {
                            $difference === null => 'Hitung semua uang tunai di laci, termasuk modal awal.',
                            $difference === 0.0 => 'Uang di laci sesuai.',
                            $difference < 0 => 'Kurang Rp '.$this->formatNumber(abs($difference)).' dari seharusnya.',
                            default => 'Lebih Rp '.$this->formatNumber($difference).' dari seharusnya.',
                        };
                    }),
                Textarea::make('closing_note')
                    ->label('Catatan')
                    ->rows(3)
                    ->maxLength(1000)
                    ->required(fn (Get $get): bool => ! in_array($this->closingCashDifference($get('counted_cash')), [null, 0.0], true))
                    ->helperText('Wajib diisi bila ada selisih kas.'),
            ])
            ->action(function (array $data, Action $action): void {
                $user = Auth::user();
                if (! $user instanceof User) {
                    abort(403);
                }

                $this->assertCanOperatePos($user);

                $shift = $this->refreshActiveShift();

                if (! $shift) {
                    Notification::make()
                        ->title('Shift sudah ditutup')
                        ->body('Shift ini sudah ditutup dari tab atau perangkat lain.')
                        ->warning()
                        ->send();

                    return;
                }

                if ($this->order_items !== []) {
                    Notification::make()
                        ->title('Keranjang belum kosong')
                        ->body('Selesaikan atau kosongkan keranjang sebelum tutup kasir.')
                        ->danger()
                        ->send();

                    $action->halt();
                }

                try {
                    app(PosShiftService::class)->close(
                        $shift,
                        $user,
                        (float) $data['counted_cash'],
                        $data['closing_note'] ?? null,
                    );
                } catch (\RuntimeException $e) {
                    Notification::make()
                        ->title('Shift tidak bisa ditutup')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    $action->halt();
                }

                $this->closedShiftId = $shift->id;
                $this->refreshActiveShift();

                Notification::make()
                    ->title('Shift ditutup')
                    ->success()
                    ->send();
            });
    }

    /**
     * Pelunasan kredit anggota di kasir: tunai masuk laci shift ini, lalu bukti dicetak ke printer Bluetooth.
     * Anggota yang sedang dipilih di keranjang langsung terisi.
     */
    public function receiveCreditPaymentAction(): Action
    {
        return ReceivePaymentAction::make('receiveCreditPayment', $this->member_id ? (int) $this->member_id : null)
            ->label('Pelunasan kredit')
            ->color('gray')
            ->link()
            ->after(fn () => $this->refreshMemberCredit());
    }

    /** Selisih uang dihitung terhadap uang seharusnya di laci; null bila belum diisi. */
    protected function closingCashDifference(mixed $countedCash): ?float
    {
        if ($countedCash === null || $countedCash === '' || ! is_numeric($countedCash)) {
            return null;
        }

        $shift = $this->activeShift ? $this->findOwnShift($this->activeShift['id']) : null;

        if (! $shift) {
            return null;
        }

        $expected = app(PosShiftService::class)->summarize($shift)['expected_cash'];

        return round((float) $countedCash - $expected, 2);
    }

    /** Cetak rekap shift yang baru ditutup ke printer Bluetooth (dikirim lewat browser). */
    public function printShiftReport(): void
    {
        $shift = $this->closedShiftId ? $this->findOwnShift($this->closedShiftId) : null;

        if (! $shift) {
            return;
        }

        $this->dispatch('doPrintReport', report: app(PosShiftReportBuilder::class)->build($shift));
    }

    /** Tutup layar rekap dan kembali ke form buka shift. */
    public function finishShiftReport(): void
    {
        $this->closedShiftId = null;
    }

    /** Metode tunai dipilih otomatis karena dipakai di sebagian besar transaksi. */
    protected function defaultPaymentMethodId(): ?int
    {
        return collect($this->payment_methods)->firstWhere('is_cash', true)['id'] ?? null;
    }

    /**
     * Pilihan nominal cepat: total belanja dibulatkan ke atas ke pecahan uang yang lazim.
     *
     * @return array<int, int>
     */
    public function quickCashAmounts(): array
    {
        $total = (int) ceil($this->grand_total);

        if ($total <= 0) {
            return [];
        }

        return collect([5000, 10000, 20000, 50000, 100000])
            ->map(fn (int $step): int => (int) (ceil($total / $step) * $step))
            ->filter(fn (int $amount): bool => $amount > $total)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** Tutup layar sukses dan lanjut ke pembeli berikutnya. */
    public function finishTransaction(): void
    {
        $this->showConfirmationModal = false;
        $this->orderToPrint = null;
    }

    /**
     * Cari anggota aktif untuk pemilih pembeli (nama, nomor anggota, atau telepon).
     *
     * @return array<int, array{id: int, name: string, number: string, phone: string}>
     */
    #[Renderless]
    public function searchMembers(string $term = ''): array
    {
        $term = trim($term);
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $this->activeMembersQuery()
            ->when($term !== '', fn (Builder $query) => $query->where(
                fn (Builder $query) => $query->where('full_name', 'like', $like)
                    ->orWhere('member_number', 'like', $like)
                    ->orWhere('phone', 'like', $like)
            ))
            ->orderBy('full_name')
            ->limit(self::MEMBER_SEARCH_LIMIT)
            ->get()
            ->map(fn (Member $member): array => $this->memberOption($member))
            ->all();
    }

    public function render()
    {
        $products = $this->sellableProductsQuery()
            ->with([
                'units' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->with('tiers'),
            ])
            ->orderBy('name')
            ->paginate($this->perPage);

        return view('livewire.pos', [
            'products' => $products,
            'sellable' => app(ConsignmentSaleService::class)->sellableQuantities($products->getCollection()),
            'consignmentNotice' => $this->consignmentNotice(),
            'closedShift' => $this->closedShiftId ? $this->findOwnShift($this->closedShiftId) : null,
        ]);
    }

    public function updatedPaymentMethodId($value): void
    {
        $this->syncPaymentMethodState($value);
    }

    public function openCheckoutModal(): void
    {
        $this->calculateTotal();
        $this->showCheckoutModal = true;
        $this->syncPaymentMethodState();
    }

    public function closeCheckoutModal(): void
    {
        $this->showCheckoutModal = false;
    }

    /**
     * Sinkron seluruh qty & diskon keranjang dari Alpine dalam satu request, lalu buka modal checkout.
     *
     * @param  array<int, array{index: int, qty: int, discountInput?: string}>  $lines
     */
    public function prepareAndOpenCheckoutModal(array $lines, string $discountPercentInput, string $discountAmountInput): void
    {
        foreach ($lines as $line) {
            $index = (int) ($line['index'] ?? -1);
            if (! isset($this->order_items[$index])) {
                continue;
            }

            $qty = max(1, (int) ($line['qty'] ?? 1));
            $this->applyLineQuantityAtIndex($index, $qty, notifyStockCap: true);

            $this->order_items[$index]['discount_per_item'] = round(
                $this->parseIdRupiahInput((string) ($line['discountInput'] ?? '')),
                2
            );
        }

        $this->discount_percent_input = $discountPercentInput;
        $this->discount_amount_input = $discountAmountInput;
        $this->recalculateCartTotals();

        if ($this->rejectsUnfairDiscount()) {
            return;
        }

        $this->showCheckoutModal = true;
        $this->syncPaymentMethodState();
    }

    public function syncPaymentMethodState($paymentMethodId = null): void
    {
        $value = $paymentMethodId ?? $this->payment_method_id;
        if (! $value) {
            return;
        }

        $paymentMethod = $this->availablePaymentMethodsQuery()->find($value);
        $this->is_cash = $paymentMethod !== null && $this->isCashMethod($paymentMethod);
        $this->is_credit = $paymentMethod !== null && $paymentMethod->isMemberCredit();
        $this->is_saving_balance = $paymentMethod !== null && $paymentMethod->isSavingBalance();

        if ($this->is_saving_balance) {
            $this->refreshSavingBalance();
        }

        if ($this->is_credit) {
            $this->refreshMemberCredit();
            // Belanja kredit: tidak ada uang diterima.
            $this->cash_received = '';
            $this->change = 0;
        } elseif (! $this->is_cash) {
            $this->cash_received = $this->grand_total > 0
                ? number_format($this->grand_total, 0, '', '.')
                : '';
            $this->change = 0;
        } else {
            $this->calculateChange();
        }
    }

    public function updatedCashReceived($value): void
    {
        if ($this->is_cash) {
            $this->syncCashReceived((string) $value);
        }
    }

    /**
     * Sinkron nominal bayar dari input checkout (format ribuan) ke state server.
     */
    public function syncCashReceived(string $formattedValue): void
    {
        if (! $this->is_cash) {
            return;
        }

        $this->cash_received = $formattedValue;
        $this->calculateChange();

        // Hindari re-render modal agar state Alpine (nominal & kembalian) tidak ter-reset.
        $this->skipRender();
    }

    public function updatedMemberId($value): void
    {
        $member = $value ? $this->findActiveMember((int) $value) : null;

        if ($member) {
            session()->put('pos_member_id', (int) $member->id);
            $this->name = $member->full_name;
            $this->selectedMember = $this->memberOption($member);
        } else {
            // Anggota koperasi lain atau nonaktif diperlakukan sebagai pembeli umum.
            $this->member_id = null;
            $this->selectedMember = null;
            session()->forget('pos_member_id');
            $this->name = 'Umum';
        }

        $this->refreshMemberCredit();
        $this->refreshSavingBalance();

        $this->syncCartPricesToMemberContext();
        $this->calculateTotal();
        if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }
        if (! $this->is_cash && ! $this->is_credit && $this->payment_method_id) {
            $this->cash_received = $this->grand_total > 0
                ? number_format($this->grand_total, 0, '', '.')
                : '';
            $this->change = 0;
        }
    }

    /**
     * Harga per unit yang ditampilkan di grid produk POS (sesuai anggota terpilih).
     */
    public function posDisplayUnitPrice(Product $product): float
    {
        $memberId = $this->member_id ? (int) $this->member_id : null;

        $defaultUnit = $this->resolveProductUnit($product);

        if ($defaultUnit) {
            return $defaultUnit->effectivePrice(qty: 1, memberId: $memberId);
        }

        return $product->effectiveSellingPriceForMember($memberId);
    }

    /**
     * Samakan harga baris keranjang dengan master produk & konteks anggota.
     */
    protected function syncCartPricesToMemberContext(): void
    {
        $memberId = $this->member_id ? (int) $this->member_id : null;
        $items = collect($this->order_items);

        // Dimuat sekaligus agar jumlah query tidak bertambah per barang di keranjang.
        $products = $items->isEmpty() ? collect() : Product::query()
            ->whereIn('id', $items->pluck('product_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $units = $items->isEmpty() ? collect() : ProductUnit::query()
            ->whereIn('id', $items->pluck('product_unit_id')->filter()->unique())
            ->where('is_active', true)
            ->with('tiers')
            ->get()
            ->keyBy('id');

        foreach ($this->order_items as $i => $item) {
            $product = $products->get((int) ($item['product_id'] ?? 0));
            if (! $product) {
                continue;
            }

            $productUnit = $units->get((int) ($item['product_unit_id'] ?? 0));
            if ($productUnit?->product_id !== $product->id) {
                $productUnit = null;
            }

            $effective = $this->linePrice($product, $productUnit, $item, (int) ($item['quantity'] ?? 1), $memberId);
            $cost = (float) ($product->purchase_price ?? 0);

            $this->order_items[$i]['price'] = $effective;
            $this->order_items[$i]['cost_price'] = $cost;
            $this->order_items[$i]['total_profit'] = $effective - $cost;
            $this->order_items[$i]['conversion_factor'] = (int) ($item['conversion_factor'] ?? $productUnit?->conversion_factor ?? 1);
            $this->order_items[$i]['unit_label'] = $item['unit_label'] ?? $productUnit?->label ?? $product->unit;
            $this->order_items[$i] = $this->normalizeSingleOrderItem($this->order_items[$i]);
        }

        session()->put('orderItems', $this->order_items);
    }

    public function calculateChange()
    {
        $cleanValue = str_replace('.', '', (string) $this->cash_received);
        $cashReceived = floatval($cleanValue);
        $due = (float) $this->grand_total;

        $this->change = $cashReceived - $due;
    }

    /**
     * Pastikan setiap baris keranjang punya diskon per unit & nilai valid (0 … harga jual).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeOrderItemsFromSession(array $items): array
    {
        foreach ($items as $i => $item) {
            $items[$i] = $this->normalizeSingleOrderItem($item);
        }

        return array_values($items);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function normalizeSingleOrderItem(array $item): array
    {
        if (! isset($item['discount_per_item'])) {
            $item['discount_per_item'] = 0;
        }

        $unit = (float) ($item['price'] ?? 0);
        $disc = (float) $item['discount_per_item'];
        if ($disc < 0) {
            $disc = 0;
        }
        if ($disc > $unit) {
            $disc = $unit;
        }
        $item['discount_per_item'] = round($disc, 2);

        if (! empty($item['image_url'])) {
            $item['image_display_url'] = MediaUrl::fromKey($item['image_url']);
        } elseif (empty($item['image_display_url'])) {
            $item['image_display_url'] = asset('assets/icons/ic-cube.png');
        }

        return $item;
    }

    /** Harga jual efektif per unit setelah diskon baris. */
    public function lineNetUnit(array $item): float
    {
        $item = $this->normalizeSingleOrderItem($item);
        $unit = (float) $item['price'];

        return max(0.0, $unit - (float) $item['discount_per_item']);
    }

    /** Subtotal baris (qty × harga net per unit). */
    public function lineSubtotal(array $item): float
    {
        return (int) ($item['quantity'] ?? 0) * $this->lineNetUnit($item);
    }

    public function updatedDiscountPercentInput(): void
    {
        // Input diskon transaksi disinkron via syncTransactionDiscount() dari Alpine.
    }

    public function updatedDiscountAmountInput(): void
    {
        // Input diskon transaksi disinkron via syncTransactionDiscount() dari Alpine.
    }

    /**
     * Sinkron qty baris keranjang dari Alpine (tanpa re-render penuh).
     */
    public function syncLineQuantity(int $index, int $quantity): void
    {
        if (! isset($this->order_items[$index])) {
            return;
        }

        if ($quantity < 1) {
            unset($this->order_items[$index]);
            $this->order_items = array_values($this->order_items);
            $this->recalculateCartTotals();
            if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
                $this->calculateChange();
            }

            return;
        }

        $this->applyLineQuantityAtIndex($index, $quantity, notifyStockCap: true);

        $this->recalculateCartTotals();
        if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }

        $this->skipRender();
    }

    protected function applyLineQuantityAtIndex(int $index, int $quantity, bool $notifyStockCap = false): void
    {
        if (! isset($this->order_items[$index])) {
            return;
        }

        $product = Product::find((int) $this->order_items[$index]['product_id']);

        if (! $product) {
            if ($notifyStockCap) {
                Notification::make()
                    ->title('Produk tidak ditemukan')
                    ->danger()
                    ->send();
            }

            return;
        }

        // Satu penimbangan selalu satu baris; menambah berarti menimbang lagi.
        if ($product->is_weighed) {
            $this->order_items[$index]['quantity'] = 1;

            return;
        }

        $conversionFactor = max(1, (int) ($this->order_items[$index]['conversion_factor'] ?? 1));
        $maxQtyByUnit = (int) floor($this->sellableStock($product) / $conversionFactor);

        if ($quantity > $maxQtyByUnit) {
            $quantity = max(1, $maxQtyByUnit);

            if ($notifyStockCap) {
                Notification::make()
                    ->title('Stok barang tidak mencukupi. Maksimal: '.$maxQtyByUnit)
                    ->danger()
                    ->send();
            }
        }

        $this->order_items[$index]['quantity'] = $quantity;

        if (! empty($this->order_items[$index]['product_unit_id'])) {
            $productUnit = ProductUnit::query()->with('tiers')->find((int) $this->order_items[$index]['product_unit_id']);
            if ($productUnit) {
                $memberId = $this->member_id ? (int) $this->member_id : null;
                $this->order_items[$index]['price'] = $productUnit->effectivePrice($quantity, $memberId);
            }
        }
    }

    /**
     * Sinkron diskon per baris dari input checkout (format ribuan).
     */
    public function syncLineDiscount(int $index, string $formattedDiscountPerItem): void
    {
        if (! isset($this->order_items[$index])) {
            return;
        }

        $this->order_items[$index]['discount_per_item'] = round(
            $this->parseIdRupiahInput($formattedDiscountPerItem),
            2
        );
        $this->recalculateCartTotals();
        $this->skipRender();
    }

    /**
     * Sinkron diskon transaksi (persen / nominal) dari Alpine.
     */
    public function syncTransactionDiscount(string $percentInput, string $amountInput): void
    {
        $this->discount_percent_input = $percentInput;
        $this->discount_amount_input = $amountInput;
        $this->recalculateCartTotals();
        $this->skipRender();
    }

    /** Hapus diskon transaksi (input + angka terpasang). */
    public function clearDiscount(): void
    {
        $this->discount_percent_input = '';
        $this->discount_amount_input = '';
        $this->recalculateCartTotals();
        $this->skipRender();
    }

    protected function parseIdRupiahInput(string $value): float
    {
        $clean = preg_replace('/[^\d]/', '', $value);

        return $clean === '' ? 0.0 : (float) $clean;
    }

    /**
     * Menghitung diskon efektif: nominal input (jika > 0) mengalahkan persen.
     * Menyimpan ke session agar konsisten dengan keranjang.
     */
    protected function resolveDiscountFromInputs(): void
    {
        $subtotal = (float) $this->total_price;
        $amountFromInput = $this->parseIdRupiahInput($this->discount_amount_input);
        $percentRaw = str_replace(',', '.', trim($this->discount_percent_input));
        $percent = is_numeric($percentRaw) ? (float) $percentRaw : 0.0;

        if ($amountFromInput > 0) {
            $this->applied_discount_amount = min($amountFromInput, $subtotal);
            $this->applied_discount_percentage = $subtotal > 0
                ? round(($this->applied_discount_amount / $subtotal) * 100, 2)
                : null;
        } elseif ($percent > 0) {
            $this->applied_discount_percentage = min($percent, 100.0);
            $this->applied_discount_amount = min(
                round($subtotal * $this->applied_discount_percentage / 100, 0),
                $subtotal
            );
        } else {
            $this->applied_discount_amount = 0.0;
            $this->applied_discount_percentage = null;
        }

        $this->grand_total = max(0.0, $subtotal - $this->applied_discount_amount);

        session()->put('pos_discount_percent_input', $this->discount_percent_input);
        session()->put('pos_discount_amount_input', $this->discount_amount_input);

        if ($this->is_credit) {
            $this->cash_received = '';
            $this->change = 0;
        } elseif (! $this->is_cash && $this->payment_method_id) {
            $this->cash_received = $this->grand_total > 0
                ? number_format($this->grand_total, 0, '', '.')
                : '';
            $this->change = 0;
        } elseif ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }
    }

    // Helper method to get numeric value from formatted input
    public function getCashReceivedNumeric()
    {
        return floatval(str_replace('.', '', $this->cash_received));
    }

    /**
     * Enter pada kolom scan/cari (pemindai barcode juga mengirim Enter). Barcode atau SKU yang
     * persis langsung ditambahkan; selain itu dipakai sebagai pencarian, dan ditambahkan bila
     * hasilnya tepat satu produk.
     *
     * @return bool Apakah ada barang yang ditambahkan ke keranjang.
     */
    public function submitSearch(string $term): bool
    {
        $term = trim($term);

        if ($term === '') {
            return false;
        }

        $product = $this->findProductByCode($term);

        if (! $product) {
            $this->search = $term;
            $this->resetPage();

            $matches = $this->sellableProductsQuery()->limit(2)->get();

            if ($matches->count() === 0) {
                $this->notifyProductNotFound($term);

                return false;
            }

            if ($matches->count() > 1) {
                return false;
            }

            $product = $matches->first();
        }

        $this->addToOrder($product->id);
        $this->search = '';
        $this->resetPage();

        return true;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Produk aktif di toko koperasi dengan barcode, atau SKU, yang persis sama.
     */
    protected function findProductByCode(string $code): ?Product
    {
        $query = $this->scopeToOfficialStore(Product::query()->where('is_active', true));

        return (clone $query)->where('barcode', $code)->first()
            ?? $query->where('sku', $code)->first();
    }

    /**
     * Produk yang bisa dijual sesuai kata pencarian dan kategori terpilih.
     */
    protected function sellableProductsQuery(): Builder
    {
        return $this->scopeToOfficialStore(Product::query())
            ->where('is_active', true)
            ->where('stock_quantity', '>', 0)
            ->when($this->selectedCategory !== null, function ($query) {
                return $query->whereHas('categories', function ($cq) {
                    $cq->where('product_categories.id', $this->selectedCategory);
                });
            })
            ->when(filled($this->search), fn ($query) => $query->where(function ($query) {
                return $query->where('name', 'LIKE', '%'.$this->search.'%')
                    ->orWhere('sku', 'LIKE', '%'.$this->search.'%')
                    ->orWhere('barcode', 'LIKE', '%'.$this->search.'%');
            }));
    }

    protected function scopeToOfficialStore(Builder $query): Builder
    {
        $officialStore = $this->getOfficialStore();

        return $query->where('cooperative_id', Auth::user()?->cooperative_id)
            ->when($officialStore, fn (Builder $query) => $query->where('store_id', $officialStore->id));
    }

    protected function findActiveMember(int $memberId): ?Member
    {
        return $this->activeMembersQuery()->find($memberId);
    }

    /** Anggota aktif milik koperasi kasir. */
    protected function activeMembersQuery(): Builder
    {
        return Member::query()
            ->select('id', 'full_name', 'member_number', 'phone')
            ->where('cooperative_id', Auth::user()?->cooperative_id)
            ->where('membership_status', 'active');
    }

    /**
     * @return array{id: int, name: string, number: string, phone: string}
     */
    protected function memberOption(Member $member): array
    {
        return [
            'id' => (int) $member->id,
            'name' => (string) $member->full_name,
            'number' => (string) $member->member_number,
            'phone' => (string) $member->phone,
        ];
    }

    /** Metode pembayaran aktif milik koperasi kasir. */
    protected function availablePaymentMethodsQuery(): Builder
    {
        return PaymentMethod::query()
            ->where('cooperative_id', Auth::user()?->cooperative_id)
            ->where('is_active', true)
            ->forOnlineCashier();
    }

    protected function isCashMethod(PaymentMethod $paymentMethod): bool
    {
        return $paymentMethod->type === 'cash' || strtoupper($paymentMethod->code ?? '') === 'CASH';
    }

    /**
     * Cocokkan keranjang dengan data master sebelum disimpan. Nama, SKU, satuan, konversi, dan harga
     * diambil ulang dari database, sehingga isi keranjang yang sudah usang tidak ikut tersimpan.
     *
     * @return string|null Alasan checkout ditolak, atau null bila keranjang sesuai.
     */
    protected function verifyCartAgainstCatalog(): ?string
    {
        $memberId = $this->member_id ? (int) $this->member_id : null;
        $requestedBaseQty = [];
        $repricedNames = [];

        foreach ($this->order_items as $index => $item) {
            $name = (string) ($item['name'] ?? 'Barang');
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($quantity === false) {
                return "Jumlah «{$name}» tidak valid. Hapus barang tersebut lalu tambahkan kembali.";
            }

            $product = $this->scopeToOfficialStore(Product::query())
                ->where('is_active', true)
                ->find((int) ($item['product_id'] ?? 0));

            if (! $product) {
                return "«{$name}» sudah tidak dijual. Hapus dari keranjang.";
            }

            $productUnit = null;
            if (! empty($item['product_unit_id'])) {
                $productUnit = ProductUnit::query()
                    ->where('product_id', $product->id)
                    ->where('is_active', true)
                    ->with('tiers')
                    ->find((int) $item['product_unit_id']);

                if (! $productUnit) {
                    return "Satuan «{$product->name}» sudah tidak tersedia. Hapus dari keranjang lalu tambahkan kembali.";
                }
            }

            $conversionFactor = max(1, (int) ($product->is_weighed ? $item['conversion_factor'] ?? 1 : $productUnit?->conversion_factor ?? 1));
            $requestedBaseQty[$product->id] = ($requestedBaseQty[$product->id] ?? 0) + ($quantity * $conversionFactor);

            if ($product->is_consignment) {
                try {
                    app(ConsignmentSaleService::class)->assertSellable($product, $requestedBaseQty[$product->id]);
                } catch (\RuntimeException $e) {
                    return $e->getMessage();
                }
            } elseif ($requestedBaseQty[$product->id] > $product->stock_quantity) {
                return "Stok «{$product->name}» tidak mencukupi. Tersisa {$product->stock_quantity}.";
            }

            $price = $this->linePrice($product, $productUnit, $item, $quantity, $memberId);

            if (abs((float) ($item['price'] ?? 0) - $price) >= 0.01) {
                $repricedNames[] = $product->name;
            }

            $this->order_items[$index] = array_merge($item, [
                'name' => $product->name,
                'sku' => $product->sku,
                'unit_label' => $product->is_weighed ? $item['unit_label'] : ($productUnit?->label ?? $product->unit),
                'conversion_factor' => $conversionFactor,
                'quantity' => $quantity,
                'price' => $price,
            ]);
        }

        if ($repricedNames === []) {
            return $this->consignmentPlan()->rejection;
        }

        $this->recalculateCartTotals();

        return 'Harga berubah: '.implode(', ', $repricedNames).'. Periksa total baru lalu bayar kembali.';
    }

    protected function notifyProductNotFound(string $term): void
    {
        Notification::make()
            ->title('Produk tidak ditemukan: '.$term)
            ->danger()
            ->send();
    }

    public function resetProductFilters(): void
    {
        $this->search = '';
        $this->selectedCategory = null;
        $this->resetPage();
    }

    protected function resolveProductsUrl(): ?string
    {
        $panel = Filament::getCurrentPanel();
        $tenant = Filament::getTenant();

        if (! $panel || ! $tenant || ! in_array(ProductResource::class, $panel->getResources(), true)) {
            return null;
        }

        return ProductResource::canViewAny()
            ? ProductResource::getUrl('index', panel: $panel->getId(), tenant: $tenant)
            : null;
    }

    public function setCategory($categoryId = null)
    {
        $this->selectedCategory = $categoryId;
    }

    public function addToOrder($productId, ?int $productUnitId = null)
    {
        $product = $this->scopeToOfficialStore(Product::query())
            ->where('is_active', true)
            ->with(['units' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->with('tiers')])
            ->find($productId);

        if ($product?->is_weighed) {
            $this->mountAction('weighProduct', ['product' => $product->id]);

            return;
        }

        if ($product?->is_consignment && $this->rejectsUnsellable($product, $productUnitId)) {
            return;
        }

        if ($product) {
            $stock = $this->sellableStock($product);
            $memberId = $this->member_id ? (int) $this->member_id : null;
            $productUnit = $this->resolveProductUnit($product, $productUnitId);
            if (! $productUnit) {
                Notification::make()
                    ->title('Satuan produk tidak tersedia')
                    ->danger()
                    ->send();

                return;
            }

            $conversionFactor = max(1, (int) $productUnit->conversion_factor);

            // Cari apakah item sudah ada di dalam order
            $wasInCart = collect($this->order_items)->contains('product_id', $product->id);

            $existingItemKey = collect($this->order_items)->search(
                fn (array $item): bool => (int) ($item['product_id'] ?? 0) === (int) $productId
                    && (int) ($item['product_unit_id'] ?? 0) === (int) $productUnit->id
            );

            // Jika item sudah ada, tambahkan 1 quantity
            if ($existingItemKey !== false) {
                $nextQuantity = (int) $this->order_items[$existingItemKey]['quantity'] + 1;
                $requestedBaseQty = $nextQuantity * $conversionFactor;
                if ($requestedBaseQty > $stock) {
                    Notification::make()
                        ->title('Stok barang tidak mencukupi')
                        ->danger()
                        ->send();

                    return;
                }

                $this->order_items[$existingItemKey]['quantity'] = $nextQuantity;
                $effective = $productUnit->effectivePrice($nextQuantity, $memberId);
                $purchase = (float) ($product->purchase_price ?? 0);
                $this->order_items[$existingItemKey]['price'] = $effective;
                $this->order_items[$existingItemKey]['cost_price'] = $purchase;
                $this->order_items[$existingItemKey]['total_profit'] = $effective - $purchase;
                $this->order_items[$existingItemKey]['unit_label'] = $productUnit->label;
                $this->order_items[$existingItemKey]['conversion_factor'] = $conversionFactor;
                $this->order_items[$existingItemKey] = $this->normalizeSingleOrderItem(
                    $this->order_items[$existingItemKey]
                );
            }
            // Jika item belum ada, tambahkan item baru ke dalam order
            else {
                $image = null;
                $images = $product->images ?? [];
                if (is_array($images) && count($images) > 0) {
                    $image = $images[0];
                }

                $selling = $productUnit->effectivePrice(1, $memberId);
                $purchase = (float) ($product->purchase_price ?? 0);

                $this->order_items[] = [
                    'product_id' => $product->id,
                    'product_unit_id' => $productUnit->id,
                    'unit_label' => $productUnit->label,
                    'conversion_factor' => $conversionFactor,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'price' => $selling,
                    'cost_price' => $purchase,
                    'total_profit' => $selling - $purchase,
                    'image_url' => $image,
                    'quantity' => 1,
                    'discount_per_item' => 0,
                ];
            }

            // Recalculate total (termasuk simpan session)
            $this->calculateTotal();

            // Recalculate change if cash payment
            if ($this->is_cash && ! empty($this->cash_received)) {
                $this->calculateChange();
            }

            // Notifikasi jika stok produk hampir habis setelah penambahan ini
            $baseQtyInCart = (int) collect($this->order_items)
                ->where('product_id', $product->id)
                ->sum(fn ($item) => ((int) ($item['quantity'] ?? 0)) * max(1, (int) ($item['conversion_factor'] ?? 1)));
            $remainingStock = $stock - $baseQtyInCart;
            $threshold = Product::lowStockThreshold();

            // Cukup sekali: saat produk pertama masuk keranjang atau saat sisanya baru menyentuh batas.
            $justReachedThreshold = ! $wasInCart || $remainingStock + $conversionFactor > $threshold;

            if ($justReachedThreshold && $remainingStock > 0 && $remainingStock <= $threshold) {
                Notification::make()
                    ->title('Stok hampir habis')
                    ->body("{$product->name}: sisa {$remainingStock} unit di gudang.")
                    ->warning()
                    ->send();
            }
        }
    }

    public function updateQuantity($product_id, $index)
    {
        $inputQty = (int) ($this->order_items[$index]['quantity'] ?? 1);
        $this->syncLineQuantity($index, max(1, $inputQty));
    }

    public function increaseQuantity($product_id, ?int $index = null)
    {
        $product = Product::find($product_id);

        if (! $product) {
            Notification::make()
                ->title('Produk tidak ditemukan')
                ->danger()
                ->send();

            return;
        }

        // Loop setiap item yang ada di cart
        foreach ($this->order_items as $key => $item) {
            if ($index !== null && $key !== $index) {
                continue;
            }

            // Jika item yang sedang di-loop sama dengan item yang ingin di tambah
            if ($item['product_id'] == $product_id) {
                $conversionFactor = max(1, (int) ($item['conversion_factor'] ?? 1));
                $nextQuantity = (int) $item['quantity'] + 1;
                $requestedBaseQty = $nextQuantity * $conversionFactor;
                // Jika quantity item ditambah 1 masih kurang dari atau sama dengan stok produk maka tambah 1 quantity
                if (! $product->is_weighed && $this->sellableStock($product) >= $requestedBaseQty) {
                    $this->order_items[$key]['quantity'] = $nextQuantity;

                    if (! empty($item['product_unit_id'])) {
                        $productUnit = ProductUnit::query()->with('tiers')->find((int) $item['product_unit_id']);
                        if ($productUnit) {
                            $memberId = $this->member_id ? (int) $this->member_id : null;
                            $this->order_items[$key]['price'] = $productUnit->effectivePrice($nextQuantity, $memberId);
                        }
                    }
                }
                // Jika quantity item yang ingin di tambah lebih besar dari stok produk maka tampilkan notifikasi
                else {
                    Notification::make()
                        ->title('Stok barang tidak mencukupi')
                        ->danger()
                        ->send();
                }
                // Berhenti loop karena item yang ingin di tambah sudah di temukan
                break;
            }
        }

        $this->calculateTotal();
        if ($this->is_cash && ! empty($this->cash_received)) {
            $this->calculateChange();
        }
    }

    public function decreaseQuantity($product_id, ?int $index = null)
    {
        // Loop setiap item yang ada di cart
        foreach ($this->order_items as $key => $item) {
            if ($index !== null && $key !== $index) {
                continue;
            }

            // Jika item yang sedang di-loop sama dengan item yang ingin di kurangi
            if ($item['product_id'] == $product_id) {
                // Jika quantity item lebih dari 1 maka kurangi 1 quantity
                if ($this->order_items[$key]['quantity'] > 1) {
                    $nextQuantity = (int) $this->order_items[$key]['quantity'] - 1;
                    $this->order_items[$key]['quantity'] = $nextQuantity;

                    if (! empty($item['product_unit_id'])) {
                        $productUnit = ProductUnit::query()->with('tiers')->find((int) $item['product_unit_id']);
                        if ($productUnit) {
                            $memberId = $this->member_id ? (int) $this->member_id : null;
                            $this->order_items[$key]['price'] = $productUnit->effectivePrice($nextQuantity, $memberId);
                        }
                    }
                }
                // Jika quantity item 1 maka hapus item dari cart
                else {
                    unset($this->order_items[$key]);
                    $this->order_items = array_values($this->order_items);
                }
                break;
            }
        }

        $this->calculateTotal();
        if ($this->is_cash && ! empty($this->cash_received)) {
            $this->calculateChange();
        }
    }

    public function calculateTotal()
    {
        $this->recalculateCartTotals();

        return $this->total_price;
    }

    protected function recalculateCartTotals(): void
    {
        foreach ($this->order_items as $i => $item) {
            $this->order_items[$i] = $this->normalizeSingleOrderItem($item);
        }

        $total = 0.0;
        foreach ($this->order_items as $item) {
            $total += $this->lineSubtotal($item);
        }

        $this->total_price = $total;
        session()->put('orderItems', $this->order_items);

        $this->resolveDiscountFromInputs();
    }

    /** Panggil setelah edit diskon per baris (debounce di view). */
    public function refreshTotalsFromCart(): void
    {
        $this->calculateTotal();
        if ($this->is_cash && $this->cash_received !== '' && $this->cash_received !== null) {
            $this->calculateChange();
        }
    }

    /** Tombol Kosongkan di kepala keranjang, dengan konfirmasi berupa modal Filament. */
    public function clearCartAction(): Action
    {
        return Action::make('clearCart')
            ->label('Kosongkan')
            ->icon(Heroicon::Trash)
            ->color('danger')
            ->link()
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTrash)
            ->modalHeading('Kosongkan keranjang?')
            ->modalDescription('Semua barang di keranjang akan dihapus. Tindakan ini tidak bisa dibatalkan.')
            ->modalSubmitActionLabel('Ya, kosongkan')
            ->modalCancelActionLabel('Batal')
            ->action(fn () => $this->resetOrder());
    }

    public function resetOrder()
    {
        session()->forget([
            'orderItems',
            'name',
            'payment_method_id',
            'pos_discount_percent_input',
            'pos_discount_amount_input',
            'pos_member_id',
        ]);

        $this->order_items = [];
        $this->payment_method_id = $this->defaultPaymentMethodId();
        $this->total_price = 0;
        $this->discount_percent_input = '';
        $this->discount_amount_input = '';
        $this->grand_total = 0;
        $this->applied_discount_amount = 0;
        $this->applied_discount_percentage = null;
        $this->cash_received = '';
        $this->change = 0;
        $this->is_cash = true;
        $this->is_credit = false;
        $this->is_saving_balance = false;
        $this->saving_account_id = null;
        $this->savingBalance = null;
        $this->credit_override_reason = '';
        $this->memberCredit = null;
        $this->member_id = null;
        $this->selectedMember = null;
        $this->name = 'Umum';
    }

    /**
     * Keranjang ini sudah dibayar di kasir offline (koneksi putus saat membayar); kosongkan agar tidak ditagih dua kali.
     */
    public function discardCartMovedOffline(): void
    {
        $this->resetOrder();
        $this->showCheckoutModal = false;
        $this->showConfirmationModal = false;
    }

    public function formatNumber($value)
    {
        return number_format($value, 0, ',', '.');
    }

    public function checkout(?string $formattedCashReceived = null, ?string $paymentPin = null)
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->assertCanOperatePos($user);

        $cooperativeId = (int) $user->cooperative_id;

        // Tunai atau tidak ditentukan dari data metode pembayaran, bukan dari state yang dikirim browser.
        $paymentMethod = $this->payment_method_id
            ? $this->availablePaymentMethodsQuery()->find($this->payment_method_id)
            : null;

        if ($paymentMethod) {
            $this->is_cash = $this->isCashMethod($paymentMethod);
            $this->is_credit = $paymentMethod->isMemberCredit();
            $this->is_saving_balance = $paymentMethod->isSavingBalance();
        }

        if ($this->is_saving_balance) {
            if (! $paymentMethod?->isAvailableFor('pos')) {
                $this->rejectCheckout('Saldo simpanan ditolak', 'Metode ini tidak tersedia di kasir.');

                return;
            }

            if (! $this->member_id) {
                $this->rejectCheckout('Saldo simpanan ditolak', 'Pembayaran dengan saldo simpanan hanya untuk anggota. Pilih anggota terlebih dahulu.');

                return;
            }
        }

        if ($this->is_credit) {
            if (! $this->canSellOnCredit) {
                $this->rejectCheckout('Kredit ditolak', 'Anda tidak punya izin menjual secara kredit.');

                return;
            }

            if (! $this->member_id) {
                $this->rejectCheckout('Kredit ditolak', 'Belanja kredit hanya untuk anggota. Pilih anggota terlebih dahulu.');

                return;
            }
        }

        if ($this->is_cash && $formattedCashReceived !== null) {
            $this->cash_received = $formattedCashReceived;
            $this->calculateChange();
        }

        $this->calculateTotal();

        // Custom validation messages
        $messages = [
            'payment_method_id.required' => 'Metode pembayaran harus dipilih',
            'payment_method_id.exists' => 'Metode pembayaran tidak tersedia',
            'member_id.exists' => 'Anggota tidak ditemukan atau tidak aktif',
        ];

        // Base validation
        $this->validate([
            'name' => 'string|max:255',
            'member_id' => [
                'nullable',
                Rule::exists('members', 'id')
                    ->where('cooperative_id', $cooperativeId)
                    ->where('membership_status', 'active')
                    ->whereNull('deleted_at'),
            ],
            'payment_method_id' => [
                'required',
                // Metode yang tidak tersedia di kasir (Virtual Account / bermode otomatis) ikut ditolak di sini,
                // walau ID-nya dikirim manual.
                Rule::exists('payment_methods', 'id')
                    ->where('cooperative_id', $cooperativeId)
                    ->where('is_active', true)
                    ->where('type', '!=', 'virtual_account')
                    ->where(fn ($query) => $query->whereNull('payment_mode')->orWhere('payment_mode', '!=', PaymentMode::Automatic->value))
                    ->whereNull('deleted_at'),
            ],
        ], $messages);

        if ($this->order_items === []) {
            $this->rejectCheckout('Keranjang kosong');

            return;
        }

        // Dicek ulang di server: shift bisa saja sudah ditutup dari tab atau perangkat lain.
        $shift = $this->refreshActiveShift();

        if (! $shift) {
            $this->rejectCheckout('Shift belum dibuka', 'Buka shift kasir terlebih dahulu sebelum menerima pembayaran.');

            return;
        }

        $officialStore = $this->getOfficialStore();

        if (! $officialStore) {
            $this->rejectCheckout(
                'Toko official koperasi belum diset',
                'Silakan set toko resmi (is_official) untuk koperasi Anda sebelum melakukan transaksi POS.'
            );

            return;
        }

        $rejection = $this->verifyCartAgainstCatalog();

        if ($rejection !== null) {
            $this->rejectCheckout('Checkout dibatalkan', $rejection);

            return;
        }

        $cashReceivedNumeric = $this->getCashReceivedNumeric();

        if ($this->is_cash && $this->grand_total <= 0) {
            $this->cash_received = '0';
            $this->change = 0;
            $cashReceivedNumeric = 0;
        }

        if ($this->is_cash && $this->grand_total > 0) {
            if (trim((string) $this->cash_received) === '') {
                $this->addError('cash_received', 'Nominal bayar harus diisi');

                return;
            }

            if ($cashReceivedNumeric < $this->grand_total) {
                $this->addError('cash_received', 'Nominal bayar kurang dari total belanja');

                return;
            }

            // Menahan salah ketik, termasuk barcode yang terpindai ke kolom nominal.
            if ($cashReceivedNumeric - $this->grand_total > config('pos.max_change_amount')) {
                $this->addError('cash_received', 'Nominal bayar tidak wajar. Periksa kembali angkanya.');

                return;
            }
        }

        $payment_method_id_temp = $this->payment_method_id;
        // Belanja kredit tidak menerima uang sama sekali; metode non-tunai lain dianggap dibayar pas.
        $cash_received_value = match (true) {
            $this->is_credit => 0,
            $this->is_cash => $cashReceivedNumeric,
            default => $this->grand_total,
        };
        $change_value = $this->is_cash ? max(0, round($this->change, 2)) : 0;
        $isCredit = $this->is_credit;
        $savingMember = null;
        $savingAccountId = null;

        if ($this->is_saving_balance) {
            if (preg_match('/^\d{6}$/', (string) $paymentPin) !== 1) {
                $this->addError('payment_pin', 'Masukkan PIN pembayaran anggota (6 angka).');

                return;
            }

            $savingMember = Member::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('membership_status', 'active')
                ->find((int) $this->member_id);

            if (! $savingMember) {
                $this->rejectCheckout('Saldo simpanan ditolak', 'Anggota tidak ditemukan atau tidak aktif.');

                return;
            }

            // Rekening dan saldo dicek dulu supaya salah rekening atau saldo kurang tidak menghabiskan percobaan PIN.
            // PIN diperiksa di luar transaksi penjualan agar percobaan salah tetap tersimpan bila penjualan gagal.
            try {
                $savingAccountId = (int) app(SavingBalanceUsageService::class)
                    ->resolveAccountForPayment($savingMember, $paymentMethod, (float) $this->grand_total, $this->saving_account_id)->id;
                app(MemberPaymentPinService::class)->verify($savingMember, (string) $paymentPin);
            } catch (PaymentPinException $e) {
                $this->addError('payment_pin', $e->getMessage());

                return;
            } catch (SavingOperationException $e) {
                $this->addError('saving_account_id', $e->getMessage());

                return;
            }
        }

        $overLimitReason = $this->canApproveOverLimit ? trim($this->credit_override_reason) : '';

        try {
            // Seluruh operasi checkout dalam satu DB transaction untuk atomicity.
            // Kunci nomor transaksi dipegang sampai commit agar dua kasir tidak mendapat nomor sama.
            $order = NumberGenerator::withPosTransactionLock($cooperativeId, fn (): PosTransaction => DB::transaction(function () use (
                $payment_method_id_temp,
                $cash_received_value,
                $change_value,
                $cooperativeId,
                $user,
                $officialStore,
                $shift,
                $isCredit,
                $overLimitReason,
                $savingMember,
                $savingAccountId,
                $paymentMethod,
            ) {
                $transactionNumber = PosTransaction::generateTransactionNumber($cooperativeId);

                $txn = PosTransaction::create([
                    'payment_method_id' => $payment_method_id_temp,
                    'transaction_number' => $transactionNumber,
                    'member_id' => $this->member_id,
                    'customer_name' => $this->name,
                    'subtotal' => round($this->total_price, 2),
                    'discount_percentage' => $this->applied_discount_percentage,
                    'discount_amount' => round($this->applied_discount_amount, 2),
                    'tax_amount' => 0,
                    'total_amount' => round($this->grand_total, 2),
                    'cash_received' => $cash_received_value,
                    'change_amount' => $change_value,
                    'status' => 'completed',
                    'cashier_id' => $user->id,
                    'pos_shift_id' => $shift->id,
                    'transaction_date' => now(),
                    'store_id' => $officialStore->id,
                    'cooperative_id' => $cooperativeId,
                ]);

                $fifo = app(ProductFifoStockService::class);
                $consignment = app(ConsignmentSaleService::class);
                $consignment->lockProducts(array_column($this->order_items, 'product_id'));
                $consignmentPlan = $this->consignmentPlan();

                if ($consignmentPlan->rejection !== null) {
                    throw new \RuntimeException($consignmentPlan->rejection);
                }

                foreach (array_values($this->order_items) as $lineNumber => $item) {
                    $item = $this->normalizeSingleOrderItem($item);
                    $qty = (int) $item['quantity'];
                    $conversionFactor = max(1, (int) ($item['conversion_factor'] ?? 1));
                    $baseQty = $qty * $conversionFactor;
                    $unit = (float) $item['price'];
                    $discPerItem = (float) ($item['discount_per_item'] ?? 0);
                    $netUnit = max(0.0, $unit - $discPerItem);

                    $product = Product::query()->whereKey($item['product_id'])->lockForUpdate()->firstOrFail();
                    $consignedLine = $consignmentPlan->lines[$lineNumber] ?? null;

                    if ($consignedLine !== null) {
                        $consignment->assertSellable($product, $baseQty);
                    }

                    $fifoAlloc = $fifo->consumeFifoLayers($product, $baseQty);
                    $baseUnitCost = (float) $fifoAlloc['weighted_unit_cost'];
                    // Modal barang titipan adalah hak penitipnya, jadi untungnya bagian koperasi.
                    $lineCost = $consignedLine['payable'] ?? $baseUnitCost * $conversionFactor * $qty;
                    $transactionUnitCost = $lineCost / $qty;

                    $detail = PosTransactionDetail::create([
                        'pos_transaction_id' => $txn->id,
                        'product_id' => $item['product_id'],
                        'product_name' => $item['name'] ?? null,
                        'sku' => $item['sku'] ?? null,
                        'product_unit_id' => $item['product_unit_id'] ?? null,
                        'unit_label' => $item['unit_label'] ?? null,
                        'conversion_factor' => $conversionFactor,
                        'quantity' => $qty,
                        'unit_price' => $unit,
                        'cost_price' => $transactionUnitCost,
                        'discount_per_item' => round($discPerItem, 2),
                        'subtotal' => round($qty * $netUnit, 2),
                        'profit' => round($netUnit * $qty - $lineCost, 2),
                    ]);

                    if ($consignedLine !== null) {
                        $consignment->record($detail, $product, $consignedLine, $fifoAlloc['batches'], now());
                    }
                }

                // Limit dicek di server dengan mengunci baris anggota; bila ditolak, seluruh penjualan dibatalkan.
                // Dalam transaksi yang sama dengan penjualan: stok atau saldo kurang membatalkan keduanya.
                if ($savingMember !== null) {
                    app(SavingBalancePaymentService::class)->pay(
                        $savingMember,
                        $txn,
                        $paymentMethod,
                        $savingAccountId,
                        (float) $txn->total_amount,
                        "Pembayaran transaksi POS {$txn->transaction_number}",
                    );
                }

                if ($isCredit) {
                    app(MemberCreditService::class)->recordCreditSale($txn, $user, $overLimitReason !== '' ? $overLimitReason : null);
                }

                return $txn;
            }, ConcurrentUpdate::ATTEMPTS));

            // Jurnal dibuat di luar DB transaction agar tidak memperpanjang lock
            $order->refresh();
            $order->load('details.product');
            $this->recordSaleJournal($order);

            // Simpan ID order untuk cetak
            $this->orderToPrint = $order->id;

            // Tampilkan modal konfirmasi
            $this->showConfirmationModal = true;
            $this->showCheckoutModal = false;

            $this->resetOrder();
        } catch (\Throwable $e) {
            $this->handleCheckoutException($e);
        }
    }

    /** Tutup modal pembayaran dan beri tahu kasir kenapa transaksi tidak disimpan. */
    protected function rejectCheckout(string $title, ?string $body = null): void
    {
        $this->showCheckoutModal = false;

        Notification::make()
            ->title($title)
            ->body($body)
            ->danger()
            ->send();
    }

    /**
     * Buat jurnal penjualan. Penjualan sudah tersimpan, jadi kegagalan jurnal tidak boleh tampil
     * sebagai checkout gagal (kasir bisa menagih ulang); cukup diberi peringatan.
     */
    protected function recordSaleJournal(PosTransaction $order): void
    {
        try {
            $journal = AutoJournalService::createFromPosTransaction($order);
        } catch (\Throwable $e) {
            report($e);
            $journal = null;
        }

        if ($journal) {
            return;
        }

        Notification::make()
            ->title('Jurnal penjualan belum terbentuk')
            ->body("Transaksi {$order->transaction_number} sudah tersimpan, jangan diulang. Beri tahu bagian pembukuan.")
            ->warning()
            ->persistent()
            ->send();
    }

    /**
     * Tangani exception checkout yang perlu ditampilkan ke kasir.
     */
    protected function handleCheckoutException(\Throwable $e): void
    {
        report($e);

        // Pesan RuntimeException ditulis untuk kasir; galat database atau lainnya berisi detail teknis.
        $isReadable = $e instanceof \RuntimeException && ! $e instanceof \PDOException;

        Notification::make()
            ->title('Checkout gagal')
            ->body($isReadable ? $e->getMessage() : 'Transaksi tidak disimpan. Coba lagi; bila berulang, hubungi admin.')
            ->danger()
            ->send();
    }

    public function printBluetooth()
    {
        $order = PosTransaction::query()
            ->where('cooperative_id', Auth::user()?->cooperative_id)
            ->findOrFail($this->orderToPrint);

        $this->dispatch('doPrintReceipt', ...PosReceiptPayloadBuilder::forBluetooth($order, Auth::user()->name));
    }

    protected function getOfficialStore(): ?Store
    {
        $user = Auth::user();
        if (! $user || ! $user->cooperative_id) {
            return null;
        }

        // Dipakai beberapa kali dalam satu request (tambah barang, grid, checkout).
        return once(fn (): ?Store => Store::official()
            ->where('cooperative_id', $user->cooperative_id)
            ->first());
    }

    protected function resolveProductUnit(Product $product, ?int $productUnitId = null): ?ProductUnit
    {
        $units = $product->relationLoaded('units')
            ? $product->units
            : $product->units()->where('is_active', true)->orderBy('sort_order')->get();

        $activeUnits = $units->where('is_active', true)->values();

        if ($activeUnits->isEmpty()) {
            $default = $product->ensureDefaultUnit();
            if ($product->relationLoaded('units')) {
                $product->setRelation('units', $product->units()->where('is_active', true)->orderBy('sort_order')->get());
            }

            return $default->loadMissing('tiers');
        }

        if ($productUnitId) {
            $requested = $activeUnits->firstWhere('id', $productUnitId);
            if ($requested) {
                return $requested->loadMissing('tiers');
            }
        }

        $default = $activeUnits->firstWhere('is_default', true) ?? $activeUnits->first();

        return $default?->loadMissing('tiers');
    }

    private function assertCanOperatePos(User $user): void
    {
        if ($user->isOps() || ! SafePermission::userCanAny($user, [PosPage::SHIELD_PERMISSION])) {
            abort(403, 'Anda tidak memiliki izin untuk memakai Display Kasir.');
        }
    }
}
