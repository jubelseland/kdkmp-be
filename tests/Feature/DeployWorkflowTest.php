<?php

use Symfony\Component\Yaml\Yaml;

it('deploys the DIGIKOP server only from the dev branch', function () {
    $source = file_get_contents(base_path('.github/workflows/deploy-dev.yml'));
    $workflow = Yaml::parse($source);

    expect($workflow['on']['push']['branches'])->toBe(['dev'])
        ->and($workflow['env']['IMAGE_NAME'])->toBe('ghcr.io/jubelseland/digikop-cms')
        ->and($workflow['jobs']['build']['environment'])->toBe('staging')
        ->and($workflow['jobs']['deploy']['environment'])->toBe('staging')
        ->and($source)->toContain('/srv/platform/scripts/deploy/digikop-cms-staging.sh')
        ->and($source)->not->toContain('kdkmp');
});

it('ships a DIGIKOP server setup that matches the dev workflow', function () {
    $compose = Yaml::parseFile(base_path('deploy/server/compose.yml'));
    $script = file_get_contents(base_path('deploy/server/digikop-cms-staging.sh'));

    expect(array_keys($compose['services']))->toBe(['app', 'queue', 'scheduler'])
        ->and($compose['name'])->toBe('digikop-cms-staging')
        ->and($compose['services']['app']['container_name'])->toBe('digikop-cms-staging')
        ->and($script)->toContain('ghcr.io/jubelseland/digikop-cms:', 'migrate --isolated --force')
        ->and($script)->not->toContain('kdkmp', "\r");
});
