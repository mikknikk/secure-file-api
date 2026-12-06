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
    if ($storageReal === false || $publicReal === false || $storageReal === DIRECTORY_SEPARATOR
        || $storageReal === $publicReal
        || str_starts_with($storageReal . DIRECTORY_SEPARATOR, $publicReal . DIRECTORY_SEPARATOR)) {
        throw new ApiException(500, 'Storage must be a dedicated directory outside the public directory.', 'configuration_error');
    }
    $storageMode = fileperms($storageReal);
    if ($storageMode === false || ($storageMode & 0077) !== 0) {
        throw new ApiException(500, 'Storage directory must not grant group or public access.', 'configuration_error');
    }
    if (!is_writable($storageReal)) throw new ApiException(500, 'Storage is not writable.', 'configuration_error');

    if (($config['require_https'] ?? true) === true
        && (($_SERVER['HTTPS'] ?? '') !== 'on' && ($_SERVER['HTTPS'] ?? '') !== '1')) {
        throw new ApiException(400, 'HTTPS is required.', 'https_required');
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($path !== '/api/v1/files') {
        throw new ApiException(404, 'Endpoint not found.', 'not_found');
    }
    if ($method !== 'POST') {
        header('Allow: POST');
        throw new ApiException(405, 'Only POST is allowed for this endpoint.', 'method_not_allowed');
    }

    $auth = new Authenticator($config['api_keys'] ?? []);
    $identity = $auth->authenticate(Http::header('Authorization'));
    $auth->requirePermission($identity, 'files:write');
    (new RateLimiter($storageReal, max(1, (int) ($config['rate_limit_per_minute'] ?? 20))))->consume($identity['id']);

    // PHP discards multipart fields entirely when post_max_size is exceeded.
    if (empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $postMax = trim((string) ini_get('post_max_size'));
        if (preg_match('/^(\d+)\s*([KMG])?$/i', $postMax, $parts)) {
            $limit = (int) $parts[1];
            $unit = strtoupper($parts[2] ?? '');
            $limit *= match ($unit) { 'K' => 1024, 'M' => 1048576, 'G' => 1073741824, default => 1 };
            if ($limit > 0 && (int) $_SERVER['CONTENT_LENGTH'] > $limit) {
                throw new ApiException(413, 'The request exceeds the server upload limit.', 'request_too_large');
            }
        }
    }

    $contentType = Http::header('Content-Type') ?? '';
    if (!preg_match('/^multipart\/form-data\s*;/i', $contentType)) {
        throw new ApiException(400, 'Content-Type must be multipart/form-data.', 'invalid_content_type');
    }
    if (count($_FILES) !== 1 || !isset($_FILES['file']) || !is_array($_FILES['file'])) {
        throw new ApiException(400, 'Exactly one file field named "file" is required.', 'invalid_upload');
    }
    $receiver = new FileReceiver(
        $storageReal,
        max(1, (int) ($config['max_file_bytes'] ?? 10485760)),
        is_array($config['allowed_mime_types'] ?? null) ? $config['allowed_mime_types'] : []
    );
    $result = $receiver->receive($_FILES['file'], $identity['id']);
    error_log(sprintf('[secure-file-api] request=%s sender=%s file=%s size=%d', $requestId, $identity['id'], $result['id'], $result['size_bytes']));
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
