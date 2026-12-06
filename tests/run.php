<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ApiException.php';
require_once __DIR__ . '/../src/Authenticator.php';

use SecureFileApi\ApiException;
use SecureFileApi\Authenticator;

$passed = 0;
$failed = 0;
$test = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try { $fn(); $passed++; echo "PASS: {$name}\n"; }
    catch (Throwable $e) { $failed++; echo "FAIL: {$name}: {$e->getMessage()}\n"; }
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
$test('missing key is rejected', static function () use ($auth): void {
    try { $auth->authenticate(null); } catch (ApiException $e) { if ($e->httpStatus === 401) return; throw $e; }
    throw new RuntimeException('Expected 401');
});
$test('wrong key is rejected', static function () use ($auth): void {
    try { $auth->authenticate('Bearer ' . str_repeat('z', 50)); } catch (ApiException $e) { if ($e->httpStatus === 401) return; throw $e; }
    throw new RuntimeException('Expected 401');
});
$test('permission is enforced', static function () use ($auth): void {
    try { $auth->requirePermission(['permissions' => []], 'files:write'); } catch (ApiException $e) { if ($e->httpStatus === 403) return; throw $e; }
    throw new RuntimeException('Expected 403');
});

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
