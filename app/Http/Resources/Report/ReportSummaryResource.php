<?php

declare(strict_types=1);

namespace App\Http\Resources\Report;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class ReportSummaryResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var array{total: int, male: int, female: int} */
            'members' => $this->resource['members'],
            /** @var array{total: float, by_type: list<array{id: int, code: string, name: string, total_balance: float}>} */
            'savings' => $this->resource['savings'],
            /** @var array{id: int, name: string, legal_number: string|null, address: string|null, phone: string|null, email: string|null, established_date: string|null, logo: string|null} */
            'cooperative' => $this->resource['cooperative'],
            /** @var array{file_exists: bool, file_url: string|null, file_name: string|null} */
            'ad' => $this->resource['ad'],
            /** @var array{file_exists: bool, file_url: string|null, file_name: string|null} */
            'art' => $this->resource['art'],
        ];
    }
}
