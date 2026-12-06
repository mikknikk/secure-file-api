<?php
declare(strict_types=1);
namespace SecureFileApi;

final class RateLimiter
{
    public function __construct(private readonly string $directory, private readonly int $limit) {}

    public function consume(string $identity): void
    {
        $path = $this->directory . '/rate-' . hash('sha256', $identity) . '.json';
        $handle = fopen($path, 'c+');
        if ($handle === false) throw new ApiException(500, 'Rate limiter is unavailable.', 'internal_error');

        try {
            if (!flock($handle, LOCK_EX)) throw new ApiException(500, 'Rate limiter is unavailable.', 'internal_error');
            rewind($handle);
            $raw = stream_get_contents($handle);
            $times = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!is_array($times)) $times = [];
            $now = time();
            $times = array_values(array_filter($times, static fn ($t): bool => is_int($t) && $t > $now - 60));
            if (count($times) >= $this->limit) {
                throw new ApiException(429, 'Rate limit exceeded. Try again later.', 'rate_limited');
            }
            $times[] = $now;
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode($times, JSON_THROW_ON_ERROR));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
