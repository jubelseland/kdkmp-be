<?php

namespace App\Services\CooperativeReset;

use App\Enums\Affiliation;
use App\Models\Cooperative;
use App\Models\SavingTransaction;
use App\Models\User;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Daftar data yang dihapus saat reset koperasi, berurutan dari anak ke induk.
 *
 * Setiap tabel di database wajib tercantum di sini atau di KEPT_TABLES.
 * Query memakai DB::table agar data yang sudah soft delete ikut terhitung.
 */
class CooperativeResetPlan
{
    /**
     * Tabel yang tidak disentuh: pengaturan koperasi, data bawaan sistem, jejak audit, dan infrastruktur.
     *
     * @var list<string>
     */
    public const KEPT_TABLES = [
        'activity_log', 'articles', 'btn_va_number_sequences', 'cache', 'cache_locks',
        'cooperative_bank_accounts', 'cooperative_business_activities', 'cooperative_document_types',
        'cooperative_documents', 'cooperative_monitoring_finding_submissions',
        'cooperative_monitoring_findings', 'cooperative_monitorings', 'cooperative_officials',
        'cooperative_performance_assessments', 'cooperative_performance_scores',
        'cooperative_period_snapshots', 'cooperative_role', 'cooperatives', 'courier_education_contents',
        'delivery_settings', 'districts', 'exports', 'failed_import_rows', 'failed_jobs',
        'health_check_result_history_items', 'idempotency_requests', 'imports', 'job_batches', 'jobs',
        'migrations', 'model_has_permissions', 'model_has_roles', 'onboarding_conditions',
        'onboarding_flow_progress', 'onboarding_flows', 'onboarding_preferences',
        'onboarding_step_progress', 'onboarding_steps', 'password_reset_tokens',
        'payment_gateway_callback_events', 'payment_gateway_reconciliations', 'payment_methods',
        'permissions', 'printer_settings', 'program_types', 'provinces', 'regencies', 'reporting_periods',
        'role_has_permissions', 'roles', 'simkopdes_financial_account_mappings',
        'simkopdes_financial_accounts', 'simkopdes_national_products', 'villages',
    ];

    /**
     * Akun yang tercatat di kolom ini dianggap pernah bekerja sebagai petugas dan tidak dihapus.
     *
     * @var array<string, list<string>>
     */
    public const STAFF_FOOTPRINTS = [
        'saving_transactions' => ['processed_by'],
        'saving_withdrawals' => ['approved_by', 'disbursed_by'],
        'loan_payments' => ['processed_by'],
        'program_transactions' => ['processed_by'],
        'orders' => ['processed_by'],
        'pos_transactions' => ['cashier_id', 'refunded_by'],
        'pos_shifts' => ['cashier_id', 'closed_by'],
        'member_receivable_payments' => ['received_by', 'confirmed_by', 'cancelled_by'],
        'member_receivables' => ['over_limit_approved_by', 'cancelled_by', 'written_off_by'],
        'journal_entries' => ['posted_by', 'reversed_by'],
        'couriers' => ['user_id'],
        'consignment_terms' => ['changed_by'],
        'consignment_receipts' => ['received_by', 'cancelled_by'],
        'consignment_counts' => ['counted_by'],
        'consignment_settlements' => ['paid_by', 'cancelled_by'],
        'consignment_returns' => ['recorded_by', 'notified_by', 'resolved_by'],
        'users' => ['approved_by'],
        // Tabel berikut ikut terhapus oleh database jika akunnya dihapus.
        'articles' => ['author_id'],
        'courier_education_contents' => ['author_id'],
        'imports' => ['user_id'],
        'exports' => ['user_id'],
    ];

    /** @var list<int>|null */
    private ?array $memberOnlyUserIds = null;

    public function __construct(private Cooperative $cooperative) {}

