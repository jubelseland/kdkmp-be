<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Resources\Consignments\Counts\ConsignmentCountResource;
use App\Filament\Resources\Consignments\Settlements\ConsignmentSettlementResource;
use App\Filament\Resources\CourierWithdrawals\CourierWithdrawalResource;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Filament\Resources\Inventories\InventoryResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\LoanPayments\LoanPaymentResource;
use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\PosTransactions\PosTransactionResource;
use App\Filament\Resources\ProgramTransactions\ProgramTransactionResource;
use App\Filament\Resources\SavingTransactions\SavingTransactionResource;
use App\Filament\Resources\ShuPeriods\ShuPeriodResource;
use App\Models\ConsignmentCount;
use App\Models\ConsignmentSettlement;
use App\Models\CourierWithdrawal;
use App\Models\FixedAsset;
use App\Models\Inventory;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\Order;
use App\Models\PosTransaction;
use App\Models\ProgramTransaction;
use App\Models\SavingInterestRun;
use App\Models\SavingTransaction;
use App\Models\ShuPeriod;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Dokumen asal sebuah jurnal: nama jenisnya, nomornya, dan tautan ke halamannya. Tautan hanya diberikan bila pengguna
 * boleh membuka halaman itu; tanpa hak, nomornya tetap tampil sebagai teks.
 */
final class JournalSource
{
    /** Relasi sementara di model jurnal, supaya dokumen satu halaman tabel cukup dibaca sekali per jenis. */
    private const RELATION = 'sourceDocument';

    /**
     * Jenis dokumen => nama, kolom nomor, resource, dan halaman rinciannya. Halaman null berarti dokumennya hanya
     * punya daftar, jadi tautannya membuka daftar yang sudah dicari dengan nomor itu.
     *
     * @var array<string, array{0: string, 1: string|null, 2: class-string<resource>|null, 3: string|null}>
     */
    private const TYPES = [
        PosTransaction::class => ['Penjualan kasir', 'transaction_number', PosTransactionResource::class, 'view'],
        Inventory::class => ['Dokumen stok', 'reference_number', InventoryResource::class, 'view'],
        Order::class => ['Pesanan online', 'order_number', OrderResource::class, 'view'],
        Loan::class => ['Pinjaman', 'loan_number', LoanResource::class, 'view'],
        LoanPayment::class => ['Angsuran pinjaman', 'reference_number', LoanPaymentResource::class, 'view'],
        SavingTransaction::class => ['Transaksi simpanan', 'reference_number', SavingTransactionResource::class, null],
        SavingInterestRun::class => ['Jasa simpanan', null, null, null],
        MemberReceivable::class => ['Tagihan kredit', 'receivable_number', MemberReceivableResource::class, 'view'],
        MemberReceivablePayment::class => ['Pelunasan piutang', 'payment_number', MemberReceivablePaymentResource::class, null],
        ConsignmentCount::class => ['Hitung sisa titipan', 'count_number', ConsignmentCountResource::class, null],
        ConsignmentSettlement::class => ['Pembayaran penitip', 'settlement_number', ConsignmentSettlementResource::class, null],
        CourierWithdrawal::class => ['Penarikan kurir', 'withdrawal_number', CourierWithdrawalResource::class, null],
        ProgramTransaction::class => ['Transaksi tabungan', 'reference_number', ProgramTransactionResource::class, null],
        FixedAsset::class => ['Aset tetap', 'asset_code', FixedAssetResource::class, 'edit'],
        ShuPeriod::class => ['Periode SHU', 'period_year', ShuPeriodResource::class, 'edit'],
        // Jurnal pembalik yang dibuat dari halaman Jurnal menunjuk jurnal aslinya.
        'journal_entry' => ['Jurnal asal', 'journal_number', JournalEntryResource::class, 'view'],
    ];

    /** Nama jenis dokumennya; null untuk jurnal yang dibuat manual. */
    public static function label(JournalEntry $journal): ?string
    {
        if ($journal->reference_type === 'loan_provision') {
            return 'Penyisihan pinjaman (PPAP)';
        }

        return $journal->reference_id === null ? null : (self::TYPES[$journal->reference_type][0] ?? null);
    }

    /**
     * Nomor dokumennya, atau #id bila dokumennya tidak bernomor.
     *
     * @param  iterable<JournalEntry>  $siblings  Jurnal lain di halaman yang sama, dibaca sekaligus.
     */
    public static function number(JournalEntry $journal, iterable $siblings = []): ?string
    {
        if (self::label($journal) === null || $journal->reference_type === 'loan_provision') {
            return self::label($journal);
        }

        $column = self::TYPES[$journal->reference_type][1];
        $document = self::document($journal, $siblings);

        return match (true) {
            $document === null && $column !== null => "#{$journal->reference_id} (sudah dihapus)",
            $column !== null && filled($document->getAttribute($column)) => (string) $document->getAttribute($column),
            default => "#{$journal->reference_id}",
        };
    }

    /** @param  iterable<JournalEntry>  $siblings */
    public static function url(JournalEntry $journal, iterable $siblings = []): ?string
    {
        [, $column, $resource, $page] = self::TYPES[$journal->reference_type] ?? [null, null, null, null];
        $document = $resource === null || $journal->reference_id === null ? null : self::document($journal, $siblings);

        if (! $document || (method_exists($document, 'trashed') && $document->trashed())) {
            return null;
        }

        if ($page === null) {
            $number = $document->getAttribute($column);

            // Daftar simpanan terbuka di tab "Menunggu" bila ada antrean, padahal yang berjurnal sudah selesai.
            $tab = $resource === SavingTransactionResource::class ? ['tab' => 'all'] : [];

            return filled($number) && $resource::canViewAny() ? $resource::getUrl('index', ['search' => $number, ...$tab]) : null;
        }

        $isAllowed = $page === 'edit' ? $resource::canEdit($document) : $resource::canView($document);

        return $isAllowed ? $resource::getUrl($page, ['record' => $document]) : null;
    }

    /** @param  iterable<JournalEntry>  $siblings */
    private static function document(JournalEntry $journal, iterable $siblings): ?Model
    {
        if (! $journal->relationLoaded(self::RELATION)) {
            $journals = collect(iterator_to_array($siblings, false))
                ->push($journal)
                ->filter(fn (JournalEntry $row): bool => $row->reference_type === $journal->reference_type && ! $row->relationLoaded(self::RELATION));
            $model = $journal->reference_type === 'journal_entry' ? JournalEntry::class : $journal->reference_type;
            $query = in_array(SoftDeletes::class, class_uses_recursive($model), true) ? $model::withTrashed() : $model::query();
            $documents = $query->whereKey($journals->pluck('reference_id')->filter()->unique()->all())->get()->keyBy(fn (Model $row) => $row->getKey());

            foreach ($journals as $row) {
                $document = $documents->get($row->reference_id);
                // Dokumen koperasi lain tidak pernah ditampilkan.
                $isOwn = $document && (int) ($document->getAttribute('cooperative_id') ?? $row->cooperative_id) === (int) $row->cooperative_id;
                $row->setRelation(self::RELATION, $isOwn ? $document : null);
            }
        }

        return $journal->getRelation(self::RELATION);
    }
}
