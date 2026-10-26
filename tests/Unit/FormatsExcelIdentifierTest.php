<?php

use App\Exports\Concerns\FormatsExcelIdentifier;

it('mengembalikan nik dan telepon sebagai teks murni tanpa tanda petik', function (): void {
    $exporter = new class
    {
        use FormatsExcelIdentifier;

        protected function textColumns(): array
        {
            return [];
        }

        public function format(mixed $value): string
        {
            return $this->asExcelText($value);
        }
    };

    expect($exporter->format('3201234567890123'))->toBe('3201234567890123')
        ->and($exporter->format(null))->toBe('')
        ->and($exporter->format(''))->toBe('');
});
