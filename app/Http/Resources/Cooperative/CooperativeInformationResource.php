<?php

declare(strict_types=1);

namespace App\Http\Resources\Cooperative;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class CooperativeInformationResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'profile' => $this->resource['profile'],
            'documents' => $this->resource['documents'],
            'officials' => $this->resource['officials'],
            'savings' => $this->resource['savings'],
            'members' => $this->resource['members'],
        ];
    }
}
