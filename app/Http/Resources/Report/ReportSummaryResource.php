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
            'members' => $this->resource['members'],
            'savings' => $this->resource['savings'],
            'cooperative' => $this->resource['cooperative'],
            'ad' => $this->resource['ad'],
            'art' => $this->resource['art'],
        ];
    }
}
