<?php
declare(strict_types=1);

use SecureFileApi\ApiException;
use SecureFileApi\Authenticator;
use SecureFileApi\FileReceiver;
use SecureFileApi\Http;
use SecureFileApi\RateLimiter;

require_once __DIR__ . '/../src/ApiException.php';
require_once __DIR__ . '/../src/Authenticator.php';
require_once __DIR__ . '/../src/RateLimiter.php';
require_once __DIR__ . '/../src/FileReceiver.php';
require_once __DIR__ . '/../src/Http.php';

$requestId = bin2hex(random_bytes(8));
header('X-Request-Id: ' . $requestId);

try {
    $configPath = getenv('SECURE_FILE_API_CONFIG');
    if (!is_string($configPath) || $configPath === '' || !is_file($configPath) || !is_readable($configPath)) {
        throw new ApiException(500, 'Server configuration is unavailable.', 'configuration_error');
    }
    $config = require $configPath;
    if (!is_array($config)) throw new ApiException(500, 'Server configuration is invalid.', 'configuration_error');

    $storage = $config['storage_path'] ?? null;
    if (!is_string($storage) || $storage === '') throw new ApiException(500, 'Storage is not configured.', 'configuration_error');
    if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
        throw new ApiException(500, 'Storage directory could not be created.', 'configuration_error');
    }
    $storageReal = realpath($storage);
    $publicReal = realpath(__DIR__);
    if ($storageReal === false || $publicReal === false || $storageReal === $publicReal
        || str_starts_with($storageReal . DIRECTORY_SEPARATOR, $publicReal . DIRECTORY_SEPARATOR)) {
        throw new ApiException(500, 'Storage must be outside the public directory.', 'configuration_error');
    }
    if (!is_writable($storageReal)) throw new ApiException(500, 'Storage is not writable.', 'configuration_error');

    if (($config['require_https'] ?? true) === true
        && (($_SERVER['HTTPS'] ?? '') !== 'on' && ($_SERVER['HTTPS'] ?? '') !== '1')) {
        throw new ApiException(400, 'HTTPS is required.', 'https_required');
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($method !== 'POST' || $path !== '/api/v1/files') {
        header('Allow: POST');
        throw new ApiException(404, 'Endpoint not found.', 'not_found');
    }

    $auth = new Authenticator($config['api_keys'] ?? []);
    $identity = $auth->authenticate(Http::header('Authorization'));
    $auth->requirePermission($identity, 'files:write');
    (new RateLimiter($storageReal, max(1, (int) ($config['rate_limit_per_minute'] ?? 20))))->consume($identity['id']);

    if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
        throw new ApiException(400, 'A single file field named "file" is required.', 'invalid_upload');
    }
    $receiver = new FileReceiver(
        $storageReal,
        max(1, (int) ($config['max_file_bytes'] ?? 10485760)),
        is_array($config['allowed_mime_types'] ?? null) ? $config['allowed_mime_types'] : []
    );
    $result = $receiver->receive($_FILES['file'], $identity['id']);
    Http::json(201, ['success' => true, 'request_id' => $requestId, 'file' => $result]);
} catch (ApiException $e) {
    error_log(sprintf('[secure-file-api] request=%s code=%s status=%d', $requestId, $e->errorCode, $e->httpStatus));
    Http::json($e->httpStatus, [
        'success' => false,
        'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()],
        'request_id' => $requestId,
    ]);
} catch (Throwable $e) {
    error_log(sprintf('[secure-file-api] request=%s unexpected=%s', $requestId, get_class($e)));
    Http::json(500, [
        'success' => false,
        'error' => ['code' => 'internal_error', 'message' => 'An unexpected server error occurred.'],
        'request_id' => $requestId,
    ]);
}
