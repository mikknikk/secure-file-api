<?php
declare(strict_types=1);
namespace SecureFileApi;

final class FileReceiver
{
    public function __construct(
        private readonly string $storagePath,
        private readonly int $maxBytes,
        private readonly array $allowedMimeTypes
    ) {}

    /** @return array<string, mixed> */
    public function receive(array $upload, string $senderId): array
    {
        if (!isset($upload['error']) || is_array($upload['error'])) {
            throw new ApiException(400, 'A single file field named "file" is required.', 'invalid_upload');
        }
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $tooLarge = in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            throw new ApiException($tooLarge ? 413 : 400, 'The upload did not complete successfully.', $tooLarge ? 'file_too_large' : 'upload_failed');
        }

        $tmp = $upload['tmp_name'] ?? '';
        if (!is_string($tmp) || !is_uploaded_file($tmp)) {
            throw new ApiException(400, 'The uploaded file is invalid.', 'invalid_upload');
        }
        $size = filesize($tmp);
        if (!is_int($size) || $size < 1) throw new ApiException(400, 'Empty files are not accepted.', 'empty_file');
        if ($size > $this->maxBytes) throw new ApiException(413, 'The file exceeds the configured size limit.', 'file_too_large');

        $finfo = new \\finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp);
        if (!is_string($mime) || !array_key_exists($mime, $this->allowedMimeTypes)) {
            throw new ApiException(415, 'This file type is not allowed.', 'unsupported_media_type');
        }

        $originalName = $this->safeOriginalName((string) ($upload['name'] ?? 'file'));
        $id = bin2hex(random_bytes(16));
        $extension = preg_replace('/[^a-z0-9]/', '', strtolower((string) $this->allowedMimeTypes[$mime]));
        $storedName = $id . ($extension !== '' ? '.' . $extension : '');
        $destination = $this->storagePath . '/' . $storedName;

        if (!move_uploaded_file($tmp, $destination)) throw new ApiException(500, 'The file could not be stored.', 'storage_failed');
        if (!chmod($destination, 0600)) {
            @unlink($destination);
            throw new ApiException(500, 'File permissions could not be secured.', 'storage_failed');
        }

        $metadata = [
            'id' => $id,
            'original_name' => $originalName,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'sha256' => hash_file('sha256', $destination),
            'received_at' => gmdate('c'),
            'sender_id' => $senderId,
            'stored_name' => $storedName,
        ];
        try {
            $encoded = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\\JsonException $e) {
            @unlink($destination);
            throw new ApiException(500, 'File metadata could not be encoded.', 'storage_failed');
        }
        $metadataPath = $this->storagePath . '/' . $id . '.json';
        if (file_put_contents($metadataPath, $encoded, LOCK_EX) === false) {
            @unlink($destination);
            throw new ApiException(500, 'File metadata could not be stored.', 'storage_failed');
        }
        if (!chmod($metadataPath, 0600)) {
            @unlink($metadataPath);
            @unlink($destination);
            throw new ApiException(500, 'Metadata permissions could not be secured.', 'storage_failed');
        }

        unset($metadata['stored_name'], $metadata['sender_id'], $metadata['sha256']);
        return $metadata;
    }

    private function safeOriginalName(string $name): string
    {
        $name = str_replace('\\\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $name) ?? '';
        $name = trim($name);
        return $name === '' ? 'file' : substr($name, 0, 180);
    }
}
