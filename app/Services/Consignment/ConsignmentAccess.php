<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Models\ConsignmentEntry;
use App\Models\ConsignmentReturn;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Product;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Support\SafePermission;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pintu masuk fitur konsinyasi: nama izin, saklar per koperasi, serta toko dan penitip yang boleh dipakai.
 */
class ConsignmentAccess
{
    /** Menerima titipan dan menghitung sisa barang. */
    public const PERMISSION_RECEIVE = 'Receive:Consignment';

    /** Mendaftarkan barang titipan dan supplier, serta mengatur harga jual dan bagian penitip. */
    public const PERMISSION_MANAGE_TERMS = 'ManageTerms:Consignment';

    /** Mencatat Retur Konsinyasi, termasuk langsung dari kasir. */
    public const PERMISSION_RETURN = 'Return:Consignment';

    public const PERMISSION_SETTLE = 'Settle:Consignment';

    public const PERMISSION_CANCEL_SETTLEMENT = 'CancelSettlement:Consignment';

    public const PERMISSION_VIEW_REPORT = 'ViewReport:Consignment';

    /** @throws RuntimeException */
    public function authorize(User $actor, string $permission): void
    {
        if (! SafePermission::userCanAny($actor, [$permission])) {
            throw new RuntimeException('Anda tidak memiliki izin untuk tindakan ini. Hubungi Ketua untuk mengaturnya di menu Peran.');
        }
    }

    public function enabledFor(?int $cooperativeId): bool
    {
        return $cooperativeId !== null
            && (bool) Cooperative::query()->whereKey($cooperativeId)->value('consignment_enabled');
    }

    /** @throws RuntimeException */
    public function assertEnabled(int $cooperativeId): void
    {
        if (! $this->enabledFor($cooperativeId)) {
            throw new RuntimeException('Konsinyasi belum dinyalakan untuk koperasi ini.');
        }
    }

    /**
     * Nyalakan atau matikan fitur. Tidak bisa dimatikan selama masih ada barang titipan di toko, barang retur yang
     * belum diambil, atau hak penitip yang belum dibayar, karena layarnya ikut hilang.
     *
     * @throws RuntimeException
     */
    public function setEnabled(Cooperative $cooperative, bool $enabled): void
    {
        DB::transaction(function () use ($cooperative, $enabled): void {
            Cooperative::query()->whereKey($cooperative->id)->lockForUpdate()->firstOrFail();

            if ($enabled && ! Store::official()->where('cooperative_id', $cooperative->id)->exists()) {
                throw new RuntimeException('Toko resmi koperasi ini belum diatur, padahal barang titipan dijual di toko resmi.');
            }

            if (! $enabled && ($obstacle = $this->openObligation((int) $cooperative->id)) !== null) {
                throw new RuntimeException("Konsinyasi belum bisa dimatikan: {$obstacle}");
            }

            $cooperative->forceFill(['consignment_enabled' => $enabled])->save();
        });
    }

    /** Toko resmi koperasi, satu-satunya tempat barang titipan dijual di tahap 1. */
    public function officialStore(int $cooperativeId): Store
    {
        return Store::official()->where('cooperative_id', $cooperativeId)->first()
            ?? throw new RuntimeException('Toko resmi koperasi belum diatur.');
    }

    /** @throws RuntimeException */
    public function assertCanConsign(Supplier $supplier, int $cooperativeId): void
    {
        if ((int) $supplier->cooperative_id !== $cooperativeId || ! $supplier->is_active) {
            throw new RuntimeException('Penitip ini nonaktif, sehingga tidak dapat menitipkan barang. Aktifkan terlebih dahulu di menu Penitip.');
        }
    }

    /** Alasan anggota ini belum boleh keluar atau dihapus karena titipannya; null bila tidak ada. */
    public function memberObligation(int $memberId): ?string
    {
        $suppliers = Supplier::query()->where('member_id', $memberId)->select('id');

        if (Product::query()->consigned()->whereIn('supplier_id', $suppliers)->where('stock_quantity', '>', 0)->exists()) {
            return 'masih ada barang titipannya di toko';
        }

        if (ConsignmentReturn::query()->whereIn('supplier_id', $suppliers)->where('status', ConsignmentReturn::STATUS_WAITING)->exists()) {
            return 'masih ada barang retur yang belum diambil';
        }

        $unpaid = round((float) ConsignmentEntry::query()->unpaid()->whereIn('supplier_id', $suppliers)->sum('amount'), 2);

        return match (true) {
            $unpaid > 0 => 'hak titipannya Rp'.number_format($unpaid, 0, ',', '.').' belum dibayar',
            $unpaid < 0 => 'masih ada potongan titipan Rp'.number_format(-$unpaid, 0, ',', '.').' yang belum diselesaikan',
            default => null,
        };
    }

    /** @throws RuntimeException */
    public function assertMemberCanBeDeleted(Member $member): void
    {
        Member::withTrashed()->whereKey($member->id)->lockForUpdate()->first();
        $obstacle = $this->memberObligation((int) $member->id);

        if ($obstacle !== null) {
            throw new RuntimeException("Anggota belum bisa dihapus karena {$obstacle}.");
        }
    }

    private function openObligation(int $cooperativeId): ?string
    {
        if (Product::query()->consigned()->where('cooperative_id', $cooperativeId)->where('stock_quantity', '>', 0)->exists()) {
            return 'masih ada barang titipan di toko. Hitung dan kembalikan dulu.';
        }

        if (ConsignmentReturn::query()->where('cooperative_id', $cooperativeId)->where('status', ConsignmentReturn::STATUS_WAITING)->exists()) {
            return 'masih ada barang retur yang belum diambil penitip.';
        }

        $hasUnpaidSupplier = ConsignmentEntry::query()
            ->unpaid()
            ->where('cooperative_id', $cooperativeId)
            ->groupBy('supplier_id')
            ->havingRaw('SUM(amount) <> 0')
            ->select('supplier_id')
            ->exists();

        return $hasUnpaidSupplier ? 'masih ada hak penitip yang belum dibayar.' : null;
    }
}
