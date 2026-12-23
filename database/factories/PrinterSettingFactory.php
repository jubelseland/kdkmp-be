<?php

namespace Database\Factories;

use App\Models\Cooperative;
use App\Models\PrinterSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PrinterSetting>
 */
class PrinterSettingFactory extends Factory
{
    protected $model = PrinterSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cooperative_id' => Cooperative::query()->value('id') ?? 1,
        ];
    }
}
