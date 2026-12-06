<?php
declare(strict_types=1);

/* Copy outside the web root. Never commit production credentials. */
return [
    'storage_path' => '/var/lib/secure-file-api',
    'max_file_bytes' => 10 * 1024 * 1024,
    'rate_limit_per_minute' => 20,
    'require_https' => true,
    'allowed_mime_types' => [
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'application/json' => 'json',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/zip' => 'zip',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ],
    // Generate with: php bin/generate-key.php. Store hashes only.
    'api_keys' => [
        /*
        [
            'id' => 'integration-name',
            'sha256' => 'REPLACE_WITH_64_CHARACTER_SHA256_HASH',
            'permissions' => ['files:write'],
            'enabled' => true,
        ],
        */
    ],
];
