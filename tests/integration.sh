#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TMP="$(mktemp -d)"
PORT="${TEST_PORT:-18765}"
API_KEY="integration-test-key-0123456789-abcdefghijklmnopqrstuvwxyz"
HASH="$(printf '%s' "$API_KEY" | sha256sum | cut -d' ' -f1)"
STORAGE="$TMP/storage"
CONFIG="$TMP/config.php"
SERVER_LOG="$TMP/server.log"
UPLOAD="$TMP/hello.txt"

cleanup() {
  if [[ -n "${SERVER_PID:-}" ]]; then kill "$SERVER_PID" 2>/dev/null || true; fi
  rm -rf "$TMP"
}
trap cleanup EXIT

mkdir -m 700 "$STORAGE"
cat > "$CONFIG" <<PHP
<?php
return [
  'storage_path' => '$STORAGE',
  'max_file_bytes' => 1024,
  'rate_limit_per_minute' => 10,
  'require_https' => false,
  'allowed_mime_types' => ['text/plain' => 'txt'],
  'api_keys' => [[
    'id' => 'integration-test',
    'sha256' => '$HASH',
    'permissions' => ['files:write'],
    'enabled' => true,
  ]],
];
PHP
printf 'Secure File API integration test\n' > "$UPLOAD"

SECURE_FILE_API_CONFIG="$CONFIG" php -S "127.0.0.1:$PORT" -t "$ROOT/public" "$ROOT/public/index.php" >"$SERVER_LOG" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 50); do
  if curl --silent --output /dev/null "http://127.0.0.1:$PORT/api/v1/files"; then break; fi
  sleep 0.1
done

# Successful authenticated upload.
RESPONSE="$(curl --silent --show-error --write-out '\n%{http_code}' \
  -H "Authorization: Bearer $API_KEY" \
  -F "file=@$UPLOAD;type=text/plain" \
  "http://127.0.0.1:$PORT/api/v1/files")"
STATUS="${RESPONSE##*$'\n'}"
BODY="${RESPONSE%$'\n'*}"
[[ "$STATUS" == "201" ]] || { echo "Expected HTTP 201, got $STATUS: $BODY"; exit 1; }

FILE_ID="$(php -r '$j=json_decode($argv[1], true); echo $j["file"]["id"] ?? "";' "$BODY")"
[[ "$FILE_ID" =~ ^[a-f0-9]{32}$ ]] || { echo "Response did not contain a valid file id: $BODY"; exit 1; }
[[ -f "$STORAGE/$FILE_ID.txt" && -f "$STORAGE/$FILE_ID.json" ]] || { echo "Uploaded file and metadata were not both stored"; exit 1; }
cmp -s "$UPLOAD" "$STORAGE/$FILE_ID.txt" || { echo "Stored file content differs from upload"; exit 1; }

# Missing credentials must be rejected.
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  -F "file=@$UPLOAD;type=text/plain" "http://127.0.0.1:$PORT/api/v1/files")"
[[ "$STATUS" == "401" ]] || { echo "Expected HTTP 401 without credentials, got $STATUS"; exit 1; }

# Disallowed MIME type must be rejected.
printf '\\x00\\x01\\x02' > "$TMP/not-allowed.bin"
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  -H "Authorization: Bearer $API_KEY" \
  -F "file=@$TMP/not-allowed.bin;type=application/octet-stream" \
  "http://127.0.0.1:$PORT/api/v1/files")"
[[ "$STATUS" == "415" ]] || { echo "Expected HTTP 415 for disallowed type, got $STATUS"; exit 1; }

echo "PASS: authenticated upload stores exact bytes and metadata"
echo "PASS: missing API key is rejected (401)"
echo "PASS: disallowed MIME type is rejected (415)"
