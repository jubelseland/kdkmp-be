<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Enums\SupplierType;
use App\Models\Member;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Data supplier (penitip). Yang boleh mengubahnya sama dengan yang boleh mendaftarkan barang titipan. */
class SupplierService
{
    public function __construct(private readonly ConsignmentAccess $access) {}

    /**
     * Tambah atau ubah supplier. Hanya perorangan yang bisa ditautkan ke anggota. Bila No. KTP-nya sama dengan anggota
     * aktif, tautannya dibuat otomatis, supaya tanda anggotanya benar walau lupa dicentang.
     *
     * @param  array<string, mixed>  $data  type, identity_number, name, phone, email, member_id
     *
     * @throws RuntimeException
     */
    public function save(int $cooperativeId, array $data, User $actor, ?Supplier $supplier = null): Supplier
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_MANAGE_TERMS);
        $this->access->assertEnabled($cooperativeId);

        if ($supplier && (int) $supplier->cooperative_id !== $cooperativeId) {
            throw new RuntimeException('Supplier tidak ditemukan.');
        }

        $type = ($data['type'] ?? null) instanceof SupplierType
            ? $data['type']
            : SupplierType::tryFrom((string) ($data['type'] ?? '')) ?? throw new RuntimeException('Pilih perorangan atau badan usaha.');
        $identity = $this->identity($data['identity_number'] ?? null, $type);
        $name = $this->required($data['name'] ?? null, 200, $type->nameLabel());
        $phone = $this->phone($data['phone'] ?? null);
        $email = $this->email($data['email'] ?? null, $type);

        return DB::transaction(function () use ($cooperativeId, $data, $supplier, $type, $identity, $name, $phone, $email): Supplier {
            $member = $type === SupplierType::Individual ? $this->linkedMember($cooperativeId, $data['member_id'] ?? null, $identity, $supplier) : null;
            $owner = Supplier::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('identity_number', $identity)
                ->when($supplier, fn ($query) => $query->whereKeyNot($supplier->id))
                ->first();

            if ($owner) {
                throw new RuntimeException("{$type->identityLabel()} {$identity} sudah terdaftar atas nama {$owner->name}.");
            }

            $supplier ??= new Supplier(['cooperative_id' => $cooperativeId, 'is_active' => true]);
            $supplier->fill([
                'type' => $type,
                'identity_number' => $identity,
                'name' => $name,
                'phone' => $phone,
                'email' => $email,
                'member_id' => $member?->id,
            ])->save();

            return $supplier->unsetRelation('member');
        });
    }

    /** Supplier nonaktif tidak bisa menitipkan barang baru; sisa barangnya tetap bisa dihitung dan dibayar. */
    public function setActive(Supplier $supplier, bool $active, User $actor): Supplier
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_MANAGE_TERMS);
        $supplier->update(['is_active' => $active]);

        return $supplier;
    }

    /** Anggota yang dipilih, atau yang No. KTP-nya sama bila tidak ada yang dipilih. */
    private function linkedMember(int $cooperativeId, mixed $memberId, string $identity, ?Supplier $supplier): ?Member
    {
        $chosen = $this->member($cooperativeId, $memberId, $supplier);
        $identityOwner = $this->memberByIdentity($cooperativeId, $identity);

        // Tautan yang salah orang membuat uangnya masuk ke Simpanan Sukarela anggota lain.
        if ($chosen && $identityOwner && ! $chosen->is($identityOwner)) {
            throw new RuntimeException("No. KTP {$identity} milik anggota {$identityOwner->full_name}, bukan {$chosen->full_name}. Perbaiki No. KTP atau pilihan anggotanya.");
        }

        $member = $chosen ?? $identityOwner;

        if ($member && (int) $supplier?->member_id !== (int) $member->id) {
            $duplicate = Supplier::query()
                ->where('member_id', $member->id)
                ->when($supplier, fn ($query) => $query->whereKeyNot($supplier->id))
                ->first();

            if ($duplicate) {
                throw new RuntimeException("Anggota {$member->full_name} sudah terdaftar sebagai supplier {$duplicate->name}. Pakai atau ubah supplier itu.");
            }
        }

        return $member;
    }

    private function member(int $cooperativeId, mixed $memberId, ?Supplier $supplier): ?Member
    {
        if (blank($memberId)) {
            return null;
        }

        // Tautan lama tetap boleh disimpan walau anggotanya sudah keluar.
        return Member::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('membership_status', 'active')->whereNull('deleted_at'))
                ->when($supplier?->member_id, fn ($query, $linkedId) => $query->orWhere('id', $linkedId)))
            ->find($memberId) ?? throw new RuntimeException('Anggota yang dipilih tidak aktif di koperasi ini.');
    }

    private function memberByIdentity(int $cooperativeId, string $identity): ?Member
    {
        return Member::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('membership_status', 'active')
            ->where('nik', $identity)
            ->first();
    }

    private function identity(mixed $value, SupplierType $type): string
    {
        $digits = preg_replace('/[\s.\-]+/', '', (string) $value) ?? '';

        if ($digits === '') {
            throw new RuntimeException("{$type->identityLabel()} belum diisi.");
        }

        if (preg_match('/^\d{'.$type->identityLength().'}$/', $digits) !== 1) {
            throw new RuntimeException("{$type->identityLabel()} harus {$type->identityLength()} angka.");
        }

        return $digits;
    }

    private function phone(mixed $value): string
    {
        $phone = $this->required($value, 30, 'Nomor HP');

        if (preg_match('/^\+?[\d\s\-]{8,20}$/', $phone) !== 1) {
            throw new RuntimeException('Nomor HP belum benar. Contoh: 081234567890.');
        }

        return $phone;
    }

    /** Wajib untuk badan usaha; perorangan boleh mengosongkannya. */
    private function email(mixed $value, SupplierType $type): ?string
    {
        $label = $type === SupplierType::Business ? 'Email PIC' : 'Email';

        if ($type === SupplierType::Individual && blank($value)) {
            return null;
        }

        $email = $this->required($value, 255, $label);

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException("{$label} belum benar.");
        }

        return $email;
    }

    private function required(mixed $value, int $limit, string $label): string
    {
        $text = trim((string) $value);

        return $text === '' ? throw new RuntimeException("{$label} belum diisi.") : mb_substr($text, 0, $limit);
    }
}
