<?php

namespace App\Services;

use App\Models\Activity;

/**
 * Short-lived, signed tokens for the event QR that staff display and youth scan
 * to check themselves in.
 *
 * A token is bound to one activity and one time window. It rotates every
 * WINDOW_SECONDS, so a photo of the QR shared outside the venue stops working
 * within about a minute. No database state is needed: the server re-computes
 * the signature to verify a token.
 */
class ActivityCheckinTokenService
{
    /** QR payload prefix, so the youth scanner can tell an event QR from any other QR code. */
    public const PREFIX = 'MYDO-CHECKIN:';

    public const WINDOW_SECONDS = 30;

    /**
     * Windows accepted besides the current one. Two previous windows give a
     * youth up to ~90 seconds between the QR appearing and the request landing.
     */
    private const GRACE_WINDOWS = 2;

    /**
     * @return array{payload: string, expires_in: int}
     */
    public function issue(Activity $activity): array
    {
        $now = now()->getTimestamp();
        $window = intdiv($now, self::WINDOW_SECONDS);

        return [
            'payload' => self::PREFIX.$activity->id.'.'.$window.'.'.$this->sign($activity->id, $window),
            'expires_in' => self::WINDOW_SECONDS - ($now % self::WINDOW_SECONDS),
        ];
    }

    /**
     * Returns the activity id the payload was issued for, or null when the
     * payload is malformed, forged, or expired.
     */
    public function verify(string $payload): ?int
    {
        $payload = trim($payload);

        if (str_starts_with($payload, self::PREFIX)) {
            $payload = substr($payload, strlen(self::PREFIX));
        }

        $parts = explode('.', $payload);
        if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            return null;
        }

        [$activityId, $window, $signature] = [(int) $parts[0], (int) $parts[1], $parts[2]];

        if (! hash_equals($this->sign($activityId, $window), $signature)) {
            return null;
        }

        $currentWindow = intdiv(now()->getTimestamp(), self::WINDOW_SECONDS);
        if ($window > $currentWindow || $window < $currentWindow - self::GRACE_WINDOWS) {
            return null;
        }

        return $activityId;
    }

    public function isCheckinPayload(string $payload): bool
    {
        return str_starts_with(trim($payload), self::PREFIX);
    }

    private function sign(int $activityId, int $window): string
    {
        return substr(hash_hmac('sha256', "activity-checkin|{$activityId}|{$window}", (string) config('app.key')), 0, 32);
    }
}
