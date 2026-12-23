<?php

namespace App\Imports;

use App\Models\ShuPeriod;
use App\Services\ShuMigrationContributionService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ShuMigrationContributionImport implements ToCollection, WithHeadingRow, WithMultipleSheets
{
    /** @var array{members: int, trade: float, loan_interest: float, errors: list<string>, rows: list<array<string, mixed>>} */
    public array $result = ['members' => 0, 'trade' => 0.0, 'loan_interest' => 0.0, 'errors' => [], 'rows' => []];

    public function __construct(private readonly ShuPeriod $period, private readonly bool $dryRun = false) {}

    /**
     * Hanya lembar isian; lembar Petunjuk tidak dibaca.
     *
     * @return array<int, self>
     */
    public function sheets(): array
    {
        return [0 => $this];
    }

    public function collection(Collection $rows): void
    {
        $this->result = app(ShuMigrationContributionService::class)->import(
            $this->period,
            $rows->map(fn (Collection $row): array => $row->toArray()),
            $this->dryRun
        );
    }
}
