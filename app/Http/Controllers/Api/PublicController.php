<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CreatorProfile;
use App\Models\Tournament;
use App\Services\ScoringService;
use Illuminate\Http\JsonResponse;

class PublicController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function home(): JsonResponse
    {
        $profile = CreatorProfile::first();

        $tournaments = Tournament::query()
            ->withCount(['activeTeams as registered_teams_count'])
            ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'calculating' THEN 3 WHEN 'final' THEN 4 ELSE 5 END")
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'profile' => $profile,
            'tournaments' => $tournaments,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function tournament(string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)
            ->withCount(['activeTeams as registered_teams_count'])
            ->firstOrFail();

        return response()->json([
            'tournament' => $tournament,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function standings(string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)
            ->withCount(['activeTeams as registered_teams_count'])
            ->firstOrFail();

        if (! $tournament->isFinal()) {
            return response()->json([
                'message' => 'Final standings are hidden until the tournament is marked as Final.',
                'standings_locked' => true,
                'tournament' => $tournament,
            ], 403);
        }

        $leaderboard = $this->scoring->buildLeaderboard($tournament, true);
        $profile = CreatorProfile::first();

        return response()->json([
            'tournament' => $tournament,
            'profile' => $profile,
            'standings' => $leaderboard->values(),
        ]);
    }
}
