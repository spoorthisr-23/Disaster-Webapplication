<?php

namespace App\Services\Routing;

final class RoadRouteResult
{
    public const STATUS_AVAILABLE = 'route_available';
    public const STATUS_UNAVAILABLE = 'route_unavailable';

    public function __construct(
        public readonly string $provider,
        public readonly string $routeStatus,
        public readonly ?float $distanceMeters = null,
        public readonly ?float $durationSeconds = null,
        public readonly ?string $failureReason = null,
    ) {
    }

    public static function available(string $provider, float $distanceMeters, float $durationSeconds): self
    {
        return new self(
            provider: $provider,
            routeStatus: self::STATUS_AVAILABLE,
            distanceMeters: max(0.0, $distanceMeters),
            durationSeconds: max(0.0, $durationSeconds),
            failureReason: null,
        );
    }

    public static function unavailable(string $provider, ?string $failureReason = null): self
    {
        return new self(
            provider: $provider,
            routeStatus: self::STATUS_UNAVAILABLE,
            distanceMeters: null,
            durationSeconds: null,
            failureReason: $failureReason,
        );
    }

    public function isAvailable(): bool
    {
        return $this->routeStatus === self::STATUS_AVAILABLE
            && $this->distanceMeters !== null
            && $this->durationSeconds !== null;
    }

    public function distanceKm(): ?float
    {
        return $this->distanceMeters !== null
            ? round($this->distanceMeters / 1000, 2)
            : null;
    }

    public function travelTimeMinutes(): ?float
    {
        return $this->durationSeconds !== null
            ? round($this->durationSeconds / 60, 1)
            : null;
    }

    public function travelTimeSeconds(): ?int
    {
        return $this->durationSeconds !== null
            ? (int) round($this->durationSeconds)
            : null;
    }
}
