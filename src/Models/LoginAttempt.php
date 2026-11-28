<?php

namespace Bkhim\Geolocation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A single login attempt (successful or failed), with its risk assessment.
 *
 * @property bool $successful
 * @property bool $blocked
 * @property int|null $risk_score
 * @property string|null $risk_level
 * @property array|null $reasons
 */
class LoginAttempt extends Model
{
    use MassPrunable;

    public const LEVEL_LOW = 'low';
    public const LEVEL_MEDIUM = 'medium';
    public const LEVEL_HIGH = 'high';

    protected $table = 'geolocation_login_attempts';

    protected $fillable = [
        'authenticatable_type',
        'authenticatable_id',
        'guard',
        'successful',
        'blocked',
        'identifier_hash',
        'ip',
        'ip_hash',
        'country_code',
        'continent_code',
        'city',
        'region',
        'latitude',
        'longitude',
        'device_fingerprint',
        'user_agent',
        'risk_score',
        'risk_level',
        'reasons',
        'properties',
    ];

    /**
     * The unmasked IP for the current request only. Never persisted, so raw
     * addresses do not leak into storage while reputation checks still see
     * the real address.
     */
    public ?string $rawIp = null;

    protected $casts = [
        'successful' => 'boolean',
        'blocked' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
        'risk_score' => 'integer',
        'reasons' => 'array',
        'properties' => 'array',
    ];

    /**
     * Resolve the configured attempt model, falling back to this class.
     *
     * @return class-string<self>
     */
    public static function resolveModel(): string
    {
        $class = function_exists('config')
            ? config('geolocation.login_security.model', self::class)
            : self::class;

        return is_string($class) && class_exists($class) && is_a($class, self::class, true)
            ? $class
            : self::class;
    }

    /**
     * The exact IP for the current attempt (raw in-memory value when present).
     */
    public function ipAddress(): ?string
    {
        return $this->rawIp ?? $this->ip;
    }

    public function authenticatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSuccessful($query)
    {
        return $query->where('successful', true);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSuspicious($query)
    {
        return $query->whereIn('risk_level', [self::LEVEL_MEDIUM, self::LEVEL_HIGH]);
    }

    public function isSuccessful(): bool
    {
        return (bool) $this->successful;
    }

    public function isSuspicious(): bool
    {
        return in_array($this->risk_level, [self::LEVEL_MEDIUM, self::LEVEL_HIGH], true);
    }

    public function isBlocked(): bool
    {
        return (bool) $this->blocked;
    }

    public function isHighRisk(): bool
    {
        return $this->risk_level === self::LEVEL_HIGH;
    }

    /**
     * Human-readable reasons.
     *
     * @return array<int, string>
     */
    public function reasonMessages(): array
    {
        return array_values(array_map(
            fn ($r) => is_array($r) ? ($r['reason'] ?? '') : (string) $r,
            $this->reasons ?? []
        ));
    }

    /**
     * Records older than the configured window are pruned by `model:prune`.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function prunable()
    {
        $days = (int) config('geolocation.login_security.prune_after_days', 365);

        return static::where('created_at', '<=', now()->subDays($days));
    }
}
