<?php
declare(strict_types=1);

namespace App;

/** Лимит запросов в минуту с одного IP. Хранится в памяти экземпляра, поэтому это первая линия, а вторая - суточный счётчик в Firestore. */
class RateLimiter
{
    public function __construct(private readonly int $perMinute, private readonly string $dir = '/tmp')
    {
    }

    public function allow(string $ip, ?int $now = null): bool
    {
        $now ??= time();
        $fh = fopen($this->dir . '/rl-' . hash('sha256', $ip), 'c+');
        if ($fh === false) {
            return true;
        }
        flock($fh, LOCK_EX);
        $hits = array_filter(
            array_map('intval', explode(',', (string) stream_get_contents($fh))),
            static fn (int $t): bool => $t > $now - 60
        );
        $ok = count($hits) < $this->perMinute;
        if ($ok) {
            $hits[] = $now;
        }
        rewind($fh);
        ftruncate($fh, 0);
        fwrite($fh, implode(',', $hits));
        fclose($fh);

        return $ok;
    }
}
