<?php

declare(strict_types=1);

namespace App\Http\Resources;

use DateTimeInterface;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class ApiJsonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function resolve($request = null): array
    {
        /** @var array<string, mixed> $data */
        $data = parent::resolve($request);

        return $this->normalizeDates($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeDates(array $data): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = $this->normalizeValue($value);
        }

        return $data;
    }

    protected function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            if (method_exists($value, 'toISOString')) {
                /** @var string $iso */
                $iso = $value->toISOString();

                return $iso;
            }

            return $value->format(DATE_ATOM);
        }

        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->normalizeValue($v);
            }

            return $value;
        }

        return $value;
    }
}
