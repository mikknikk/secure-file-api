<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ApiException.php';
require_once __DIR__ . '/../src/Authenticator.php';

use SecureFileApi\\ApiException;
use SecureFileApi\\Authenticator;

$passed = 0;
$failed = 0;
$test = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try { $fn(); $passed++; echo "PASS: {$name}\\n"; }
    catch (Throwable $e) { $failed++; echo "FAIL: {$name}: {$e->getMessage()}\\n"; }
};
$expectStatus = static function (callable $fn, int $status): void {
    try { $fn(); } catch (ApiException $e) {
        if ($e->httpStatus === $status) return;
        throw $e;
    }
    throw new RuntimeException("Expected HTTP {$status}");
};

$key = 'test-key-' . str_repeat('x', 40);
$auth = new Authenticator([[
    'id' => 'test-integration',
    'sha256' => hash('sha256', $key),
    'permissions' => ['files:write'],
    'enabled' => true,
]]);

$test('valid bearer key authenticates', static function () use ($auth, $key): void {
    if ($auth->authenticate('Bearer ' . $key)['id'] !== 'test-integration') throw new RuntimeException('Unexpected identity');
});
$test('missing key is rejected', static function () use ($auth, $expectStatus): void {
    $expectStatus(static fn () => $auth->authenticate(null), 401);
});
$test('wrong key is rejected', static function () use ($auth, $expectStatus): void {
    $expectStatus(static fn () => $auth->authenticate('Bearer ' . str_repeat('z', 50)), 401);
});
$test('malformed bearer header is rejected', static function () use ($auth, $expectStatus): void {
    $expectStatus(static fn () => $auth->authenticate('Basic ' . str_repeat('z', 50)), 401);
});
$test('short bearer token is rejected', static function () use ($auth, $expectStatus): void {
    $expectStatus(static fn () => $auth->authenticate('Bearer short'), 401);
});
$test('disabled key is rejected', static function () use ($key, $expectStatus): void {
    $disabled = new Authenticator([[
        'id' => 'disabled',
        'sha256' => hash('sha256', $key),
        'permissions' => ['files:write'],
        'enabled' => false,
    ]]);
    $expectStatus(static fn () => $disabled->authenticate('Bearer ' . $key), 401);
});
$test('permission is enforced', static function () use ($auth, $expectStatus): void {
    $expectStatus(static fn () => $auth->requirePermission(['permissions' => []], 'files:write'), 403);
});

echo "\\n{$passed} passed, {$failed} failed\\n";
exit($failed === 0 ? 0 : 1);
