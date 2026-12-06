<?php
declare(strict_types=1);

$key = rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
echo "API key (show only to the intended integration; it cannot be recovered):\n";
echo $key . "\n\n";
echo "SHA-256 hash to place in config/config.php:\n";
echo hash('sha256', $key) . "\n";
