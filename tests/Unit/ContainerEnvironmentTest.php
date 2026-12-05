<?php

use Symfony\Component\Process\Process;

/**
 * docker/check-env.sh runs before anything else in the container: a production start
 * with the public key from compose.yaml (or none, or debug on) must not come up.
 *
 * @param  array<string, string>  $env
 */
function checkEnv(array $env): Process
{
    $process = new Process(['sh', dirname(__DIR__, 2).'/docker/check-env.sh'], null, $env + ['APP_ENV' => false, 'APP_KEY' => false, 'APP_DEBUG' => false]);
    $process->run();

    return $process;
}

it('refuses production with the public compose key, no key or debug on', function (array $env) {
    $process = checkEnv($env);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->not->toBe('');
})->with([
    'compose key' => [['APP_ENV' => 'production', 'APP_KEY' => 'base64:dG9ycXVlLWxvY2FsLXN0YWNrLW9ubHktZG9udC11c2U=']],
    'empty key' => [['APP_ENV' => 'production', 'APP_KEY' => '']],
    'no APP_ENV means production' => [['APP_KEY' => '']],
    'debug on' => [['APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)), 'APP_DEBUG' => 'true']],
]);

it('starts production with a key of its own and the local stack with the compose key', function (array $env) {
    expect(checkEnv($env)->getExitCode())->toBe(0);
})->with([
    'own key' => [['APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32))]],
    'local stack' => [['APP_ENV' => 'local', 'APP_KEY' => 'base64:dG9ycXVlLWxvY2FsLXN0YWNrLW9ubHktZG9udC11c2U=', 'APP_DEBUG' => 'true']],
]);

it('is wired into the image entrypoint', function () {
    $root = dirname(__DIR__, 2);

    expect(file_get_contents($root.'/docker/entrypoint.sh'))->toContain("\ncheck-env\n")
        ->and(file_get_contents($root.'/Dockerfile'))->toContain('COPY docker/check-env.sh /usr/local/bin/check-env');
});
