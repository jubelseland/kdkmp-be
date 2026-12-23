<?php

namespace App\Filament\Resources\ShuAllocationSettings\Pages\Concerns;

use Filament\Notifications\Notification;

/** Persentase semua pos diisi di formulir yang sama dengan aturannya. */
trait SavesAllocationPercentages
{
    /** @var array<int|string, mixed> */
    protected array $percentages = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function takePercentages(array $data): array
    {
        $this->percentages = $data['allocations'] ?? [];
        unset($data['allocations']);

        $total = round(array_sum(array_map('floatval', $this->percentages)), 2);

        if ($total > 100) {
            Notification::make()
                ->title('Total persentase melebihi 100%')
                ->body("Total saat ini {$total}%. Kurangi ".round($total - 100, 2).'%.')
                ->danger()
                ->send();

            $this->halt();
        }

        return $data;
    }

    protected function savePercentages(): void
    {
        $this->getRecord()->syncPercentages($this->percentages);
    }
}
