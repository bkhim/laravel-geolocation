<?php

namespace Bkhim\Geolocation\Security;

use Bkhim\Geolocation\Models\LoginAttempt;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only queries over a user's (or IP's) login history, used by checks.
 */
class AttemptHistory
{
    /**
     * Prior successful, non-blocked attempts for the same authenticatable.
     */
    public function priorSuccessful(LoginAttempt $attempt): Builder
    {
        $query = $this->newQuery()
            ->where('successful', true)
            ->where('blocked', false);

        $this->scopeToUser($query, $attempt);

        if ($attempt->exists) {
            $query->whereKeyNot($attempt->getKey());
        }

        return $query;
    }

    /**
     * Prior successful attempts that happened before this attempt.
     */
    public function priorSuccessfulBefore(LoginAttempt $attempt): Builder
    {
        $query = $this->priorSuccessful($attempt);

        if ($attempt->created_at) {
            $query->where('created_at', '<=', $attempt->created_at);
        }

        return $query;
    }

    public function isFirstSuccessfulLogin(LoginAttempt $attempt): bool
    {
        return ! $this->priorSuccessfulBefore($attempt)->exists();
    }

    public function hasDevice(LoginAttempt $attempt): bool
    {
        if (! $attempt->device_fingerprint) {
            return false;
        }

        return $this->priorSuccessfulBefore($attempt)
            ->where('device_fingerprint', $attempt->device_fingerprint)
            ->exists();
    }

    public function hasIp(LoginAttempt $attempt): bool
    {
        if (! $attempt->ip_hash) {
            return false;
        }

        return $this->priorSuccessfulBefore($attempt)
            ->where('ip_hash', $attempt->ip_hash)
            ->exists();
    }

    public function hasCountry(LoginAttempt $attempt): bool
    {
        if (! $attempt->country_code) {
            return true;
        }

        return $this->priorSuccessfulBefore($attempt)
            ->where('country_code', $attempt->country_code)
            ->exists();
    }

    public function lastWithCoordinates(LoginAttempt $attempt): ?LoginAttempt
    {
        return $this->priorSuccessfulBefore($attempt)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->latest('created_at')
            ->first();
    }

    /**
     * Countries (other than this one) seen within the window.
     *
     * @return array<int, string>
     */
    public function otherCountriesWithin(LoginAttempt $attempt, int $minutes): array
    {
        if (! $attempt->country_code) {
            return [];
        }

        return $this->priorSuccessful($attempt)
            ->where('created_at', '>=', ($attempt->created_at ?? now())->copy()->subMinutes($minutes))
            ->whereNotNull('country_code')
            ->where('country_code', '!=', $attempt->country_code)
            ->pluck('country_code')
            ->unique()
            ->values()
            ->all();
    }

    public function failedAttemptsForUser(LoginAttempt $attempt, int $minutes): int
    {
        $query = $this->newQuery()
            ->where('successful', false)
            ->where('created_at', '>=', ($attempt->created_at ?? now())->copy()->subMinutes($minutes));

        if ($attempt->identifier_hash) {
            $query->where('identifier_hash', $attempt->identifier_hash);
        } else {
            $this->scopeToUser($query, $attempt);
        }

        return $query->count();
    }

    public function distinctIdentifiersFromIp(LoginAttempt $attempt, int $minutes): int
    {
        if (! $attempt->ip_hash) {
            return 0;
        }

        return $this->newQuery()
            ->where('successful', false)
            ->whereNotNull('identifier_hash')
            ->where('ip_hash', $attempt->ip_hash)
            ->where('created_at', '>=', ($attempt->created_at ?? now())->copy()->subMinutes($minutes))
            ->distinct()
            ->count('identifier_hash');
    }

    /**
     * Hours of day (0-23) the user has successfully logged in at.
     *
     * @return array<int, int>
     */
    public function successfulHours(LoginAttempt $attempt): array
    {
        return $this->priorSuccessfulBefore($attempt)
            ->pluck('created_at')
            ->map(fn ($createdAt) => (int) $createdAt->format('G'))
            ->unique()
            ->values()
            ->all();
    }

    public function successfulCount(LoginAttempt $attempt): int
    {
        return $this->priorSuccessfulBefore($attempt)->count();
    }

    /**
     * Query the configured LoginAttempt model, not always the base class.
     */
    protected function newQuery(): Builder
    {
        $model = LoginAttempt::resolveModel();

        return $model::query();
    }

    protected function scopeToUser(Builder $query, LoginAttempt $attempt): void
    {
        if ($attempt->authenticatable_type && $attempt->authenticatable_id) {
            $query->where('authenticatable_type', $attempt->authenticatable_type)
                ->where('authenticatable_id', $attempt->authenticatable_id);

            return;
        }

        // Failed attempt for an unknown user: scope by identifier.
        if ($attempt->identifier_hash) {
            $query->where('identifier_hash', $attempt->identifier_hash);

            return;
        }

        $query->whereRaw('1 = 0');
    }
}
