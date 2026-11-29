<?php

declare(strict_types=1);

namespace App\Support\ApiDocs;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * Menelusuri kode sumber satu aksi controller (beserta service, repository, dan
 * exception yang dipanggilnya) untuk mengumpulkan pasangan status HTTP + `code`
 * error yang mungkin dikembalikan.
 *
 * Penelusuran bersifat statis: hanya nilai literal yang terbaca, dan seluruh
 * cabang dianggap mungkin terjadi.
 */
class ErrorCodeAnalyzer
{
    private const MAX_DEPTH = 8;

    /**
     * Helper gagal pada trait ApiResponse dan ApiResponder: status tetap atau posisi
     * argumen status, posisi argumen code, serta code bawaan.
     *
     * @var array<string, array{status: int, statusPosition: int|null, codePosition: int, default: string|null}>
     */
    private const FAILURE_HELPERS = [
        'notFoundResponse' => ['status' => 404, 'statusPosition' => null, 'codePosition' => 1, 'default' => 'not_found'],
        'unauthorizedResponse' => ['status' => 401, 'statusPosition' => null, 'codePosition' => 1, 'default' => 'unauthenticated'],
        'forbiddenResponse' => ['status' => 403, 'statusPosition' => null, 'codePosition' => 1, 'default' => 'forbidden'],
        'unprocessableResponse' => ['status' => 422, 'statusPosition' => null, 'codePosition' => 2, 'default' => 'unprocessable'],
        'validationErrorResponse' => ['status' => 422, 'statusPosition' => null, 'codePosition' => 2, 'default' => 'validation_failed'],
        'validationFailed' => ['status' => 422, 'statusPosition' => null, 'codePosition' => 2, 'default' => 'validation_failed'],
        'errorResponse' => ['status' => 400, 'statusPosition' => 1, 'codePosition' => 3, 'default' => null],
        'failure' => ['status' => 400, 'statusPosition' => 1, 'codePosition' => 3, 'default' => null],
    ];

    /** @var array<string, array<int, ClassMethod>> */
    private array $parsedFiles = [];

    /** @var array<int, array<string, true>> */
    private array $codes = [];

    /** @var array<string, true> */
    private array $visited = [];

    /**
     * @return array<int, list<string>> status HTTP => daftar code
     */
    public function analyze(string $class, string $method): array
    {
        $this->codes = [];
        $this->visited = [];

        $this->walk($class, $method, [], 0);

        ksort($this->codes);

        return array_map(function (array $codes): array {
            $codes = array_keys($codes);
            sort($codes);

            return $codes;
        }, $this->codes);
    }

