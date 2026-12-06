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
  'rate_limit_per_minute' => 5,
  'require_https' => false,
  'allowed_mime_types' => ['text/plain' => 'txt'],
  'api_keys' => [
    [
      'id' => 'integration-test',
      'sha256' => '$HASH',
      'permissions' => ['files:write'],
      'enabled' => true,
    ],
    [
      'id' => 'no-write-permission',
      'sha256' => '$(printf '%s' 'no-write-permission-key-0123456789-abcdef' | sha256sum | cut -d' ' -f1)',
      'permissions' => [],
      'enabled' => true,
    ],
  ],
];
PHP
printf 'Secure File API integration test\n' > "$UPLOAD"

SECURE_FILE_API_CONFIG="$CONFIG" php -S "127.0.0.1:$PORT" -t "$ROOT/public" "$ROOT/public/index.php" >"$SERVER_LOG" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 50); do
  if curl --silent --output /dev/null "http://127.0.0.1:$PORT/api/v1/files"; then break; fi
  sleep 0.1
done

URL="http://127.0.0.1:$PORT/api/v1/files"

# An insecure storage directory is rejected, not silently chmodded.
chmod 0755 "$STORAGE"
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' "$URL")"
[[ "$STATUS" == "500" ]] || { echo "Expected HTTP 500 for permissive storage directory, got $STATUS"; exit 1; }
[[ "$(stat -c '%a' "$STORAGE")" == "755" ]] || { echo "Application unexpectedly changed storage directory permissions"; exit 1; }
chmod 0700 "$STORAGE"

# HTTPS enforcement must not trust a client-supplied forwarded-proto header.
sed -i "s/'require_https' => false/'require_https' => true/" "$CONFIG"
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' -H "Authorization: Bearer $API_KEY" -H 'X-Forwarded-Proto: https' -F "file=@$UPLOAD" "$URL")"
[[ "$STATUS" == "400" ]] || { echo "Expected HTTP 400 when HTTPS is absent, got $STATUS"; exit 1; }
sed -i "s/'require_https' => true/'require_https' => false/" "$CONFIG"

# Wrong methods and unknown paths are distinguished.
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' -X GET "$URL")"
[[ "$STATUS" == "405" ]] || { echo "Expected HTTP 405 for GET, got $STATUS"; exit 1; }
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' "$URL/extra")"
[[ "$STATUS" == "404" ]] || { echo "Expected HTTP 404 for unknown path, got $STATUS"; exit 1; }

# Missing credentials and insufficient permissions are rejected.
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' -F "file=@$UPLOAD" "$URL")"
[[ "$STATUS" == "401" ]] || { echo "Expected HTTP 401 without credentials, got $STATUS"; exit 1; }
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' -H 'Authorization: Bearer no-write-permission-key-0123456789-abcdef' -F "file=@$UPLOAD" "$URL")"
[[ "$STATUS" == "403" ]] || { echo "Expected HTTP 403 without files:write, got $STATUS"; exit 1; }

# Successful upload stores exact bytes under a random name with restrictive permissions.
RESPONSE="$(curl --silent --show-error --write-out '\n%{http_code}' \
  -H "Authorization: Bearer $API_KEY" \
  -F "file=@$UPLOAD;filename=../../original.txt;type=application/octet-stream" \
  "$URL")"
STATUS="${RESPONSE##*$'\n'}"
BODY="${RESPONSE%$'\n'*}"
[[ "$STATUS" == "201" ]] || { echo "Expected HTTP 201, got $STATUS: $BODY"; exit 1; }
FILE_ID="$(php -r '$j=json_decode($argv[1], true); echo $j["file"]["id"] ?? "";' "$BODY")"
[[ "$FILE_ID" =~ ^[a-f0-9]{32}$ ]] || { echo "Response did not contain a valid file id: $BODY"; exit 1; }
[[ -f "$STORAGE/$FILE_ID.txt" && -f "$STORAGE/$FILE_ID.json" ]] || { echo "Uploaded file and metadata were not both stored"; exit 1; }
cmp -s "$UPLOAD" "$STORAGE/$FILE_ID.txt" || { echo "Stored file content differs from upload"; exit 1; }
[[ "$(stat -c '%a' "$STORAGE/$FILE_ID.txt")" == "600" ]] || { echo "Uploaded file permissions are not 0600"; exit 1; }
[[ "$(stat -c '%a' "$STORAGE/$FILE_ID.json")" == "600" ]] || { echo "Metadata permissions are not 0600"; exit 1; }
ORIGINAL_NAME="$(php -r '$j=json_decode($argv[1], true); echo $j["file"]["original_name"] ?? "";' "$BODY")"
[[ "$ORIGINAL_NAME" == "original.txt" ]] || { echo "Original filename was not sanitized: $ORIGINAL_NAME"; exit 1; }
if grep -Eq '"(sender_id|stored_name|sha256)"' <<<"$BODY"; then echo "Internal metadata leaked in API response"; exit 1; fi

# Exactly one uploaded file field is accepted.
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  -H "Authorization: Bearer $API_KEY" -F "file=@$UPLOAD" -F "extra=@$UPLOAD" "$URL")"
[[ "$STATUS" == "400" ]] || { echo "Expected HTTP 400 for extra file field, got $STATUS"; exit 1; }

# Application-level size and MIME restrictions.
dd if=/dev/zero of="$TMP/too-large.txt" bs=1025 count=1 status=none
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  -H "Authorization: Bearer $API_KEY" -F "file=@$TMP/too-large.txt;type=text/plain" "$URL")"
[[ "$STATUS" == "413" ]] || { echo "Expected HTTP 413 for oversized file, got $STATUS"; exit 1; }

printf '\000\001\002' > "$TMP/not-allowed.bin"
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  -H "Authorization: Bearer $API_KEY" \
  -F "file=@$TMP/not-allowed.bin;type=application/octet-stream" "$URL")"
[[ "$STATUS" == "415" ]] || { echo "Expected HTTP 415 for disallowed MIME type, got $STATUS"; exit 1; }

# A fifth authenticated request succeeds; the sixth is throttled.
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  -H "Authorization: Bearer $API_KEY" -F "file=@$UPLOAD" "$URL")"
[[ "$STATUS" == "201" ]] || { echo "Expected HTTP 201 at rate limit, got $STATUS"; exit 1; }
STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
  -H "Authorization: Bearer $API_KEY" -F "file=@$UPLOAD" "$URL")"
[[ "$STATUS" == "429" ]] || { echo "Expected HTTP 429 after rate limit, got $STATUS"; exit 1; }

echo "PASS: HTTPS enforcement ignores forwarded headers"
echo "PASS: method and route validation"
echo "PASS: authentication and permission checks"
echo "PASS: upload content, filename, metadata and file permissions"
echo "PASS: single-file, size and MIME restrictions"
echo "PASS: rate limiting"
