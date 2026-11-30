<?php

namespace App\Services;

use App\Models\SettingModel;
use App\Models\SiteDistanceModel;

/**
 * Site-to-site distance and the travel threshold, both from the database.
 */
class DistanceService
{
    public function __construct(
        private readonly SiteDistanceModel $distances = new SiteDistanceModel(),
        private readonly SettingModel $settings = new SettingModel(),
    ) {
    }

    /** km between two projects; falls back to the default_distance_km setting. */
    public function km(int $fromProjectId, int $toProjectId): float
    {
        if ($fromProjectId === $toProjectId) {
            return 0.0;
        }

        return $this->distances->km($fromProjectId, $toProjectId)
            ?? (float) $this->settings->getValue('default_distance_km', '30');
    }

    public function thresholdKm(): float
    {
        return (float) $this->settings->getValue('distance_threshold_km', '40');
    }
}
