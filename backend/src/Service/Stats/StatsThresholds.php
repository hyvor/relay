<?php

namespace App\Service\Stats;

/**
 * Rate thresholds used to classify sending health in the sudo stats UI.
 * Industry guidance: Gmail/Yahoo require spam complaints < 0.3% (aim < 0.1%).
 * A rate >= WARN is a warning, >= BAD is critical.
 */
final class StatsThresholds
{
    public const float BOUNCE_WARN = 0.05; // 5%
    public const float BOUNCE_BAD = 0.1; // 10%

    public const float COMPLAINT_WARN = 0.001; // 0.1%
    public const float COMPLAINT_BAD = 0.003; // 0.3%

    public const float INFRASTRUCTURE_BOUNCE_WARN = 0.01; // 1%
    public const float INFRASTRUCTURE_BOUNCE_BAD = 0.03; // 3%

    public const float DEFERRED_WARN = 0.1; // 10%
    public const float DEFERRED_BAD = 0.2; // 20%

    /** Minimum attempts (IPs) / recipients (projects) before individual alerts are raised */
    public const int MIN_VOLUME_FOR_ALERTS = 100;

    /**
     * @return array{
     *     bounce: array{warn: float, bad: float},
     *     complaint: array{warn: float, bad: float},
     *     infrastructure_bounce: array{warn: float, bad: float},
     *     deferred: array{warn: float, bad: float},
     *     min_volume_for_alerts: int,
     * }
     */
    public static function toArray(): array
    {
        return [
            'bounce' => ['warn' => self::BOUNCE_WARN, 'bad' => self::BOUNCE_BAD],
            'complaint' => ['warn' => self::COMPLAINT_WARN, 'bad' => self::COMPLAINT_BAD],
            'infrastructure_bounce' => [
                'warn' => self::INFRASTRUCTURE_BOUNCE_WARN,
                'bad' => self::INFRASTRUCTURE_BOUNCE_BAD,
            ],
            'deferred' => ['warn' => self::DEFERRED_WARN, 'bad' => self::DEFERRED_BAD],
            'min_volume_for_alerts' => self::MIN_VOLUME_FOR_ALERTS,
        ];
    }
}
