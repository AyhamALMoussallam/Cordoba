<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class AdminLoginLockout
{
    private const CACHE_PREFIX = 'admin_login_lockout:';

    /** @var array<int, array{max_attempts: int, lock_seconds: int, next_tier: int}> */
    private const TIERS = [
        0 => ['max_attempts' => 5, 'lock_seconds' => 300, 'next_tier' => 1],
        1 => ['max_attempts' => 3, 'lock_seconds' => 3600, 'next_tier' => 2],
        2 => ['max_attempts' => 3, 'lock_seconds' => 86400, 'next_tier' => 2],
    ];

    public function deviceKey(Request $request): string
    {
        $deviceId = trim((string) $request->header('X-Device-Id', ''));
        if ($deviceId === '' || ! preg_match('/^[a-f0-9-]{16,64}$/i', $deviceId)) {
            $deviceId = 'ip:'.$request->ip();
        }

        return hash('sha256', $request->ip().'|'.$deviceId);
    }

    /**
     * @return array{locked: bool, locked_until: ?int, message: ?string, tier: int, failures: int}
     */
    public function status(Request $request): array
    {
        $state = $this->read($this->deviceKey($request));
        $lockedUntil = $state['locked_until'];

        if ($lockedUntil !== null && $lockedUntil <= time()) {
            $state['locked_until'] = null;
            $this->write($this->deviceKey($request), $state);
            $lockedUntil = null;
        }

        if ($lockedUntil !== null && $lockedUntil > time()) {
            return [
                'locked' => true,
                'locked_until' => $lockedUntil,
                'message' => $this->lockMessage($lockedUntil),
                'tier' => $state['tier'],
                'failures' => $state['failures'],
            ];
        }

        return [
            'locked' => false,
            'locked_until' => null,
            'message' => null,
            'tier' => $state['tier'],
            'failures' => $state['failures'],
        ];
    }

    public function assertNotLocked(Request $request): ?array
    {
        $status = $this->status($request);

        return $status['locked'] ? $status : null;
    }

    /**
     * @return array{locked_until: int, message: string}|null
     */
    public function recordFailure(Request $request): ?array
    {
        $key = $this->deviceKey($request);
        $state = $this->read($key);

        if ($state['locked_until'] !== null && $state['locked_until'] > time()) {
            return [
                'locked_until' => $state['locked_until'],
                'message' => $this->lockMessage($state['locked_until']),
            ];
        }

        $tier = min(2, max(0, $state['tier']));
        $config = self::TIERS[$tier];
        $state['failures']++;

        if ($state['failures'] >= $config['max_attempts']) {
            $state['failures'] = 0;
            $state['tier'] = $config['next_tier'];
            $state['locked_until'] = time() + $config['lock_seconds'];
            $this->write($key, $state);

            return [
                'locked_until' => $state['locked_until'],
                'message' => $this->lockMessage($state['locked_until']),
            ];
        }

        $this->write($key, $state);

        return null;
    }

    public function clear(Request $request): void
    {
        Cache::forget(self::CACHE_PREFIX.$this->deviceKey($request));
    }

    private function lockMessage(int $lockedUntil): string
    {
        $remaining = max(0, $lockedUntil - time());
        $human = $this->formatDurationArabic($remaining);

        return "تم قفل تسجيل الدخول من هذا الجهاز مؤقتاً بسبب محاولات فاشلة. حاول مرة أخرى بعد {$human}.";
    }

    private function formatDurationArabic(int $seconds): string
    {
        if ($seconds >= 86400) {
            $days = (int) ceil($seconds / 86400);

            return $days === 1 ? 'يوم واحد' : "{$days} أيام";
        }
        if ($seconds >= 3600) {
            $hours = (int) ceil($seconds / 3600);

            return $hours === 1 ? 'ساعة واحدة' : "{$hours} ساعات";
        }
        $minutes = max(1, (int) ceil($seconds / 60));

        return $minutes === 1 ? 'دقيقة واحدة' : "{$minutes} دقائق";
    }

    /**
     * @return array{tier: int, failures: int, locked_until: ?int}
     */
    private function read(string $key): array
    {
        $state = Cache::get(self::CACHE_PREFIX.$key);

        if (! is_array($state)) {
            return ['tier' => 0, 'failures' => 0, 'locked_until' => null];
        }

        return [
            'tier' => (int) ($state['tier'] ?? 0),
            'failures' => (int) ($state['failures'] ?? 0),
            'locked_until' => isset($state['locked_until']) ? (int) $state['locked_until'] : null,
        ];
    }

    /**
     * @param  array{tier: int, failures: int, locked_until: ?int}  $state
     */
    private function write(string $key, array $state): void
    {
        $ttl = Carbon::now()->addDays(2);
        if ($state['locked_until'] !== null) {
            $ttl = Carbon::createFromTimestamp($state['locked_until'])->addDay();
        }

        Cache::put(self::CACHE_PREFIX.$key, $state, $ttl);
    }
}