    /**
     * Akun login yang hanya dipakai sebagai anggota koperasi ini.
     *
     * @return list<int>
     */
    public function memberOnlyUserIds(): array
    {
        if ($this->memberOnlyUserIds !== null) {
            return $this->memberOnlyUserIds;
        }

        $query = DB::table('users')
            ->whereIn('id', $this->memberUserIds())
            ->where('cooperative_id', $this->cooperative->id)
            ->where('affiliation', Affiliation::Cooperative->value)
            ->whereNotIn('id', DB::table('model_has_roles')
                ->where('model_type', (new User)->getMorphClass())
                ->select('model_id'))
            ->whereNotIn('id', DB::table('model_has_permissions')
                ->where('model_type', (new User)->getMorphClass())
                ->select('model_id'));

        foreach (self::STAFF_FOOTPRINTS as $table => $columns) {
            foreach ($columns as $column) {
                $query->whereNotIn('id', DB::table($table)->whereNotNull($column)->select($column));
            }
        }

        return $this->memberOnlyUserIds = $query->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * Akun anggota yang dipertahankan karena dipakai juga untuk hal lain.
     */
    public function keptMemberAccountCount(): int
    {
        $total = DB::table('users')->whereIn('id', $this->memberUserIds())->count();

        return $total - count($this->memberOnlyUserIds());
    }

    /**
     * Urutan entri adalah urutan hapus. Query dibuat baru setiap kali closure dipanggil.
     *
     * @return array<string, array{group: string, query: Closure(): Builder}>
     */
    public function steps(): array
    {
        $id = $this->cooperative->id;

        $own = fn (string $table): Closure => fn (): Builder => DB::table($table)->where('cooperative_id', $id);

        $childOf = fn (string $table, string $column, string $parent): Closure => fn (): Builder => DB::table($table)
            ->whereIn($column, DB::table($parent)->where('cooperative_id', $id)->select('id'));

        $ofUsers = fn (string $table, string $column, ?string $typeColumn = null): Closure => fn (): Builder => DB::table($table)
            ->whereIntegerInRaw($column, $this->memberOnlyUserIds())
            ->when($typeColumn, fn (Builder $query) => $query->where($typeColumn, (new User)->getMorphClass()));

        $groups = [
            // Antrean dibaca lebih dulu karena mencarinya lewat transaksi yang akan dihapus.
            'Antrean SIMKOPDES' => [
                'simkopdes_outboxes' => fn (): Builder => $this->pendingOutboxes(),
            ],
            'Akuntansi' => [
                'depreciation_entries' => $childOf('depreciation_entries', 'fixed_asset_id', 'fixed_assets'),
                'fixed_assets' => $own('fixed_assets'),
                'journal_entry_details' => $childOf('journal_entry_details', 'journal_entry_id', 'journal_entries'),
                'journal_entries' => $own('journal_entries'),
                'journal_failures' => $own('journal_failures'),
                'accounting_period_locks' => $own('accounting_period_locks'),
            ],
            'RAT' => [
                'rat_vote_receipts' => fn (): Builder => DB::table('rat_vote_receipts')
                    ->whereIn('rat_meeting_attendee_id', DB::table('rat_meeting_attendees')
                        ->whereIn('rat_meeting_id', DB::table('rat_meetings')->where('cooperative_id', $id)->select('id'))
                        ->select('id')),
                'rat_agenda_items' => $childOf('rat_agenda_items', 'rat_meeting_id', 'rat_meetings'),
                'rat_meeting_materials' => $childOf('rat_meeting_materials', 'rat_meeting_id', 'rat_meetings'),
                'rat_meeting_attendees' => $childOf('rat_meeting_attendees', 'rat_meeting_id', 'rat_meetings'),
                'rat_meetings' => $own('rat_meetings'),
            ],
            'SHU' => [
                'shu_distributions' => $own('shu_distributions'),
                'shu_period_allocations' => $childOf('shu_period_allocations', 'shu_period_id', 'shu_periods'),
                'shu_periods' => $own('shu_periods'),
                'shu_allocation_items' => $childOf('shu_allocation_items', 'shu_allocation_setting_id', 'shu_allocation_settings'),
                'shu_allocation_settings' => $own('shu_allocation_settings'),
                'shu_allocation_types' => $own('shu_allocation_types'),
                'shu_migration_contributions' => $own('shu_migration_contributions'),
            ],
            'Kurir' => [
                'delivery_trackings' => $childOf('delivery_trackings', 'order_id', 'orders'),
                'courier_wallet_transactions' => $childOf('courier_wallet_transactions', 'courier_id', 'couriers'),
                'courier_wallets' => $own('courier_wallets'),
                'courier_withdrawals' => $own('courier_withdrawals'),
                'courier_bank_accounts' => $childOf('courier_bank_accounts', 'courier_id', 'couriers'),
                'couriers' => $own('couriers'),
            ],
            'Piutang anggota' => [
                'member_credit_payroll_items' => $childOf('member_credit_payroll_items', 'batch_id', 'member_credit_payroll_batches'),
                'member_credit_payroll_batches' => $own('member_credit_payroll_batches'),
                'member_receivable_allocations' => $childOf('member_receivable_allocations', 'member_receivable_id', 'member_receivables'),
                'member_receivable_payments' => $own('member_receivable_payments'),
                'member_receivables' => $own('member_receivables'),
                'member_credit_limit_changes' => $own('member_credit_limit_changes'),
                'member_credit_consents' => $own('member_credit_consents'),
            ],
            // Harus sebelum penjualan dan produk karena buku hak penitip merujuk keduanya.
            'Titipan anggota' => [
                'consignment_entries' => $own('consignment_entries'),
                'consignment_returns' => $own('consignment_returns'),
                'consignment_count_items' => $childOf('consignment_count_items', 'consignment_count_id', 'consignment_counts'),
                'consignment_counts' => $own('consignment_counts'),
                'consignment_settlements' => $own('consignment_settlements'),
            ],
            'Penjualan' => [
                'pos_transaction_details' => $childOf('pos_transaction_details', 'pos_transaction_id', 'pos_transactions'),
                'pos_transactions' => $own('pos_transactions'),
                'pos_shifts' => $own('pos_shifts'),
                'order_details' => $childOf('order_details', 'order_id', 'orders'),
                'orders' => $own('orders'),
                'carts' => fn (): Builder => DB::table('carts')->where(fn (Builder $query) => $query
                    ->whereIn('product_id', DB::table('products')->where('cooperative_id', $id)->select('id'))
                    ->orWhereIn('member_id', DB::table('members')->where('cooperative_id', $id)->select('id'))),
            ],
            'Produk dan toko' => [
                'product_favorites' => fn (): Builder => DB::table('product_favorites')->where(fn (Builder $query) => $query
                    ->whereIn('product_id', DB::table('products')->where('cooperative_id', $id)->select('id'))
                    ->orWhereIntegerInRaw('user_id', $this->memberOnlyUserIds())),
                'product_stock_layers' => $own('product_stock_layers'),
                'consignment_receipt_items' => $childOf('consignment_receipt_items', 'consignment_receipt_id', 'consignment_receipts'),
                'consignment_receipts' => $own('consignment_receipts'),
                'consignment_terms' => $own('consignment_terms'),
                'stock_movements' => $own('stock_movements'),
                'inventory_items' => $childOf('inventory_items', 'inventory_id', 'inventories'),
                'inventories' => $own('inventories'),
                'product_unit_tiers' => $childOf('product_unit_tiers', 'product_unit_id', 'product_units'),
                'product_units' => $own('product_units'),
                'product_category' => $childOf('product_category', 'product_id', 'products'),
                'products' => $own('products'),
                // Setelah barang dan catatan titipan, sebelum anggota.
                'suppliers' => $own('suppliers'),
                'product_categories' => $own('product_categories'),
                'stores' => $own('stores'),
            ],
            'Pembayaran' => [
                'saving_balance_payments' => $own('saving_balance_payments'),
                'payment_gateway_sessions' => $own('payment_gateway_sessions'),
            ],
            'Program' => [
                'program_transactions' => $own('program_transactions'),
                'program_obligations' => $own('program_obligations'),
                'program_accounts' => $own('program_accounts'),
                'program_package_variants' => $childOf('program_package_variants', 'program_package_id', 'program_packages'),
                'program_packages' => $own('program_packages'),
                'partners' => $own('partners'),
            ],
            'Pinjaman' => [
                'loan_payments' => $own('loan_payments'),
                'loan_schedules' => $own('loan_schedules'),
                'loans' => $own('loans'),
                'loan_types' => $own('loan_types'),
            ],
            'Simpanan' => [
                'saving_withdrawals' => $own('saving_withdrawals'),
                'saving_transactions' => $own('saving_transactions'),
                'saving_obligations' => $own('saving_obligations'),
                'saving_accounts' => $own('saving_accounts'),
                'saving_types' => $own('saving_types'),
                'saving_interest_runs' => $own('saving_interest_runs'),
            ],
            'Anggota' => [
                'member_resignations' => $own('member_resignations'),
                'member_documents' => $childOf('member_documents', 'member_id', 'members'),
                'member_bank_accounts' => $childOf('member_bank_accounts', 'member_id', 'members'),
                // Alamat milik akun yang dipertahankan harus dilepas dari anggota, bukan dihapus.
                'member_addresses' => fn (): Builder => $childOf('member_addresses', 'member_id', 'members')()
                    ->where(fn (Builder $query) => $query
                        ->whereNull('user_id')
                        ->orWhereIntegerInRaw('user_id', $this->memberOnlyUserIds())),
                'member_employments' => $childOf('member_employments', 'member_id', 'members'),
                'members' => $own('members'),
                // Setelah anggota karena data pegawai merujuk OPD.
                'agencies' => $own('agencies'),
            ],
            'Akun login anggota' => [
                'sessions' => $ofUsers('sessions', 'user_id'),
                'notifications' => $ofUsers('notifications', 'notifiable_id', 'notifiable_type'),
                'personal_access_tokens' => $ofUsers('personal_access_tokens', 'tokenable_id', 'tokenable_type'),
                'breezy_sessions' => $ofUsers('breezy_sessions', 'authenticatable_id', 'authenticatable_type'),
                'users' => $ofUsers('users', 'id'),
            ],
            'Bagan akun' => [
                'chart_of_accounts' => $own('chart_of_accounts'),
            ],
        ];

        $steps = [];

        foreach ($groups as $group => $tables) {
            foreach ($tables as $table => $query) {
                $steps[$table] = ['group' => $group, 'query' => $query];
            }
        }

        return $steps;
    }

    private function memberUserIds(): Builder
    {
        return DB::table('members')
            ->where('cooperative_id', $this->cooperative->id)
            ->whereNotNull('user_id')
            ->select('user_id');
    }

    private function pendingOutboxes(): Builder
    {
        return DB::table('simkopdes_outboxes')
            ->where('status', 'pending')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->where('related_type', $this->cooperative->getMorphClass())
                    ->where('related_id', $this->cooperative->id))
                ->orWhere(fn (Builder $query) => $query
                    ->where('related_type', (new SavingTransaction)->getMorphClass())
                    ->whereIn('related_id', DB::table('saving_transactions')
                        ->where('cooperative_id', $this->cooperative->id)
                        ->select('id'))));
    }
}
