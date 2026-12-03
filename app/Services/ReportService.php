<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cooperative;
use App\Repositories\Contracts\ReportRepositoryInterface;
use App\Support\MediaUrl;
use Illuminate\Support\Facades\Storage;

class ReportService
{
    public function __construct(
        private readonly ReportRepositoryInterface $reportRepository,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Cooperative $cooperative): array
    {
        return [
            'members' => $this->reportRepository->activeMemberSummary((int) $cooperative->id),
            'savings' => $this->reportRepository->savingsSummary((int) $cooperative->id),
            'cooperative' => [
                'id' => $cooperative->id,
                'name' => $cooperative->name,
                'legal_number' => $cooperative->legal_number,
                'address' => $cooperative->address,
                'phone' => $cooperative->phone,
                'email' => $cooperative->email,
                'established_date' => $cooperative->established_date?->format('Y-m-d'),
                'logo' => MediaUrl::fromKey($cooperative->logo),
            ],
            'ad' => $this->fileMetadata($cooperative->legalDocumentPath('ad')),
            'art' => $this->fileMetadata($cooperative->legalDocumentPath('art')),
        ];
    }

    /**
     * @return array{file_exists: bool, file_url: string|null, file_name: string|null}
     */
    private function fileMetadata(?string $key): array
    {
        $exists = filled($key) && Storage::disk('s3')->exists($key);

        return [
            'file_exists' => $exists,
            'file_url' => $exists ? MediaUrl::fromKey($key) : null,
            'file_name' => filled($key) ? basename($key) : null,
        ];
    }
}
