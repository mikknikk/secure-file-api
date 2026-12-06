<?php
declare(strict_types=1);
namespace SecureFileApi;

final class Authenticator
{
    public function __construct(private readonly array $keys) {}

    /** @return array{id:string, permissions:array<string>} */
    public function authenticate(?string $authorization): array
    {
        if ($authorization === null || !preg_match('/^Bearer ([A-Za-z0-9._~-]{32,200})$/D', trim($authorization), $matches)) {
            throw new ApiException(401, 'Valid Bearer credentials are required.', 'unauthorized');
        }

        $providedHash = hash('sha256', $matches[1]);
        foreach ($this->keys as $key) {
            if (!is_array($key) || ($key['enabled'] ?? false) !== true) continue;
            $expected = $key['sha256'] ?? '';
            if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/iD', $expected)) continue;
            if (hash_equals(strtolower($expected), $providedHash)) {
                $permissions = $key['permissions'] ?? [];
                return [
                    'id' => (string) ($key['id'] ?? 'unnamed'),
                    'permissions' => is_array($permissions) ? array_values(array_filter($permissions, 'is_string')) : [],
                ];
            }
        }
        throw new ApiException(401, 'Valid Bearer credentials are required.', 'unauthorized');
    }

    public function requirePermission(array $identity, string $permission): void
    {
        if (!in_array($permission, $identity['permissions'] ?? [], true)) {
            throw new ApiException(403, 'The API key does not have permission for this operation.', 'forbidden');
        }
    }
}
