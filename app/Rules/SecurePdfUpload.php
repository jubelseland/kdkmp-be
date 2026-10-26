<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class SecurePdfUpload implements ValidationRule
{
    /**
     * Maximum file size in bytes (10MB for PDFs)
     */
    private const MAX_FILE_SIZE = 10 * 1024 * 1024;

    /**
     * PDF magic bytes signature
     */
    private const PDF_MAGIC_BYTES = '%PDF-';

    /**
     * Dangerous PDF name tokens. PDF names are case-sensitive and end at a delimiter/whitespace,
     * so matching the full token avoids false positives from random bytes in compressed streams.
     */
    private const DANGEROUS_PATTERNS = [
        '/\/(?:JavaScript|JS|AA|OpenAction|Launch|EmbeddedFile|RichMedia|Flash)(?=[\x00\s()<>\[\]{}\/%])/',
    ];

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Fresh upload: validate contents. Stored path (string) on edit: allow.
        if ($value instanceof UploadedFile) {
            // continue below
        } elseif (is_string($value) && $value !== '') {
            return;
        } else {
            $fail('File upload tidak valid.');

            return;
        }

        // 1. Check file size (Livewire temp can be missing across replicas or after cleanup)
        try {
            $size = $value->getSize();
        } catch (\Throwable $e) {
            Log::warning('SecurePdfUpload: cannot read temporary upload', [
                'message' => $e->getMessage(),
            ]);
            $fail('File sementara tidak ditemukan di server. Silakan unggah ulang.');

            return;
        }

        if ($size > self::MAX_FILE_SIZE) {
            $fail('Ukuran file PDF maksimal 10MB.');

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

        // 4. Check for double extensions (e.g., file.php.pdf, file.html.pdf)
        if ($this->hasDoubleExtension($originalName)) {
            $fail('File dengan ekstensi ganda tidak diperbolehkan.');

            return;
        }

        // 5. Validate extension
        if ($extension !== 'pdf') {
            $fail('Hanya file PDF yang diperbolehkan.');

            return;
        }

        // 6. Validate MIME type
        $mimeType = $value->getMimeType();
        if ($mimeType !== 'application/pdf') {
            $fail('Tipe file harus berupa PDF.');

            return;
        }

        // 7. Validate PDF magic bytes (file signature)
        if (! $this->validatePdfMagicBytes($value)) {
            $fail('File tidak valid atau rusak. Signature file tidak sesuai dengan PDF.');

            return;
        }

        // 8. Scan PDF content for dangerous patterns
        if ($this->containsDangerousContent($value)) {
            $fail('File PDF mengandung konten berbahaya (JavaScript, Auto-Action, dll) dan tidak dapat diunggah.');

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
     * Validate PDF magic bytes (file signature)
     */
    private function validatePdfMagicBytes(UploadedFile $file): bool
    {
        $handle = method_exists($file, 'readStream') ? $file->readStream() : @fopen($file->getRealPath(), 'rb');
        if (! $handle) {
            return false;
        }

        // Read first 5 bytes
        $fileHeader = fread($handle, 5);
        fclose($handle);

        if ($fileHeader === false) {
            return false;
        }

        // Check if file starts with %PDF-
        return str_starts_with($fileHeader, self::PDF_MAGIC_BYTES);
    }

    /**
     * Scan PDF content for dangerous patterns
     */
    private function containsDangerousContent(UploadedFile $file): bool
    {
        $content = method_exists($file, 'get') ? $file->get() : @file_get_contents($file->getRealPath());

        if ($content === false) {
            return true; // If we can't read the file, consider it dangerous
        }

        // Check for dangerous patterns in PDF
        foreach (self::DANGEROUS_PATTERNS as $pattern) {
            if (preg_match($pattern, $content)) {
                return true;
            }
        }

        return false;
    }
}
