<?php

use App\Services\Simkopdes\SimkopdesHttpExceptionMapper;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;

it('maps cooperative not found to friendly message', function (): void {
    $mapper = new SimkopdesHttpExceptionMapper;

    $message = $mapper->fromHttpResponse(404, [
        'message' => 'Cooperative not found',
    ]);

    expect($message)->toContain('NIKOP')
        ->and($message)->not->toContain('HTTP request returned');
});

it('maps invalid partnership code to friendly message', function (): void {
    $mapper = new SimkopdesHttpExceptionMapper;

    $message = $mapper->fromHttpResponse(422, [
        'message' => 'Invalid partnership code',
    ], '', 'Verifikasi partnership gagal');

    expect($message)->toContain('Kode partnership')
        ->and($message)->not->toContain('HTTP request returned');
});

it('maps request exception instead of raw client text', function (): void {
    $mapper = new SimkopdesHttpExceptionMapper;

    $response = new Response(
        new GuzzleHttp\Psr7\Response(422, [], json_encode([
            'message' => 'Partnership not found',
        ], JSON_THROW_ON_ERROR)),
    );

    $exception = new RequestException($response);

    $message = $mapper->userMessage($exception, 'Verifikasi partnership gagal');

    expect($message)->toContain('Kode partnership')
        ->and($message)->not->toContain('HTTP request returned status code');
});

it('maps connection errors to friendly message', function (): void {
    $mapper = new SimkopdesHttpExceptionMapper;

    $message = $mapper->userMessage(new ConnectionException('Connection refused'));

    expect($message)->toContain('Tidak dapat terhubung');
});

it('preserves runtime validation messages from partnership service', function (): void {
    $mapper = new SimkopdesHttpExceptionMapper;

    $message = $mapper->userMessage(new RuntimeException('NIKOP koperasi belum diisi.'));

    expect($message)->toBe('NIKOP koperasi belum diisi.');
});
