<?php

use Symfony\Component\Yaml\Yaml;

it('deploys the DIGIKOP dev server only from the dev branch', function () {
    $source = file_get_contents(base_path('.github/workflows/deploy-dev.yml'));
    $workflow = Yaml::parse($source);

    expect($workflow['on']['push']['branches'])->toBe(['dev'])
        ->and($workflow['env']['IMAGE_NAME'])->toBe('ghcr.io/jubelseland/digikop-cms')
        ->and($workflow['jobs']['build']['environment'])->toBe('digikop-dev')
        ->and($workflow['jobs']['deploy']['environment'])->toBe('digikop-dev')
        ->and($source)->not->toContain('kdkmp');
});

it('ships a DIGIKOP server setup that matches the dev workflow', function () {
    $compose = Yaml::parseFile(base_path('deploy/server/compose.yml'));
    $appEnv = file_get_contents(base_path('deploy/server/app.env.example'));
    $script = file_get_contents(base_path('deploy/server/digikop-cms-dev.sh'));

    expect(array_keys($compose['services']))->toContain('app', 'queue', 'scheduler', 'db', 'redis', 'minio')
        ->and($compose['x-app']['image'])->toStartWith('ghcr.io/jubelseland/digikop-cms:')
        ->and($appEnv)->toContain('APP_BRAND=digikop', 'FILESYSTEM_DISK=s3-proxy', 'BTN_VA_ENABLED=false')
        ->and($script)->toContain('set -euo pipefail', 'php artisan migrate --force')
        ->and($script)->not->toContain("\r");
});
