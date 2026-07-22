<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Courier;

use App\Exceptions\CourierOperationException;
use App\Http\Controllers\Api\Courier\Concerns\ResolvesAuthenticatedCourier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\IndexCourierEducationContentRequest;
use App\Http\Requests\Courier\UpdateFcmTokenRequest;
use App\Http\Resources\Courier\CourierEducationContentResource;
use App\Http\Resources\Courier\CourierProfileResource;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Services\CourierService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class CourierProfileController extends Controller
{
    use ApiResponse;
    use ResolvesAuthenticatedCourier;

    public function __construct(
        private readonly CourierRepositoryInterface $courierRepository,
        private readonly CourierService $courierService,
    ) {}

    public function profile(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $courier->getOrCreateWallet();
            $courier->load('wallet');

            return $this->resourceResponse(
                new CourierProfileResource($courier),
                'Data profil berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil data profil', $e);
        }
    }

    public function toggleAvailability(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $courier = $this->courierService->toggleAvailability($courier);
            $status = $courier->is_available ? 'online' : 'offline';
            $message = $courier->is_available
                ? 'Anda sekarang online dan dapat menerima orderan'
                : 'Anda sekarang offline dan tidak akan menerima orderan baru';

            return $this->successResponse(
                [
                    'is_available' => $courier->is_available,
                    'status' => $status,
                ],
                $message,
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengubah status ketersediaan', $e);
        }
    }

    public function getStatistics(): JsonResponse
    {
        try {
            $courier = $this->requireCourier();

            return $this->successResponse(
                $this->courierRepository->getCourierStatistics((int) $courier->id),
                'Statistik berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil statistik', $e);
        }
    }

    public function updateFcmToken(UpdateFcmTokenRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $this->courierService->updateFcmToken($courier, $request->validated());

            return $this->successResponse(null, 'FCM token updated for courier');
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengupdate FCM token', $e);
        }
    }

    public function getEducationContents(IndexCourierEducationContentRequest $request): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $filters = $request->filters();
            $contents = $this->courierRepository->getPaginatedEducationContents(
                (int) $courier->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'education_contents' => CourierEducationContentResource::collection($contents),
                ],
                $contents,
                'Daftar konten edukasi berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar konten edukasi', $e);
        }
    }

    public function getEducationContentDetail(string $id): JsonResponse
    {
        try {
            $courier = $this->requireCourier();
            $content = $this->courierRepository->findPublishedEducationContent(
                (int) $id,
                (int) $courier->cooperative_id,
            );

            if (! $content) {
                throw CourierOperationException::educationNotFound();
            }

            return $this->resourceResponse(
                new CourierEducationContentResource($content),
                'Detail konten edukasi berhasil diambil',
            );
        } catch (CourierOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail konten edukasi', $e);
        }
    }
}
