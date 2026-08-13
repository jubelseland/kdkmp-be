<?php

namespace App\Console\Commands;

use App\Services\Simkopdes\SimkopdesCrypto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class SimkopdesDecryptFile extends Command
{
    protected $signature = 'simkopdes:decrypt-file
                            {path : Path to file containing base64 ciphertext (relative to storage/app or absolute)}
                            {--output= : Write decrypted JSON to this path instead of stdout}
                            {--limit=0 : If JSON is a list, only show first N items (0 = all)}';

    protected $description = 'Decrypt a SIMKOPDES base64 ciphertext file (e.g. API response data field)';

    public function handle(): int
    {
        try {
            $path = $this->resolvePath((string) $this->argument('path'));

            if (! File::isFile($path)) {
                $this->error("File not found: {$path}");

                return self::FAILURE;
            }

            $ciphertext = trim(File::get($path));
            if ($ciphertext === '') {
                $this->error('File is empty.');

                return self::FAILURE;
            }

            $crypto = SimkopdesCrypto::fromConfig();
            $plaintext = $crypto->decryptString($ciphertext);
            $decoded = json_decode($plaintext, true);

            if (! is_array($decoded)) {
                $this->error('Decrypted content is not valid JSON.');

                return self::FAILURE;
            }

            $limit = (int) $this->option('limit');
            if ($limit > 0) {
                $decoded = $this->limitPayload($decoded, $limit);
            }

            $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($pretty === false) {
                $this->error('Failed encoding decrypted JSON.');

                return self::FAILURE;
            }

            $outputPath = $this->option('output');
            if (is_string($outputPath) && $outputPath !== '') {
                $resolvedOutput = $this->resolvePath($outputPath);
                File::ensureDirectoryExists(dirname($resolvedOutput));
                File::put($resolvedOutput, $pretty);
                $this->info("Written to: {$resolvedOutput}");

                return self::SUCCESS;
            }

            $this->line($pretty);

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function resolvePath(string $path): string
    {
        if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:\\\\/', $path) === 1) {
            return $path;
        }

        return storage_path('app/'.ltrim($path, '/'));
    }

    /**
     * @param  array<mixed>  $decoded
     * @return array<mixed>
     */
    private function limitPayload(array $decoded, int $limit): array
    {
        if (array_is_list($decoded)) {
            return array_slice($decoded, 0, $limit);
        }

        if (isset($decoded['data']) && is_array($decoded['data']) && array_is_list($decoded['data'])) {
            $decoded['data'] = array_slice($decoded['data'], 0, $limit);

            return $decoded;
        }

        return $decoded;
    }
}
