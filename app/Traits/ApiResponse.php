<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

trait ApiResponse
{
  /**
   * Return a success JSON response
   *
   * @param mixed $data
   * @param string $message
   * @param int $code
   * @return JsonResponse
   */
  protected function successResponse($data = null, string $message = 'Success', int $code = 200): JsonResponse
  {
    $response = [
      'success' => true,
      'message' => $message,
    ];

    if ($data !== null) {
      $response['data'] = $data;
    }

    return response()->json($response, $code);
  }

  /**
   * Return a created JSON response (201)
   *
   * @param mixed $data
   * @param string $message
   * @return JsonResponse
   */
  protected function createdResponse($data = null, string $message = 'Resource created successfully'): JsonResponse
  {
    return $this->successResponse($data, $message, 201);
  }

  /**
   * Return an error JSON response
   *
   * @param string $message
   * @param int $code
   * @param mixed $errors
   * @return JsonResponse
   */
  protected function errorResponse(string $message = 'Error occurred', int $code = 400, $errors = null): JsonResponse
  {
    $response = [
      'success' => false,
      'message' => $message,
    ];

    if ($errors !== null) {
      $response['errors'] = $errors;
    }

    return response()->json($response, $code);
  }

  /**
   * Return a validation error JSON response (422)
   *
   * @param mixed $errors
   * @param string $message
   * @return JsonResponse
   */
  protected function validationErrorResponse($errors, string $message = 'Validation failed'): JsonResponse
  {
    return $this->errorResponse($message, 422, $errors);
  }

  /**
   * Return a not found JSON response (404)
   *
   * @param string $message
   * @return JsonResponse
   */
  protected function notFoundResponse(string $message = 'Resource not found'): JsonResponse
  {
    return $this->errorResponse($message, 404);
  }

  /**
   * Return an unauthorized JSON response (401)
   *
   * @param string $message
   * @return JsonResponse
   */
  protected function unauthorizedResponse(string $message = 'Unauthorized'): JsonResponse
  {
    return $this->errorResponse($message, 401);
  }

  /**
   * Return a forbidden JSON response (403)
   *
   * @param string $message
   * @return JsonResponse
   */
  protected function forbiddenResponse(string $message = 'Forbidden'): JsonResponse
  {
    return $this->errorResponse($message, 403);
  }

  /**
   * Return a server error JSON response (500)
   *
   * @param string $message
   * @param mixed $error
   * @return JsonResponse
   */
  protected function serverErrorResponse(string $message = 'Internal server error', $error = null): JsonResponse
  {
    return $this->errorResponse($message, 500, $error);
  }

  /**
   * Return a paginated JSON response
   *
   * @param ResourceCollection $collection
   * @param string $message
   * @param \Illuminate\Contracts\Pagination\LengthAwarePaginator|null $paginator
   * @return JsonResponse
   */
  protected function paginatedResponse(ResourceCollection $collection, string $message = 'Success', $paginator = null): JsonResponse
  {
    // If paginator is provided, use it for pagination metadata
    if ($paginator) {
      return response()->json([
        'success' => true,
        'message' => $message,
        'data' => $collection->resolve(),
        'pagination' => [
          'current_page' => $paginator->currentPage(),
          'last_page' => $paginator->lastPage(),
          'per_page' => $paginator->perPage(),
          'total' => $paginator->total(),
          'from' => $paginator->firstItem(),
          'to' => $paginator->lastItem(),
        ],
      ]);
    }

    // Fallback: try to get pagination from collection if it's a paginated resource collection
    return response()->json([
      'success' => true,
      'message' => $message,
      'data' => $collection->resolve(),
      'pagination' => [
        'current_page' => 1,
        'last_page' => 1,
        'per_page' => count($collection),
        'total' => count($collection),
      ],
    ]);
  }

  /**
   * Return a resource JSON response
   *
   * @param JsonResource $resource
   * @param string $message
   * @param int $code
   * @return JsonResponse
   */
  protected function resourceResponse(JsonResource $resource, string $message = 'Success', int $code = 200): JsonResponse
  {
    return response()->json([
      'success' => true,
      'message' => $message,
      'data' => $resource,
    ], $code);
  }
}
