<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use App\Support\ApiResponder;
use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\Header;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Melengkapi operasi dengan hal yang tidak terbaca Scramble: envelope error beserta
 * daftar `code`, header Idempotency-Key, rate limit, dan unduhan berkas.
 *
 * Respons error bawaan Scramble diganti seluruhnya karena bentuknya berbeda dari
 * kontrak {@see ApiResponder}.
 */
class ApiOperationTransformer implements OperationTransformer
{
    public function __construct(private readonly ErrorCodeAnalyzer $analyzer) {}

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $middleware = array_values(array_filter($routeInfo->route->gatherMiddleware(), 'is_string'));
        $action = $routeInfo->isClassBased()
            ? new ReflectionMethod((string) $routeInfo->className(), (string) $routeInfo->methodName())
            : null;

        $errors = $action !== null
            ? $this->analyzer->analyze((string) $routeInfo->className(), $action->getName())
            : [];

        $notes = [];

        if (in_array('auth:sanctum', $middleware, true)) {
            $errors[401][] = 'unauthenticated';
        }

        if (in_array('member.exists', $middleware, true)) {
            $errors[404][] = 'member_not_found';
            $notes[] = 'Memerlukan data anggota (verifikasi anggota sudah dilakukan).';
        }

        if ($action !== null && $this->usesFormRequest($action)) {
            $errors[422][] = 'validation_failed';
        }

        if ($routeInfo->route->parameterNames() !== [] && ! isset($errors[404])) {
            $errors[404][] = 'not_found';
        }

        $idempotency = collect($middleware)->first(fn (string $item): bool => str_starts_with($item, 'idempotency:'));

        if ($idempotency !== null) {
            $isRequired = str_starts_with($idempotency, 'idempotency:required');
            $this->addIdempotencyHeader($operation, $isRequired);

            if ($isRequired) {
                $errors[422][] = 'idempotency_key_required';
            }

            $errors[422][] = 'validation_failed';
            $errors[409][] = 'idempotency_key_conflict';
            $errors[409][] = 'idempotency_in_progress';
        }

        $limits = $this->rateLimits($middleware);

        if ($limits !== []) {
            $errors[429][] = 'too_many_requests';
            $notes[] = 'Rate limit: '.implode(', ', $limits).'.';
        }

        $errors[500][] = 'server_error';

        $this->replaceErrorResponses($operation, $errors);

        if ($action !== null && str_contains((string) $action->getReturnType(), StreamedResponse::class)) {
            $this->documentDownload($operation);
        }

        $this->describe($operation, $notes);
    }

    private function usesFormRequest(ReflectionMethod $action): bool
    {
        foreach ($action->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                return true;
            }
        }

        return false;
    }

    private function addIdempotencyHeader(Operation $operation, bool $isRequired): void
    {
        $header = Parameter::make('Idempotency-Key', 'header')
            ->setSchema(Schema::fromType((new StringType)->setMax(100)))
            ->required($isRequired)
            ->description('Kunci unik per aksi pengguna (UUID/ULID, maksimal 100 karakter). Kirim ulang key yang sama saat retry; respons ulang ditandai header `Idempotency-Replayed: true`.');

        $operation->addParameters([$header]);
    }

    /**
     * @param  list<string>  $middleware
     * @return list<string>
     */
    private function rateLimits(array $middleware): array
    {
        $limiter = app(RateLimiter::class);
        $limits = [];

        foreach ($middleware as $item) {
            if (! str_starts_with($item, 'throttle:')) {
                continue;
            }

            $name = Str::after($item, 'throttle:');
            $resolver = $limiter->limiter($name);

            if ($resolver === null) {
                continue;
            }

            // Satu pembatas bisa punya beberapa aturan (misalnya per IP dan per identitas).
            foreach (Arr::wrap($resolver(Request::create('/'))) as $limit) {
                $window = $limit->decaySeconds === 60 ? 'menit' : "{$limit->decaySeconds} detik";
                $limits[] = "{$limit->maxAttempts} permintaan per {$window} (`{$name}`)";
            }
        }

        return $limits;
    }

    /**
     * @param  array<int, array<int, string>>  $errors
     */
    private function replaceErrorResponses(Operation $operation, array $errors): void
    {
        $responses = $this->successResponses($operation);

        ksort($errors);

        foreach ($errors as $status => $codes) {
            $codes = array_values(array_unique($codes));
            sort($codes);

            $responses[] = Response::make($status)
                ->setDescription(implode(', ', array_map(fn (string $code): string => "`{$code}`", $codes)))
                ->setContent('application/json', Schema::fromType($this->errorSchema($status, $codes)));
        }

        $operation->responses = $responses;
    }

    /**
     * @return list<Response|Reference>
     */
    private function successResponses(Operation $operation): array
    {
        return array_values(array_filter($operation->responses ?? [], function (Response|Reference $response): bool {
            $response = $response instanceof Reference ? $response->resolve() : $response;

            return $response instanceof Response && (int) $response->code < 400;
        }));
    }

    /**
     * @param  list<string>  $codes
     */
    private function errorSchema(int $status, array $codes): ObjectType
    {
        $success = new BooleanType;
        $success->example(false);

        $code = new StringType;
        $code->enum($codes);

        $schema = new ObjectType;
        $schema->addProperty('success', $success);
        $schema->addProperty('message', new StringType);
        $schema->addProperty('code', $code);

        if ($status === 422) {
            $fieldMessages = new ArrayType;
            $fieldMessages->setItems(new StringType);

            $errors = new ObjectType;
            $errors->additionalProperties($fieldMessages);
            $errors->setDescription('Pesan kesalahan per field.');

            $schema->addProperty('errors', $errors);
        }

        $schema->setRequired(['success', 'message', 'code']);

        return $schema;
    }

    private function documentDownload(Operation $operation): void
    {
        $file = new StringType;
        $file->format('binary');

        $download = Response::make(200)
            ->setDescription('Berkas PDF.')
            ->setContent('application/pdf', Schema::fromType($file))
            ->addHeader('Content-Disposition', new Header(schema: Schema::fromType(new StringType)));

        $errorResponses = array_filter(
            $operation->responses ?? [],
            fn (Response|Reference $response): bool => $response instanceof Response && (int) $response->code >= 400,
        );

        $operation->responses = [$download, ...array_values($errorResponses)];
    }

    /**
     * @param  list<string>  $notes
     */
    private function describe(Operation $operation, array $notes): void
    {
        $operation->summary($this->withoutLegacyRouteLines($operation->summary));
        $description = $this->withoutLegacyRouteLines($operation->description);
        $method = strtoupper($operation->method);

        if (in_array($method, ['PUT', 'PATCH'], true) && isset($operation->requestBodyObject->content['multipart/form-data'])) {
            $notes[] = "Saat mengirim berkas (`multipart/form-data`), gunakan method `POST` dengan field `_method={$method}` karena PHP tidak membaca multipart pada {$method}.";
        }

        $operation->description(trim(implode("\n\n", array_filter([$description, ...$notes]))));
    }

    /**
     * Docblock controller menyebut path alias lama (`GET /api/...`) yang menyesatkan di dokumentasi v1.
     */
    private function withoutLegacyRouteLines(string $text): string
    {
        return trim((string) preg_replace('/^[ \t]*(GET|POST|PUT|PATCH|DELETE) \/api\S*[ \t\r]*$/m', '', $text));
    }
}
