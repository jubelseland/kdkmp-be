<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use App\Traits\ApiResponse;
use Dedoc\Scramble\Infer\Extensions\Event\MethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\MethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\ArrayItemType_;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\IntegerType;
use Dedoc\Scramble\Support\Type\KeyedArrayType;
use Dedoc\Scramble\Support\Type\Literal\LiteralBooleanType;
use Dedoc\Scramble\Support\Type\Literal\LiteralIntegerType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\Union;
use Illuminate\Http\JsonResponse;

/**
 * Mengajari Scramble bentuk envelope sukses dari trait {@see ApiResponse}.
 *
 * Tanpa ekstensi ini respons yang dibangun lewat trait terbaca sebagai string.
 * Bila method sukses di trait berubah, sesuaikan juga di sini.
 */
class ApiResponseTypeExtension implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return class_exists($type->name)
            && in_array(ApiResponse::class, class_uses_recursive($type->name), true);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        return match ($event->name) {
            'successResponse' => $this->envelope(
                $event->getArg('data', 0, new NullType),
                $event->getArg('code', 2, new LiteralIntegerType(200)),
            ),
            'resourceResponse' => $this->envelope(
                $event->getArg('resource', 0),
                $event->getArg('code', 2, new LiteralIntegerType(200)),
            ),
            'createdResponse' => $this->envelope(
                $event->getArg('data', 0, new NullType),
                new LiteralIntegerType(201),
            ),
            'paginatedSuccessResponse' => $this->envelope(
                $event->getArg('data', 0),
                $event->getArg('status', 3, new LiteralIntegerType(200)),
                isPaginated: true,
            ),
            'notFoundResponse' => $this->failure(404),
            'unauthorizedResponse' => $this->failure(401),
            'forbiddenResponse' => $this->failure(403),
            'unprocessableResponse', 'validationErrorResponse' => $this->failure(422),
            'errorResponse' => $this->failure(400),
            'serverErrorResponse' => $this->failure(500),
            default => null,
        };
    }

    /**
     * Ditandai sebagai respons error agar tidak terbaca sebagai sukses; rincian
     * error ditulis ulang oleh {@see ApiOperationTransformer}.
     */
    private function failure(int $status): Generic
    {
        $body = new KeyedArrayType([
            new ArrayItemType_('success', new LiteralBooleanType(false)),
            new ArrayItemType_('message', new StringType),
        ]);

        return new Generic(JsonResponse::class, [$body, new LiteralIntegerType($status), new KeyedArrayType]);
    }

    private function envelope(Type $data, Type $status, bool $isPaginated = false): Generic
    {
        $items = [
            new ArrayItemType_('success', new LiteralBooleanType(true)),
            new ArrayItemType_('message', new StringType),
        ];

        if (! $data instanceof NullType) {
            $items[] = new ArrayItemType_('data', $data);
        }

        if ($isPaginated) {
            $items[] = new ArrayItemType_('meta', new KeyedArrayType([
                new ArrayItemType_('pagination', new KeyedArrayType([
                    new ArrayItemType_('current_page', new IntegerType),
                    new ArrayItemType_('last_page', new IntegerType),
                    new ArrayItemType_('per_page', new IntegerType),
                    new ArrayItemType_('total', new IntegerType),
                    new ArrayItemType_('from', $this->nullable(new IntegerType)),
                    new ArrayItemType_('to', $this->nullable(new IntegerType)),
                ])),
            ]));
            $items[] = new ArrayItemType_('links', new KeyedArrayType([
                new ArrayItemType_('first', $this->nullable(new StringType)),
                new ArrayItemType_('last', $this->nullable(new StringType)),
                new ArrayItemType_('prev', $this->nullable(new StringType)),
                new ArrayItemType_('next', $this->nullable(new StringType)),
            ]));
        }

        return new Generic(JsonResponse::class, [new KeyedArrayType($items), $status, new KeyedArrayType]);
    }

    private function nullable(Type $type): Type
    {
        return Union::wrap([$type, new NullType]);
    }
}
