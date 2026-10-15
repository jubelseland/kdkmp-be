<?php

use App\Rules\SecureMixedUpload;
use App\Rules\SecurePdfUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

function pdfWithBody(string $body): UploadedFile
{
    return UploadedFile::fake()->createWithContent(
        'dokumen.pdf',
        "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n{$body}\nendstream\nendobj\ntrailer\n<<>>\n%%EOF",
    );
}

/**
 * @return list<string> pesan error (kosong = lolos)
 */
function validateUpload(UploadedFile $file, object $rule): array
{
    return Validator::make(['file' => $file], ['file' => [$rule]])->errors()->all();
}

dataset('pdf rules', [
    'SecurePdfUpload' => fn (): SecurePdfUpload => new SecurePdfUpload,
    'SecureMixedUpload' => fn (): SecureMixedUpload => new SecureMixedUpload,
]);

it('menerima PDF yang byte kompresinya kebetulan memuat /JS atau /aa', function (object $rule): void {
    $compressedNoise = "x\x9c\xfb\xdf\xc1K\xe5\xf8/JS\xda\xca\x0f\xfd\x16sR/js`.0h/AAq\x01";

    expect(validateUpload(pdfWithBody($compressedNoise), $rule))->toBe([]);
})->with('pdf rules');

it('menolak PDF yang memuat aksi JavaScript sungguhan', function (object $rule, string $payload): void {
    expect(validateUpload(pdfWithBody($payload), $rule))->not->toBe([]);
})->with('pdf rules')->with([
    'JS literal' => '<< /S /JavaScript /JS (app.alert(1)) >>',
    'OpenAction' => '<< /OpenAction 5 0 R >>',
    'Auto Action' => '<< /AA << /O 6 0 R >> >>',
    'Launch' => '<< /S /Launch /F (cmd.exe) >>',
]);
