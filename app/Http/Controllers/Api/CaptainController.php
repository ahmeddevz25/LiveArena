<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\MatchResult;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\ScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CaptainController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function validateCoupon(Request $request, string $slug): JsonResponse
    {
        $request->validate([
            'coupon_code' => ['required', 'string', 'max:40'],
        ]);

        $tournament = Tournament::where('slug', $slug)->firstOrFail();
        $code = strtoupper(trim($request->input('coupon_code')));

        $coupon = Coupon::where('tournament_id', $tournament->id)
            ->where('code', $code)
            ->with('team')
            ->first();

        if (! $coupon) {
            return response()->json([
                'state' => 'invalid',
                'valid' => false,
                'message' => 'Coupon code not found for this tournament.',
            ]);
        }

        if ($coupon->isUsed() && $coupon->team) {
            if ($coupon->team->is_kicked) {
                return response()->json([
                    'state' => 'kicked',
                    'valid' => false,
                    'message' => 'This team has been disqualified/kicked and cannot access the tournament.',
                ]);
            }

            return response()->json([
                'state' => 'recoverable',
                'valid' => true,
                'team_name' => $coupon->team->team_name,
                'message' => 'This coupon belongs to an existing team. Re-enter it to recover your captain dashboard.',
            ]);
        }

        if (! $tournament->isOpen()) {
            return response()->json([
                'state' => 'closed',
                'valid' => false,
                'message' => 'Registration is currently closed for this tournament.',
            ]);
        }

        return response()->json([
            'state' => 'available',
            'valid' => true,
            'message' => 'Coupon is valid and available for registration.',
        ]);
    }

    public function register(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->firstOrFail();
        $requiredPlayers = $tournament->required_players;

        $validated = $request->validate([
            'coupon_code' => ['required', 'string', 'max:40'],
            'team_name' => ['required', 'string', 'min:2', 'max:120'],
            'player_ids' => ['required', 'array', "size:{$requiredPlayers}"],
            'player_ids.*' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        if (! $tournament->isOpen()) {
            return response()->json([
                'message' => 'Registration is closed for this tournament.',
            ], 403);
        }

        $code = strtoupper(trim($validated['coupon_code']));
        $cleanPlayerIds = array_values(array_map(fn ($id) => trim($id), $validated['player_ids']));
        $teamName = trim($validated['team_name']);

        return DB::transaction(function () use ($tournament, $code, $teamName, $cleanPlayerIds) {
            if ($tournament->max_slots !== null) {
                $activeCount = Team::where('tournament_id', $tournament->id)
                    ->where('is_kicked', false)
                    ->lockForUpdate()
                    ->count();

                if ($activeCount >= $tournament->max_slots) {
                    return response()->json([
                        'message' => 'All slots for this tournament are full.',
                    ], 422);
                }
            }

            $coupon = Coupon::where('tournament_id', $tournament->id)
                ->where('code', $code)
                ->lockForUpdate()
                ->with('team')
                ->first();

            if (! $coupon) {
                return response()->json([
                    'message' => 'Invalid coupon code for this tournament.',
                ], 422);
            }

            if ($coupon->isUsed() || $coupon->team) {
                return response()->json([
                    'message' => 'This coupon has already been redeemed and locked to another team.',
                    'recoverable' => $coupon->team && ! $coupon->team->is_kicked,
                ], 409);
            }

            $coupon->update(['used_at' => now()]);

            $token = Str::random(64);

            $team = Team::create([
                'tournament_id' => $tournament->id,
                'coupon_id' => $coupon->id,
                'team_name' => $teamName,
                'player_ids' => $cleanPlayerIds,
                'session_token' => $token,
                'is_kicked' => false,
            ]);

            return response()->json([
                'message' => 'Registration confirmed!',
                'session_token' => $token,
                'team' => [
                    'id' => $team->id,
                    'team_name' => $team->team_name,
                    'player_ids' => $team->player_ids,
                    'coupon_code' => $coupon->code,
                ],
                'tournament' => $tournament,
            ], 201);
        });
    }

    public function recover(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'coupon_code' => ['required', 'string', 'max:40'],
        ]);

        $tournament = Tournament::where('slug', $slug)->firstOrFail();
        $code = strtoupper(trim($validated['coupon_code']));

        $coupon = Coupon::where('tournament_id', $tournament->id)
            ->where('code', $code)
            ->with('team')
            ->first();

        if (! $coupon || ! $coupon->team) {
            return response()->json([
                'message' => 'No registered team found for this coupon code.',
            ], 404);
        }

        $team = $coupon->team;

        // Client Requirement #3: Kicked/disqualified teams cannot recover session or see lobby code
        if ($team->is_kicked) {
            return response()->json([
                'is_kicked' => true,
                'message' => 'Your team has been disqualified/kicked from this tournament. Dashboard and lobby access have been revoked.',
            ], 403);
        }

        return response()->json([
            'message' => 'Session recovered successfully!',
            'session_token' => $team->session_token,
            'team' => [
                'id' => $team->id,
                'team_name' => $team->team_name,
                'player_ids' => $team->player_ids,
                'coupon_code' => $coupon->code,
            ],
            'tournament' => $tournament,
        ]);
    }

    public function liveState(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)
            ->withCount(['activeTeams as registered_teams_count'])
            ->firstOrFail();

        $team = $this->resolveCaptainTeam($request, $tournament);

        if (! $team) {
            return response()->json([
                'message' => 'Invalid or missing captain session. Please recover using your coupon code.',
            ], 401);
        }

        // Client Requirement #3: Immediately block dashboard & NEVER expose lobby code to kicked teams
        if ($team->is_kicked) {
            return response()->json([
                'is_kicked' => true,
                'kicked_at' => $team->kicked_at?->toIso8601String(),
                'tournament' => $tournament,
                'team' => [
                    'id' => $team->id,
                    'team_name' => $team->team_name,
                    'is_kicked' => true,
                ],
                'lobby_code' => null,
                'lobby_code_updated_at' => null,
                'can_edit_roster' => false,
                'can_submit_matches' => false,
                'provisional' => null,
                'matches' => [],
                'discord_proof_url' => null,
                'server_time' => now()->toIso8601String(),
            ]);
        }

        $team->load(['matchResults', 'coupon']);

        // Private provisional rank (ONLY this captain's own rank & totals)
        $provisional = $this->scoring->getTeamRankSummary($tournament, $team);

        // Private lobby code ONLY visible during In Progress to non-kicked teams
        $lobbyCode = $tournament->isInProgress() ? $tournament->lobby_code : null;
        $lobbyUpdatedAt = $tournament->isInProgress() ? $tournament->lobby_code_updated_at?->toIso8601String() : null;

        // Winner Discord Proof button unlocks ONLY when tournament is Final AND team is inside winning spots
        $isFinalWinner = $tournament->isFinal() && ($provisional['is_winner'] ?? false);
        $discordProofUrl = $isFinalWinner ? $tournament->discord_proof_url : null;

        return response()->json([
            'is_kicked' => false,
            'tournament' => $tournament,
            'team' => [
                'id' => $team->id,
                'team_name' => $team->team_name,
                'player_ids' => $team->player_ids ?? [],
                'coupon_code' => $team->coupon?->code,
                'is_kicked' => false,
            ],
            'lobby_code' => $lobbyCode,
            'lobby_code_updated_at' => $lobbyUpdatedAt,
            // Client Requirement #1: Editable teammate IDs ONLY while tournament status is Open
            'can_edit_roster' => $tournament->isOpen(),
            'can_submit_matches' => $tournament->isInProgress(),
            'provisional' => $provisional,
            'matches' => $team->matchResults->map(fn (MatchResult $r) => [
                'id' => $r->id,
                'match_number' => $r->match_number,
                'kills' => $r->kills,
                'placement' => $r->placement,
                'multiplier' => $r->multiplier,
                'points' => $r->points,
                'updated_at' => $r->updated_at?->toIso8601String(),
            ])->values(),
            'is_final_winner' => $isFinalWinner,
            'discord_proof_url' => $discordProofUrl,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function updateRoster(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->firstOrFail();
        $team = $this->resolveCaptainTeam($request, $tournament);

        if (! $team) {
            return response()->json(['message' => 'Unauthorized captain session.'], 401);
        }

        if ($team->is_kicked) {
            return response()->json([
                'is_kicked' => true,
                'message' => 'Your team has been disqualified and cannot edit roster.',
            ], 403);
        }

        // Client Requirement #1: Lock teammate IDs automatically once tournament leaves Open status
        if (! $tournament->isOpen()) {
            return response()->json([
                'message' => 'Roster editing is locked because the tournament has already started.',
            ], 403);
        }

        $requiredPlayers = $tournament->required_players;

        $validated = $request->validate([
            'team_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'player_ids' => ['required', 'array', "size:{$requiredPlayers}"],
            'player_ids.*' => ['required', 'string', 'min:2', 'max:80'],
        ]);

        $cleanPlayerIds = array_values(array_map(fn ($id) => trim($id), $validated['player_ids']));

        $updateData = ['player_ids' => $cleanPlayerIds];
        if (isset($validated['team_name'])) {
            $updateData['team_name'] = trim($validated['team_name']);
        }

        $team->update($updateData);

        return response()->json([
            'message' => 'Team roster updated successfully.',
            'team' => [
                'id' => $team->id,
                'team_name' => $team->team_name,
                'player_ids' => $team->player_ids,
            ],
        ]);
    }

    public function submitMatch(Request $request, string $slug): JsonResponse
    {
        $tournament = Tournament::where('slug', $slug)->firstOrFail();
        $team = $this->resolveCaptainTeam($request, $tournament);

        if (! $team) {
            return response()->json(['message' => 'Unauthorized captain session.'], 401);
        }

        if ($team->is_kicked) {
            return response()->json([
                'is_kicked' => true,
                'message' => 'Your team has been disqualified and cannot submit scores.',
            ], 403);
        }

        if (! $tournament->isInProgress()) {
            return response()->json([
                'message' => 'Match submissions are locked while the tournament is not In Progress.',
            ], 403);
        }

        $validated = $request->validate([
            'match_number' => ['required', 'integer', 'min:1', "max:{$tournament->total_matches}"],
            'kills' => ['required', 'integer', 'min:0', 'max:200'],
            'placement' => ['required', 'integer', 'min:1', 'max:150'],
        ]);

        $calc = ScoringService::calculatePoints(
            (int) $validated['kills'],
            (int) $validated['placement']
        );

        $match = MatchResult::updateOrCreate(
            [
                'team_id' => $team->id,
                'match_number' => (int) $validated['match_number'],
            ],
            [
                'tournament_id' => $tournament->id,
                'kills' => $calc['kills'],
                'placement' => $calc['placement'],
                'multiplier' => $calc['multiplier'],
                'points' => $calc['points'],
            ]
        );

        $provisional = $this->scoring->getTeamRankSummary($tournament, $team);

        return response()->json([
            'message' => 'Match result saved!',
            'match' => $match,
            'provisional' => $provisional,
        ]);
    }

    private function resolveCaptainTeam(Request $request, Tournament $tournament): ?Team
    {
        $token = $request->header('X-Captain-Token') ?: $request->query('token');
        if (! $token || ! is_string($token)) {
            return null;
        }

        return Team::where('tournament_id', $tournament->id)
            ->where('session_token', trim($token))
            ->first();
    }
}
