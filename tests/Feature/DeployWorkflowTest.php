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
