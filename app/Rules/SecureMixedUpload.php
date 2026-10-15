<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class SecureMixedUpload implements ValidationRule
{
    /**
     * Allowed extensions (whitelist approach)
     */
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];

    /**
     * Maximum file size in bytes (10MB)
     */
    private const MAX_FILE_SIZE = 10 * 1024 * 1024;

    /**
     * Magic bytes signatures for validation
     */
    private const MAGIC_BYTES = [
        'jpg' => ["\xFF\xD8\xFF"],
        'jpeg' => ["\xFF\xD8\xFF"],
        'png' => ["\x89\x50\x4E\x47\x0D\x0A\x1A\x0A"],
        'gif' => ["\x47\x49\x46\x38\x37\x61", "\x47\x49\x46\x38\x39\x61"],
        'webp' => ["\x52\x49\x46\x46"],
        'pdf' => ['%PDF-'],
    ];

    /**
     * Dangerous patterns to detect in file content
     */
    private const DANGEROUS_PATTERNS = [
        '/<\?php/i',
        '/<script/i',
        '/<iframe/i',
        '/eval\(/i',
        '/base64_decode/i',
        '/system\(/i',
        '/exec\(/i',
        '/shell_exec/i',
        '/passthru/i',
        // PDF name tokens: case-sensitive and delimiter-terminated to avoid matching random bytes in compressed streams
        '/\/(?:JavaScript|JS|AA|OpenAction|Launch)(?=[\x00\s()<>\[\]{}\/%])/',
    ];

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Check if value is an UploadedFile
        if (! $value instanceof UploadedFile) {
            $fail('File upload tidak valid.');

            return;
        }

        // 1. Check file size (Livewire temp can be missing across replicas or after cleanup)
        try {
            $size = $value->getSize();
        } catch (\Throwable $e) {
            Log::warning('SecureMixedUpload: cannot read temporary upload', [
                'message' => $e->getMessage(),
            ]);
            $fail('File sementara tidak ditemukan di server. Silakan unggah ulang.');

            return;
        }

        if ($size > self::MAX_FILE_SIZE) {
            $fail('Ukuran file maksimal 10MB.');

            return;
        }

        // 2. Get original filename and extension
        $originalName = $value->getClientOriginalName();
        $extension = strtolower($value->getClientOriginalExtension());

        // 3. Block files without name (e.g., .htaccess, .env)
        if (empty($originalName) || str_starts_with($originalName, '.')) {
            $fail('Nama file tidak valid.');

            return;
        }

        // 4. Check for double extensions (e.g., file.php.jpg, file.html.pdf)
        if ($this->hasDoubleExtension($originalName)) {
            $fail('File dengan ekstensi ganda tidak diperbolehkan.');

            return;
        }

        // 5. Validate extension against whitelist
        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $fail('Hanya file gambar (JPG, PNG, GIF, WEBP) atau PDF yang diperbolehkan.');

            return;
        }

        // 6. Validate MIME type
        $mimeType = $value->getMimeType();
        $validMimeTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];

        if (! in_array($mimeType, $validMimeTypes, true)) {
            $fail('Tipe file harus berupa gambar atau PDF.');

            return;
        }

        // 7. Validate magic bytes (file signature)
        if (! $this->validateMagicBytes($value, $extension)) {
            $fail('File tidak valid atau rusak. Signature file tidak sesuai.');

            return;
        }

        // 8. Scan file content for dangerous patterns
        if ($this->containsDangerousContent($value, $size)) {
            $fail('File mengandung konten berbahaya dan tidak dapat diunggah.');

            return;
        }
    }

    /**
     * Check if filename has double extension
     */
    private function hasDoubleExtension(string $filename): bool
    {
        // Remove the last extension
        $nameWithoutExt = pathinfo($filename, PATHINFO_FILENAME);

        // Check if there's another extension before it
        $secondExtension = pathinfo($nameWithoutExt, PATHINFO_EXTENSION);

        // List of dangerous extensions
        $dangerousExtensions = [
            'php',
            'php3',
            'php4',
            'php5',
            'phtml',
            'pht',
            'phps',
            'html',
            'htm',
            'shtml',
            'shtm',
            'asp',
            'aspx',
            'jsp',
            'jspx',
            'cgi',
            'pl',
            'py',
            'sh',
            'bash',
            'exe',
            'dll',
            'com',
            'bat',
            'cmd',
            'js',
            'vbs',
            'wsf',
        ];

        return ! empty($secondExtension) && in_array(strtolower($secondExtension), $dangerousExtensions, true);
    }

    /**
     * Validate file magic bytes (file signature)
     */
    private function validateMagicBytes(UploadedFile $file, string $extension): bool
    {
        if (! isset(self::MAGIC_BYTES[$extension])) {
            return false;
        }

        $handle = method_exists($file, 'readStream') ? $file->readStream() : @fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            return false;
        }

        // Read first 16 bytes
        $fileHeader = fread($handle, 16);
        fclose($handle);

        if ($fileHeader === false) {
            return false;
        }

        // Check if file starts with any of the valid magic bytes for this extension
        foreach (self::MAGIC_BYTES[$extension] as $magicByte) {
            if (str_starts_with($fileHeader, $magicByte)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Scan file content for dangerous patterns
     * Only scans first 1MB to avoid performance issues
     */
    private function containsDangerousContent(UploadedFile $file, int $fileSize): bool
    {
        $extension = strtolower($file->getClientOriginalExtension());

        // Skip content scanning for binary image formats
        // Magic bytes validation is sufficient for these
        $binaryFormats = ['png', 'gif', 'webp'];
        if (in_array($extension, $binaryFormats, true)) {
            return false;
        }

        // Only scan JPG and PDF files
        // Only scan first 1MB for performance
        $maxScanSize = 1024 * 1024; // 1MB
        $scanSize = min($fileSize, $maxScanSize);

        $handle = method_exists($file, 'readStream') ? $file->readStream() : @fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            return true; // If we can't read the file, consider it dangerous
        }

        $content = fread($handle, $scanSize);
        fclose($handle);

        if ($content === false) {
            return true; // If we can't read the file, consider it dangerous
        }

        // Check for dangerous patterns
        foreach (self::DANGEROUS_PATTERNS as $pattern) {
            if (preg_match($pattern, $content)) {
                return true;
            }
        }

        return false;
    }
}
