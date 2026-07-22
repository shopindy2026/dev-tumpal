<?php

namespace App\Services\Platform;

use App\Models\StoreRiskFlag;
use App\Models\StoreRiskState;
use Illuminate\Support\Collection;

class StoreRiskScoringService
{
    /**
     * @param  Collection<int, StoreRiskFlag>  $flags
     * @return array{score:int,risk_level:string,thresholds:array<string, array{label:string,min:int,max:?int}>}
     */
    public function summarize(Collection $flags): array
    {
        $activeFlags = $flags->where('status', StoreRiskFlag::STATUS_ACTIVE)->values();
        $score = (int) $activeFlags->sum('points');

        return [
            'score' => $score,
            'risk_level' => $this->levelForScore($score),
            'thresholds' => $this->thresholds(),
        ];
    }

    public function levelForScore(int $score): string
    {
        if ($score >= 60) {
            return StoreRiskState::LEVEL_HIGH;
        }

        if ($score >= 25) {
            return StoreRiskState::LEVEL_MEDIUM;
        }

        return StoreRiskState::LEVEL_LOW;
    }

    /**
     * @return array<string, array{label:string,min:int,max:?int}>
     */
    public function thresholds(): array
    {
        return [
            StoreRiskState::LEVEL_LOW => [
                'label' => 'Low',
                'min' => 0,
                'max' => 24,
            ],
            StoreRiskState::LEVEL_MEDIUM => [
                'label' => 'Medium',
                'min' => 25,
                'max' => 59,
            ],
            StoreRiskState::LEVEL_HIGH => [
                'label' => 'High',
                'min' => 60,
                'max' => null,
            ],
        ];
    }
}
