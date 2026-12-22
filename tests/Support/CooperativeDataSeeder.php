<?php

namespace Tests\Support;

use App\Enums\Affiliation;
use App\Models\Cooperative;
use App\Models\User;
use App\Services\CooperativeReset\CooperativeResetPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Mengisi satu baris di setiap tabel rencana reset berdasarkan skema, termasuk relasinya.
 */
class CooperativeDataSeeder
{
    public User $memberUser;

    private User $staffUser;

    /** @var array<string, int|string|null> */
    private array $ids = [];

    public function __construct(private Cooperative $cooperative)
    {
        $account = ['cooperative_id' => $cooperative->id, 'affiliation' => Affiliation::Cooperative];

        $this->memberUser = User::factory()->create($account);
        $this->staffUser = User::factory()->create($account);
    }

    public function seed(): void
    {
        $tables = array_keys((new CooperativeResetPlan($this->cooperative))->steps());

        foreach (array_reverse($tables) as $table) {
            if ($table !== 'users') {
                $this->insert($table);
            }
        }
    }

    private function insert(string $table): int|string|null
    {
        if (array_key_exists($table, $this->ids)) {
            return $this->ids[$table];
        }

        // Penanda agar relasi melingkar berhenti di sini.
        $this->ids[$table] = null;

        $foreignKeys = collect(Schema::getForeignKeys($table))
            ->mapWithKeys(fn (array $key): array => [$key['columns'][0] => $key['foreign_table']]);
        $overrides = $this->overrides($table);
        $values = [];

        foreach (Schema::getColumns($table) as $column) {
            $name = $column['name'];

            if ($column['auto_increment'] || $column['generation'] !== null) {
                continue;
            }

            if (array_key_exists($name, $overrides)) {
                $values[$name] = $overrides[$name];
            } elseif ($name === 'cooperative_id') {
                $values[$name] = $this->cooperative->id;
            } elseif ($foreignKeys->has($name)) {
                $parent = $foreignKeys[$name];

                if ($parent === 'users') {
                    $values[$name] = $this->staffUser->id;
                } elseif ($parent !== $table) {
                    $values[$name] = $this->insert($parent);
                }
            } elseif (! $column['nullable'] && $column['default'] === null) {
                $values[$name] = $this->valueFor($column);
            }
        }

        if (collect(Schema::getColumns($table))->contains(fn (array $column): bool => $column['auto_increment'])) {
            return $this->ids[$table] = DB::table($table)->insertGetId($values);
        }

        DB::table($table)->insert($values);

        return $this->ids[$table] = $values['id'] ?? null;
    }

    /**
     * Nilai yang tidak bisa disimpulkan dari skema.
     *
     * @return array<string, mixed>
     */
    private function overrides(string $table): array
    {
        $user = $this->memberUser;

        return match ($table) {
            'members', 'member_addresses', 'carts', 'orders', 'product_favorites' => ['user_id' => $user->id],
            'payment_gateway_sessions' => ['user_id' => $user->id, 'status' => 'failed'],
            'sessions' => ['id' => Str::random(40), 'user_id' => $user->id],
            'notifications' => ['notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id],
            'personal_access_tokens' => ['tokenable_type' => $user->getMorphClass(), 'tokenable_id' => $user->id],
            'breezy_sessions' => ['authenticatable_type' => $user->getMorphClass(), 'authenticatable_id' => $user->id],
            'simkopdes_outboxes' => [
                'related_type' => $this->cooperative->getMorphClass(),
                'related_id' => $this->cooperative->id,
                'status' => 'pending',
            ],
            default => [],
        };
    }

    /**
     * @param  array{name: string, type_name: string, type: string}  $column
     */
    private function valueFor(array $column): mixed
    {
        return match ($column['type_name']) {
            'enum' => Str::before(Str::after($column['type'], "'"), "'"),
            'int', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'float', 'double' => 1,
            'date' => now()->toDateString(),
            'datetime', 'timestamp' => now(),
            'time' => '08:00:00',
            'year' => 2026,
            'json' => '[]',
            default => $column['type_name'] === 'char' && $column['type'] === 'char(36)'
                ? (string) Str::uuid()
                : Str::random((int) min(8, Str::between($column['type'], '(', ')') ?: 8)),
        };
    }
}
