<?php

use App\Exports\Concerns\FormatsExcelIdentifier;

it('memformat nik dan telepon sebagai teks excel', function (): void {
    $exporter = new class
    {
        use FormatsExcelIdentifier;

        public function format(mixed $value): string
        {
            return $this->asExcelText($value);
        }
    };

    expect($exporter->format('3201234567890123'))->toBe("'3201234567890123")
        ->and($exporter->format(null))->toBe('')
        ->and($exporter->format(''))->toBe('');
});
