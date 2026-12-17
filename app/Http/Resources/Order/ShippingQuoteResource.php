<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Http\Resources\ApiJsonResource;
use Illuminate\Http\Request;

class ShippingQuoteResource extends ApiJsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{distance: float, base_fee: float, weight_fee: float, total_fee: float, breakdown: array<string, mixed>} $quote */
        $quote = $this->resource;

        return [
            /** @var float */
            'distance' => $quote['distance'],
            /** @var float */
            'base_fee' => $quote['base_fee'],
            /** @var float */
            'weight_fee' => $quote['weight_fee'],
            /** @var float */
            'total_fee' => $quote['total_fee'],
            /** @var array<string, mixed> */
            'breakdown' => $quote['breakdown'],
            'formatted' => [
                'distance' => number_format($quote['distance'], 2, ',', '.').' km',
                'base_fee' => 'Rp '.number_format($quote['base_fee'], 0, ',', '.'),
                'weight_fee' => 'Rp '.number_format($quote['weight_fee'], 0, ',', '.'),
                'total_fee' => 'Rp '.number_format($quote['total_fee'], 0, ',', '.'),
            ],
        ];
    }
}
