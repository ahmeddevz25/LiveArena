<?php

namespace App\Services;

use App\Models\Team;
use App\Models\Tournament;
use Illuminate\Support\Collection;

class ScoringService
{
    public const MULTIPLIERS = [
        1 => 3.0,
        2 => 2.8,
        3 => 2.6,
        4 => 2.4,
        5 => 2.2,
        6 => 2.0,
        7 => 1.8,
        8 => 1.6,
        9 => 1.4,
        10 => 1.2,
        11 => 1.0,
    ];

    public static function multiplierForPlacement(int $placement): float
    {
        if ($placement <= 1) {
            return self::MULTIPLIERS[1];
        }

        if ($placement >= 11) {
            return self::MULTIPLIERS[11];
        }

        return self::MULTIPLIERS[$placement];
    }

    public static function calculatePoints(int $kills, int $placement): array
    {
        $clampedKills = max(0, $kills);
        $normalizedPlacement = max(1, min(11, $placement));
        $multiplier = self::multiplierForPlacement($normalizedPlacement);
        $points = round($clampedKills * $multiplier, 2);

        return [
            'kills' => $clampedKills,
            'placement' => $normalizedPlacement,
            'multiplier' => $multiplier,
            'points' => $points,
        ];
    }

    /**
     * Build ranked leaderboard for active (non-kicked) teams in a tournament.
     * Kicking a team immediately removes it from standings and shifts all remaining teams up.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function buildLeaderboard(Tournament $tournament, bool $includeMatches = false): Collection
    {
        $teams = $tournament->activeTeams()
            ->with(['matchResults', 'coupon'])
            ->get();

        $rows = $teams->map(function (Team $team) use ($includeMatches) {
            $results = $team->matchResults;
            $totalKills = (int) $results->sum('kills');
            $totalPoints = round((float) $results->sum('points'), 2);
            $matchesPlayed = $results->count();
            $bestPlacement = $matchesPlayed > 0 ? (int) $results->min('placement') : 999;

            $row = [
                'team_id' => $team->id,
                'team_name' => $team->team_name,
                'player_ids' => $team->player_ids ?? [],
                'captain_id' => ($team->player_ids[0] ?? ''),
                'coupon_code' => $team->coupon?->code,
                'total_kills' => $totalKills,
                'total_points' => $totalPoints,
                'matches_played' => $matchesPlayed,
                'best_placement' => $bestPlacement,
            ];

            if ($includeMatches) {
                $row['matches'] = $results->map(fn ($r) => [
                    'id' => $r->id,
                    'match_number' => $r->match_number,
                    'kills' => $r->kills,
                    'placement' => $r->placement,
                    'multiplier' => $r->multiplier,
                    'points' => $r->points,
                ])->values()->all();
            }

            return $row;
        });

        $sorted = $rows->sort(function (array $a, array $b) {
            // 1. Higher total points
            if ($b['total_points'] !== $a['total_points']) {
                return $b['total_points'] <=> $a['total_points'];
            }
            // 2. Higher total kills
            if ($b['total_kills'] !== $a['total_kills']) {
                return $b['total_kills'] <=> $a['total_kills'];
            }
            // 3. Better best placement (lower number wins)
            if ($a['best_placement'] !== $b['best_placement']) {
                return $a['best_placement'] <=> $b['best_placement'];
            }
            // 4. Earlier registered team ID
            return $a['team_id'] <=> $b['team_id'];
        })->values();

        return $sorted->map(function (array $row, int $index) use ($tournament) {
            $rank = $index + 1;
            $row['rank'] = $rank;
            $row['is_winner'] = $rank <= $tournament->winning_spots;
            unset($row['best_placement']);

            return $row;
        });
    }

    public function getTeamRankSummary(Tournament $tournament, Team $team): ?array
    {
        if ($team->is_kicked) {
            return null;
        }

        $leaderboard = $this->buildLeaderboard($tournament, false);

        return $leaderboard->firstWhere('team_id', $team->id);
    }
}
