<?php

/**
 * Simulasi callback payment VA BTN (lokal).
 *
 * Usage:
 *   php test_btn_va_callback.php
 *   php test_btn_va_callback.php 3
 *   php test_btn_va_callback.php SAV417841682954
 *
 * Argumen opsional: session id ATAU external_trx_id.
 * Tanpa argumen: ambil session pending terbaru.
 */

use App\Models\PaymentGatewaySession;
use App\Models\SavingTransaction;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

echo "Simulasi BTN VA Payment Callback (lokal)...\n\n";

$arg = $argv[1] ?? null;

$sessionQuery = PaymentGatewaySession::query()
    ->where('provider', 'btn')
    ->where('channel', 'virtual_account');

if ($arg !== null) {
    if (ctype_digit((string) $arg)) {
        $session = (clone $sessionQuery)->whereKey((int) $arg)->first();
    } else {
        $session = (clone $sessionQuery)->where('external_trx_id', $arg)->first();
    }
} else {
    $session = (clone $sessionQuery)
        ->pending()
        ->latest('id')
        ->first();
}

if (! $session) {
    echo "FAILED: Session tidak ditemukan.\n";
    echo "Buat VA dulu, lalu jalankan ulang. Contoh: php test_btn_va_callback.php 3\n";
    exit(1);
}

echo "Session:\n";
echo "  id                 : {$session->id}\n";
echo "  status             : {$session->status}\n";
echo "  va_strategy        : {$session->va_strategy}\n";
echo "  virtual_account_no : {$session->external_order_id}\n";
echo "  trx_id             : {$session->external_trx_id}\n";
echo "  customer_no        : {$session->customer_no}\n";
echo "  amount             : {$session->amount}\n";
echo "  payable            : {$session->payable_type}#{$session->payable_id}\n\n";

if ($session->status !== PaymentGatewaySession::STATUS_PENDING) {
    echo "WARNING: Session status bukan pending (sekarang: {$session->status}).\n";
    echo "Callback tetap dikirim untuk uji idempotency.\n\n";
}

$paymentRequestId = 'LOCAL-PREQ-'.now()->format('YmdHis').'-'.$session->id;
$amountFormatted = number_format((float) $session->amount, 2, '.', '');
$partnerServiceId = (string) ($session->partner_service_id ?: '96663');

$payload = [
    'partnerServiceId' => $partnerServiceId,
    'customerNo' => (string) $session->customer_no,
    'virtualAccountNo' => (string) $session->external_order_id,
    'virtualAccountName' => 'JOHN DOE',
    'trxId' => (string) $session->external_trx_id,
    'paymentRequestId' => $paymentRequestId,
    'paidAmount' => [
        'value' => $amountFormatted,
        'currency' => 'IDR',
    ],
    'totalAmount' => [
        'value' => $amountFormatted,
        'currency' => 'IDR',
    ],
    'trxDateTime' => now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
    'referenceNo' => 'BTN-LOCAL-'.random_int(100000000, 999999999),
    'journalNum' => (string) random_int(100000, 999999),
    'flagAdvise' => 'N',
    'additionalInfo' => (object) [],
];

$callbackPath = '/api/snap/v1/transfer-va/payment';

echo "POST {$callbackPath} (internal app handle)\n";
echo 'paymentRequestId: '.$paymentRequestId."\n\n";

try {
    $request = Request::create(
        $callbackPath,
        'POST',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_TIMESTAMP' => now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
            'HTTP_X_PARTNER_ID' => (string) config('services.btn.api_key'),
            'HTTP_CHANNEL_ID' => (string) config('services.btn.channel_id', '02030'),
        ],
        json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    );

    $response = $app->handle($request);
    $body = $response->getContent();
    $json = json_decode($body, true);

    echo 'HTTP status : '.$response->getStatusCode()."\n";
    echo "Response    :\n";
    echo json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n\n";

    $session->refresh();
    echo "Session setelah callback:\n";
    echo "  status  : {$session->status}\n";
    echo '  paid_at : '.($session->paid_at?->toDateTimeString() ?? '-')."\n";

    $payable = $session->payable;
    if ($payable instanceof SavingTransaction) {
        echo "  saving_transaction.confirmation_status : {$payable->confirmation_status}\n";
    }

    $ok = $response->getStatusCode() < 300
        && (($json['responseCode'] ?? null) === '2002500')
        && $session->status === PaymentGatewaySession::STATUS_PAID;

    if ($ok) {
        echo "\nSUCCESS: Callback lokal diproses & session paid.\n";
        exit(0);
    }

    echo "\nFAILED: Cek response di atas dan storage/logs/laravel.log\n";
    exit(1);
} catch (Throwable $e) {
    echo "ERROR!\n";
    echo 'Message: '.$e->getMessage()."\n";
    echo 'File   : '.$e->getFile().':'.$e->getLine()."\n";
    exit(1);
}
