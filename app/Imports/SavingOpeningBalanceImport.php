<?php

namespace App\Imports;

use App\Models\Cooperative;
use App\Services\SavingOpeningBalanceService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SavingOpeningBalanceImport implements ToCollection, WithHeadingRow, WithMultipleSheets
{
    public int $accountCount = 0;

    public int $memberCount = 0;

    /** @var list<string> */
    public array $errors = [];

    /** @var array{rows: list<array{number: ?string, name: string, amounts: array<string, float>}>, totals: array<string, float>, errors: list<string>, warnings: list<string>}|null */
    public ?array $preview = null;

    /** Diisi tanggal cut-off untuk pratinjau: berkas hanya diperiksa, tidak disimpan. */
    public function __construct(private readonly Cooperative $cooperative, private readonly ?CarbonInterface $previewCutoff = null) {}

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
        $service = app(SavingOpeningBalanceService::class);

        if ($this->previewCutoff) {
            $this->preview = $service->preview($this->cooperative, $rows->map(fn (Collection $row): array => $row->toArray()), $this->previewCutoff);

            return;
        }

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
