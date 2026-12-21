<?php

namespace App\Imports;

use App\Models\Cooperative;
use App\Services\SavingOpeningBalanceService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class SavingOpeningBalanceImport implements ToCollection, WithHeadingRow
{
    public int $accountCount = 0;

    public int $memberCount = 0;

    /** @var list<string> */
    public array $errors = [];

    public function __construct(private readonly Cooperative $cooperative) {}

    public function collection(Collection $rows): void
    {
        $service = app(SavingOpeningBalanceService::class);

        foreach ($rows as $index => $row) {
            try {
                $filled = $service->importRow($this->cooperative, $row->toArray());
            } catch (\Exception $exception) {
                $this->errors[] = 'Baris '.($index + 2).': '.$exception->getMessage();

                continue;
            }

            $this->accountCount += $filled;
            $this->memberCount += $filled > 0 ? 1 : 0;
        }
    }
}