    /**
     * @param  array<array-key, mixed>  $arguments  Nilai literal argumen, berkunci posisi atau nama.
     */
    private function walk(string $class, string $method, array $arguments, int $depth): void
    {
        if ($depth > self::MAX_DEPTH || ! method_exists($class, $method)) {
            return;
        }

        $reflection = new ReflectionMethod($class, $method);
        $file = $reflection->getFileName();

        if ($file === false || ! str_starts_with($file, app_path())) {
            return;
        }

        $key = $class.'::'.$method.':'.json_encode($arguments);

        if (isset($this->visited[$key])) {
            return;
        }

        $this->visited[$key] = true;

        $node = $this->methodNode($file, (int) $reflection->getStartLine());

        if ($node === null) {
            return;
        }

        $bindings = [];

        foreach ($reflection->getParameters() as $parameter) {
            $position = $parameter->getPosition();
            $name = $parameter->getName();

            if (array_key_exists($name, $arguments)) {
                $bindings[$name] = $arguments[$name];
            } elseif (array_key_exists($position, $arguments)) {
                $bindings[$name] = $arguments[$position];
            } elseif ($parameter->isDefaultValueAvailable()) {
                $bindings[$name] = $parameter->getDefaultValue();
            }
        }

        $calls = (new NodeFinder)->find($node->stmts ?? [], fn (Node $child): bool => $child instanceof Expr\MethodCall
            || $child instanceof Expr\StaticCall
            || $child instanceof Expr\New_);

        foreach ($calls as $call) {
            if ($call instanceof Expr\New_) {
                $this->inspectException($call, $class, $reflection, $bindings);
            } elseif ($call instanceof Expr\StaticCall) {
                $this->inspectStaticCall($call, $class, $reflection, $bindings, $depth);
            } elseif ($call instanceof Expr\MethodCall) {
                $this->inspectMethodCall($call, $class, $bindings, $depth);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $bindings
     */
    private function inspectMethodCall(Expr\MethodCall $call, string $class, array $bindings, int $depth): void
    {
        if (! $call->name instanceof Node\Identifier || $call->isFirstClassCallable()) {
            return;
        }

        $method = $call->name->toString();

        if (in_array($method, ['findOrFail', 'firstOrFail'], true)) {
            $this->add(404, 'not_found');

            return;
        }

        $target = $call->var;

        if ($target instanceof Expr\Variable && $target->name === 'this') {
            if (isset(self::FAILURE_HELPERS[$method])) {
                $this->inspectFailureHelper($method, $call->getArgs(), $bindings);

                return;
            }

            $this->walk($class, $method, $this->evaluateArguments($call->getArgs(), $bindings), $depth + 1);

            return;
        }

        if ($target instanceof Expr\PropertyFetch
            && $target->var instanceof Expr\Variable
            && $target->var->name === 'this'
            && $target->name instanceof Node\Identifier
        ) {
            $dependency = $this->propertyClass($class, $target->name->toString());

            if ($dependency !== null) {
                $this->walk($dependency, $method, $this->evaluateArguments($call->getArgs(), $bindings), $depth + 1);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $bindings
     */
    private function inspectStaticCall(Expr\StaticCall $call, string $class, ReflectionMethod $caller, array $bindings, int $depth): void
    {
        if (! $call->class instanceof Name || ! $call->name instanceof Node\Identifier || $call->isFirstClassCallable()) {
            return;
        }

        $target = $this->resolveClassName($call->class, $class, $caller);
        $method = $call->name->toString();

        if (str_ends_with($target, '\\ApiResponder') && isset(self::FAILURE_HELPERS[$method])) {
            $this->inspectFailureHelper($method, $call->getArgs(), $bindings);

            return;
        }

        if (in_array($method, ['findOrFail', 'firstOrFail'], true)) {
            $this->add(404, 'not_found');

            return;
        }

        $this->walk($target, $method, $this->evaluateArguments($call->getArgs(), $bindings), $depth + 1);
    }

    /**
     * @param  array<int, Node\Arg>  $args
     * @param  array<string, mixed>  $bindings
     */
    private function inspectFailureHelper(string $method, array $args, array $bindings): void
    {
        $helper = self::FAILURE_HELPERS[$method];
        $values = $this->evaluateArguments($args, $bindings);
        $status = $helper['status'];
        $statusPosition = $helper['statusPosition'];

        if ($statusPosition !== null && isset($args[$statusPosition])) {
            $status = $values[$statusPosition] ?? null;
        }

        $codePosition = $helper['codePosition'];
        $code = $values[$codePosition] ?? $values['code'] ?? null;

        if ($code === null && ! isset($args[$codePosition])) {
            $code = $helper['default'];
        }

        if (is_int($status) && $status < 500 && is_string($code)) {
            $this->add($status, $code);
        }
    }

    /**
     * Membaca `new XxxException(...)` yang membawa properti `statusCode` dan `errorCode`.
     *
     * @param  array<string, mixed>  $bindings
     */
    private function inspectException(Expr\New_ $new, string $class, ReflectionMethod $caller, array $bindings): void
    {
        if (! $new->class instanceof Name) {
            return;
        }

        $target = $this->resolveClassName($new->class, $class, $caller);

        if (! str_starts_with($target, 'App\\Exceptions\\') || ! class_exists($target)) {
            return;
        }

        $constructor = (new ReflectionClass($target))->getConstructor();

        if ($constructor === null) {
            return;
        }

        $args = $new->getArgs();
        $values = $this->evaluateArguments($args, $bindings);
        $resolved = [];

        foreach ($constructor->getParameters() as $parameter) {
            $position = $parameter->getPosition();
            $name = $parameter->getName();

            if (array_key_exists($name, $values)) {
                $resolved[$name] = $values[$name];
            } elseif (array_key_exists($position, $values)) {
                $resolved[$name] = $values[$position];
            } elseif (! isset($args[$position]) && $parameter->isDefaultValueAvailable()) {
                $resolved[$name] = $parameter->getDefaultValue();
            }
        }

        $status = $resolved['statusCode'] ?? null;
        $code = $resolved['errorCode'] ?? null;

        if (is_int($status) && $status < 500 && is_string($code)) {
            $this->add($status, $code);
        }
    }

    /**
     * @param  array<int, Node\Arg>  $args
     * @param  array<string, mixed>  $bindings
     * @return array<array-key, mixed> Hanya argumen yang nilainya dapat ditentukan.
     */
    private function evaluateArguments(array $args, array $bindings): array
    {
        $values = [];

        foreach ($args as $position => $arg) {
            [$isKnown, $value] = $this->evaluate($arg->value, $bindings);

            if ($isKnown) {
                $values[$arg->name?->toString() ?? $position] = $value;
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $bindings
     * @return array{0: bool, 1: mixed}
     */
    private function evaluate(Expr $expr, array $bindings): array
    {
        if ($expr instanceof Scalar\String_ || $expr instanceof Scalar\Int_) {
            return [true, $expr->value];
        }

        if ($expr instanceof Expr\ConstFetch && strtolower($expr->name->toString()) === 'null') {
            return [true, null];
        }

        if ($expr instanceof Expr\Variable && is_string($expr->name) && array_key_exists($expr->name, $bindings)) {
            return [true, $bindings[$expr->name]];
        }

        return [false, null];
    }

    private function resolveClassName(Name $name, string $class, ReflectionMethod $caller): string
    {
        return match (strtolower($name->toString())) {
            'self' => $caller->getDeclaringClass()->getName(),
            'static' => $class,
            'parent' => (string) get_parent_class($class),
            default => ltrim($name->toString(), '\\'),
        };
    }

    private function propertyClass(string $class, string $property): ?string
    {
        $reflection = new ReflectionClass($class);

        if (! $reflection->hasProperty($property)) {
            return null;
        }

        $type = $reflection->getProperty($property)->getType();

        if (! $type instanceof ReflectionNamedType || ! str_starts_with($type->getName(), 'App\\')) {
            return null;
        }

        if (! interface_exists($type->getName())) {
            return $type->getName();
        }

        try {
            return get_class(app($type->getName()));
        } catch (Throwable) {
            return null;
        }
    }

    private function methodNode(string $file, int $startLine): ?ClassMethod
    {
        if (! isset($this->parsedFiles[$file])) {
            $statements = (new ParserFactory)->createForHostVersion()->parse((string) file_get_contents($file)) ?? [];
            $statements = (new NodeTraverser(new NameResolver))->traverse($statements);

            $this->parsedFiles[$file] = [];

            foreach ((new NodeFinder)->findInstanceOf($statements, ClassMethod::class) as $method) {
                $this->parsedFiles[$file][$method->getStartLine()] = $method;
            }
        }

        return $this->parsedFiles[$file][$startLine] ?? null;
    }

    private function add(int $status, string $code): void
    {
        $this->codes[$status][$code] = true;
    }
}
