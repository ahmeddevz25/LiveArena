<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CreatorProfile;
use App\Models\MatchResult;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\ScoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function __construct(private readonly ScoringService $scoring) {}

    /* -----------------------------------------------------------------
     | Creator Profile & Social Links
     | ----------------------------------------------------------------- */

    public function getProfile(): JsonResponse
    {
        $profile = CreatorProfile::firstOrCreate([], [
            'brand_name' => 'LIVEARENA',
            'brand_subtitle' => 'TOURNAMENTS',
            'handle' => '@livearena',
            'display_name' => 'LiveArena Creator',
            'verified_badge' => true,
        ]);

        return response()->json(['profile' => $profile]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'brand_name' => ['required', 'string', 'max:100'],
            'brand_subtitle' => ['nullable', 'string', 'max:100'],
            'handle' => ['required', 'string', 'max:80'],
            'display_name' => ['required', 'string', 'max:120'],
            'verified_badge' => ['sometimes', 'boolean'],
            'bio_en' => ['nullable', 'string', 'max:500'],
            'bio_es' => ['nullable', 'string', 'max:500'],
            'social_links' => ['nullable'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_avatar' => ['sometimes', 'boolean'],
        ]);

        $profile = CreatorProfile::firstOrCreate([]);

        $socialLinks = $validated['social_links'] ?? $profile->social_links ?? [];
        if (is_string($socialLinks)) {
            $decoded = json_decode($socialLinks, true);
            $socialLinks = is_array($decoded) ? $decoded : [];
        }

        $allowedSocialKeys = ['tiktok', 'twitch', 'kick', 'youtube', 'instagram', 'facebook', 'x', 'discord', 'clan'];
        $cleanSocials = [];
        foreach ($allowedSocialKeys as $key) {
            $val = isset($socialLinks[$key]) ? trim((string) $socialLinks[$key]) : '';
            if ($val !== '') {
                if (! preg_match('#^https?://#i', $val)) {
                    $val = 'https://'.ltrim($val, '/');
                }
                $cleanSocials[$key] = $val;
            }
        }

        if ($request->boolean('remove_avatar') && $profile->avatar_path) {
            $this->deletePublicFile($profile->avatar_path);
            $profile->avatar_path = null;
        }

        if ($request->hasFile('avatar')) {
            if ($profile->avatar_path) {
                $this->deletePublicFile($profile->avatar_path);
            }
            $profile->avatar_path = $this->storePublicUpload($request->file('avatar'), 'uploads/avatars', 256, 256, 82);
        }

        $profile->fill([
            'brand_name' => trim($validated['brand_name']),
            'brand_subtitle' => trim((string) ($validated['brand_subtitle'] ?? 'TOURNAMENTS')),
            'handle' => trim($validated['handle']),
            'display_name' => trim($validated['display_name']),
            'verified_badge' => $request->has('verified_badge') ? $request->boolean('verified_badge') : (bool) ($profile->verified_badge ?? true),
            'bio_en' => $validated['bio_en'] ?? null,
            'bio_es' => $validated['bio_es'] ?? null,
            'social_links' => $cleanSocials,
        ]);
        $profile->save();

        return response()->json([
            'message' => 'Creator profile updated successfully.',
            'profile' => $profile,
        ]);
    }

    /* -----------------------------------------------------------------
     | Tournaments CRUD, Banner Upload, Rules, Status & Live Lobby Code
     | ----------------------------------------------------------------- */

    public function listTournaments(): JsonResponse
    {
        $tournaments = Tournament::query()
            ->withCount([
                'activeTeams as registered_teams_count',
                'teams as total_teams_count',
                'coupons as total_coupons_count',
                'coupons as used_coupons_count' => fn ($q) => $q->whereNotNull('used_at'),
            ])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Tournament $t) => $this->serializeAdminTournament($t));

        return response()->json(['tournaments' => $tournaments]);
    }

    public function storeTournament(Request $request): JsonResponse
    {
        $validated = $this->validateTournamentPayload($request);

        $baseSlug = Str::slug($validated['title']) ?: 'tournament';
        $slug = $baseSlug;
        $counter = 1;
        while (Tournament::where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$counter++;
        }

        $bannerPath = null;
        if ($request->hasFile('banner')) {
            $bannerPath = $this->storePublicUpload($request->file('banner'), 'uploads/banners', 960, 540, 82);
        }

        $tournament = Tournament::create([
            'slug' => $slug,
            'title' => trim($validated['title']),
            'title_es' => isset($validated['title_es']) && trim((string) $validated['title_es']) !== '' ? trim((string) $validated['title_es']) : null,
            'game_label' => trim((string) ($validated['game_label'] ?? 'BATTLE ROYALE')),
            'mode' => $validated['mode'],
            'total_matches' => (int) $validated['total_matches'],
            'winning_spots' => (int) $validated['winning_spots'],
            'max_slots' => isset($validated['max_slots']) && $validated['max_slots'] !== '' ? (int) $validated['max_slots'] : null,
            'prize_pool' => isset($validated['prize_pool']) && trim((string) $validated['prize_pool']) !== '' ? trim((string) $validated['prize_pool']) : null,
            'banner_path' => $bannerPath,
            'description' => $validated['description'] ?? null,
            'description_es' => isset($validated['description_es']) && trim((string) $validated['description_es']) !== '' ? $validated['description_es'] : null,
            'starts_at' => ! empty($validated['starts_at']) ? $validated['starts_at'] : null,
            'status' => $validated['status'] ?? Tournament::STATUS_OPEN,
            'lobby_code' => ! empty($validated['lobby_code']) ? strtoupper(trim($validated['lobby_code'])) : null,
            'lobby_code_updated_at' => ! empty($validated['lobby_code']) ? now() : null,
            'discord_proof_url' => ! empty($validated['discord_proof_url']) ? trim($validated['discord_proof_url']) : null,
        ]);

        $tournament->loadCount([
            'activeTeams as registered_teams_count',
            'teams as total_teams_count',
            'coupons as total_coupons_count',
            'coupons as used_coupons_count' => fn ($q) => $q->whereNotNull('used_at'),
        ]);

        return response()->json([
            'message' => 'Tournament created successfully.',
            'tournament' => $this->serializeAdminTournament($tournament),
        ], 201);
    }

    public function updateTournament(Request $request, int $id): JsonResponse
    {
        $tournament = Tournament::findOrFail($id);
        $validated = $this->validateTournamentPayload($request);

        if ($request->boolean('remove_banner') && $tournament->banner_path) {
            $this->deletePublicFile($tournament->banner_path);
            $tournament->banner_path = null;
        }

        if ($request->hasFile('banner')) {
            if ($tournament->banner_path) {
                $this->deletePublicFile($tournament->banner_path);
            }
            $tournament->banner_path = $this->storePublicUpload($request->file('banner'), 'uploads/banners', 960, 540, 82);
        }

        $lobbyChanged = array_key_exists('lobby_code', $validated)
            && strtoupper(trim((string) $validated['lobby_code'])) !== (string) $tournament->lobby_code;

        $tournament->fill([
            'title' => trim($validated['title']),
            'title_es' => isset($validated['title_es']) && trim((string) $validated['title_es']) !== '' ? trim((string) $validated['title_es']) : null,
            'game_label' => trim((string) ($validated['game_label'] ?? $tournament->game_label)),
            'mode' => $validated['mode'],
            'total_matches' => (int) $validated['total_matches'],
            'winning_spots' => (int) $validated['winning_spots'],
            'max_slots' => isset($validated['max_slots']) && $validated['max_slots'] !== '' ? (int) $validated['max_slots'] : null,
            'prize_pool' => isset($validated['prize_pool']) && trim((string) $validated['prize_pool']) !== '' ? trim((string) $validated['prize_pool']) : null,
            'description' => $validated['description'] ?? null,
            'description_es' => isset($validated['description_es']) && trim((string) $validated['description_es']) !== '' ? $validated['description_es'] : null,
            'starts_at' => ! empty($validated['starts_at']) ? $validated['starts_at'] : null,
            'status' => $validated['status'] ?? $tournament->status,
            'discord_proof_url' => ! empty($validated['discord_proof_url']) ? trim($validated['discord_proof_url']) : null,
        ]);

        if (array_key_exists('lobby_code', $validated)) {
            $newCode = trim((string) $validated['lobby_code']);
            $tournament->lobby_code = $newCode !== '' ? strtoupper($newCode) : null;
            if ($lobbyChanged) {
                $tournament->lobby_code_updated_at = now();
            }
        }

        $tournament->save();
        $tournament->loadCount([
            'activeTeams as registered_teams_count',
            'teams as total_teams_count',
            'coupons as total_coupons_count',
            'coupons as used_coupons_count' => fn ($q) => $q->whereNotNull('used_at'),
        ]);

        return response()->json([
            'message' => 'Tournament updated successfully.',
            'tournament' => $this->serializeAdminTournament($tournament),
        ]);
    }

    public function deleteTournament(int $id): JsonResponse
    {
        $tournament = Tournament::findOrFail($id);
        if ($tournament->banner_path) {
            $this->deletePublicFile($tournament->banner_path);
        }
        $tournament->delete();

        return response()->json(['message' => 'Tournament deleted successfully.']);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Tournament::STATUSES)],
        ]);

        $tournament = Tournament::findOrFail($id);
        $tournament->update(['status' => $validated['status']]);

        return response()->json([
            'message' => 'Tournament status updated.',
            'tournament' => $this->serializeAdminTournament($tournament),
        ]);
    }

    public function updateLobbyCode(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'lobby_code' => ['nullable', 'string', 'max:64'],
        ]);

        $tournament = Tournament::findOrFail($id);
        $code = trim((string) ($validated['lobby_code'] ?? ''));

        $tournament->update([
            'lobby_code' => $code !== '' ? strtoupper($code) : null,
            'lobby_code_updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Lobby code updated live!',
            'tournament' => $this->serializeAdminTournament($tournament),
        ]);
    }

    /* -----------------------------------------------------------------
     | Bulk Coupon Generator & Tracking
     | ----------------------------------------------------------------- */

    public function listCoupons(int $id): JsonResponse
    {
        $tournament = Tournament::findOrFail($id);

        $coupons = $tournament->coupons()
            ->with('team:id,coupon_id,team_name,player_ids,is_kicked')
            ->orderByRaw('CASE WHEN used_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Coupon $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'is_used' => $c->isUsed(),
                'used_at' => $c->used_at?->toIso8601String(),
                'team' => $c->team ? [
                    'id' => $c->team->id,
                    'team_name' => $c->team->team_name,
                    'captain_id' => $c->team->player_ids[0] ?? '',
                    'is_kicked' => $c->team->is_kicked,
                ] : null,
            ]);

        $unusedCodes = $coupons->where('is_used', false)->pluck('code')->values();

        return response()->json([
            'coupons' => $coupons->values(),
            'unused_codes' => $unusedCodes,
            'summary' => [
                'total' => $coupons->count(),
                'used' => $coupons->where('is_used', true)->count(),
                'available' => $unusedCodes->count(),
            ],
        ]);
    }

    public function generateCoupons(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'count' => ['required', 'integer', 'min:1', 'max:200'],
            'prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-]*$/'],
        ]);

        $tournament = Tournament::findOrFail($id);
        $count = (int) $validated['count'];
        $prefix = strtoupper(trim((string) ($validated['prefix'] ?? 'LA')));
        if ($prefix === '') {
            $prefix = 'LA';
        }
        $prefix = rtrim($prefix, '-');

        $existingCodes = $tournament->coupons()->pluck('code')->flip()->all();
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $created = [];
        $now = now();

        $attempts = 0;
        while (count($created) < $count && $attempts < $count * 20) {
            $attempts++;
            $part1 = '';
            $part2 = '';
            for ($i = 0; $i < 4; $i++) {
                $part1 .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            for ($i = 0; $i < 2; $i++) {
                $part2 .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = "{$prefix}-{$part1}-{$part2}";

            if (isset($existingCodes[$code])) {
                continue;
            }

            $existingCodes[$code] = true;
            $created[] = [
                'tournament_id' => $tournament->id,
                'code' => $code,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($created)) {
            Coupon::insert($created);
        }

        return response()->json([
            'message' => count($created).' coupon codes generated.',
            'generated_codes' => array_column($created, 'code'),
        ], 201);
    }

    public function deleteCoupon(int $tournamentId, int $couponId): JsonResponse
    {
        $coupon = Coupon::where('tournament_id', $tournamentId)->findOrFail($couponId);
        if ($coupon->isUsed()) {
            return response()->json([
                'message' => 'Used coupons cannot be deleted because they are locked to a registered team.',
            ], 422);
        }

        $coupon->delete();

        return response()->json(['message' => 'Unused coupon deleted.']);
    }

    /* -----------------------------------------------------------------
     | Teams Leaderboard, Score Editing & Kick/Disqualify Control
     | ----------------------------------------------------------------- */

    public function listTeams(int $id): JsonResponse
    {
        $tournament = Tournament::findOrFail($id);
        $activeLeaderboard = $this->scoring->buildLeaderboard($tournament, true)->values();

        $kickedTeams = $tournament->teams()
            ->where('is_kicked', true)
            ->with(['coupon', 'matchResults'])
            ->orderByDesc('kicked_at')
            ->get()
            ->map(fn (Team $team) => [
                'team_id' => $team->id,
                'team_name' => $team->team_name,
                'player_ids' => $team->player_ids ?? [],
                'captain_id' => $team->player_ids[0] ?? '',
                'coupon_code' => $team->coupon?->code,
                'kicked_at' => $team->kicked_at?->toIso8601String(),
                'total_kills' => (int) $team->matchResults->sum('kills'),
                'total_points' => round((float) $team->matchResults->sum('points'), 2),
            ]);

        return response()->json([
            'tournament' => $this->serializeAdminTournament($tournament),
            'active_teams' => $activeLeaderboard,
            'kicked_teams' => $kickedTeams,
        ]);
    }

    public function updateTeamMatch(Request $request, int $teamId): JsonResponse
    {
        $team = Team::with('tournament')->findOrFail($teamId);
        $tournament = $team->tournament;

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

        return response()->json([
            'message' => 'Match score updated.',
            'match' => $match,
        ]);
    }

    public function deleteTeamMatch(int $teamId, int $matchNumber): JsonResponse
    {
        MatchResult::where('team_id', $teamId)
            ->where('match_number', $matchNumber)
            ->delete();

        return response()->json(['message' => 'Match entry removed.']);
    }

    public function kickTeam(int $teamId): JsonResponse
    {
        $team = Team::findOrFail($teamId);
        $team->update([
            'is_kicked' => true,
            'kicked_at' => now(),
        ]);

        return response()->json([
            'message' => "Team '{$team->team_name}' has been kicked and blocked from lobby access. Leaderboard shifted automatically.",
        ]);
    }

    public function restoreTeam(int $teamId): JsonResponse
    {
        $team = Team::findOrFail($teamId);
        $team->update([
            'is_kicked' => false,
            'kicked_at' => null,
        ]);

        return response()->json([
            'message' => "Team '{$team->team_name}' has been restored.",
        ]);
    }

    /* -----------------------------------------------------------------
     | Helpers
     | ----------------------------------------------------------------- */

    private function validateTournamentPayload(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:160'],
            'title_es' => ['nullable', 'string', 'max:160'],
            'game_label' => ['nullable', 'string', 'max:80'],
            'mode' => ['required', Rule::in(array_keys(Tournament::MODES))],
            'total_matches' => ['required', 'integer', 'min:1', 'max:10'],
            'winning_spots' => ['required', 'integer', 'min:1', 'max:50'],
            'max_slots' => ['nullable', 'integer', 'min:2', 'max:500'],
            'prize_pool' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:5000'],
            'description_es' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(Tournament::STATUSES)],
            'lobby_code' => ['nullable', 'string', 'max:64'],
            'discord_proof_url' => ['nullable', 'url', 'max:255'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_banner' => ['sometimes', 'boolean'],
        ]);
    }

    private function serializeAdminTournament(Tournament $tournament): array
    {
        return array_merge($tournament->toArray(), [
            'lobby_code' => $tournament->lobby_code,
            'discord_proof_url' => $tournament->discord_proof_url,
        ]);
    }

    private function storePublicUpload(
        UploadedFile $file,
        string $subDir,
        int $maxWidth = 960,
        int $maxHeight = 960,
        int $quality = 82
    ): string {
        $targetDir = public_path($subDir);
        if (! File::exists($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        // Automatically resize & compress to lightweight WebP using PHP GD (preserving transparency & EXIF rotation)
        if (extension_loaded('gd') && function_exists('imagewebp')) {
            $rawPath = $file->getRealPath();
            $rawBytes = $rawPath ? @file_get_contents($rawPath) : false;
            $src = $rawBytes !== false ? @imagecreatefromstring($rawBytes) : false;

            if ($src !== false) {
                // Auto-fix mobile JPEG EXIF orientation (e.g., iPhone selfies)
                if (function_exists('exif_read_data') && in_array(strtolower($file->getMimeType() ?? ''), ['image/jpeg', 'image/jpg'], true)) {
                    $exif = @exif_read_data($rawPath);
                    $orientation = (int) ($exif['Orientation'] ?? 1);
                    if ($orientation === 3) {
                        $src = imagerotate($src, 180, 0);
                    } elseif ($orientation === 6) {
                        $src = imagerotate($src, -90, 0);
                    } elseif ($orientation === 8) {
                        $src = imagerotate($src, 90, 0);
                    }
                }

                $origW = imagesx($src);
                $origH = imagesy($src);

                if ($origW > 0 && $origH > 0) {
                    $scale = min($maxWidth / $origW, $maxHeight / $origH, 1.0);
                    $newW = max(1, (int) round($origW * $scale));
                    $newH = max(1, (int) round($origH * $scale));

                    $dst = imagecreatetruecolor($newW, $newH);
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                    imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);

                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

                    $webpName = Str::uuid()->toString().'.webp';
                    $webpFullPath = $targetDir.DIRECTORY_SEPARATOR.$webpName;
                    $saved = @imagewebp($dst, $webpFullPath, $quality);

                    imagedestroy($dst);
                    imagedestroy($src);

                    if ($saved && File::exists($webpFullPath)) {
                        return $subDir.'/'.$webpName;
                    }
                } else {
                    imagedestroy($src);
                }
            }
        }

        // Safe fallback if GD/WebP is unavailable
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
        $filename = Str::uuid()->toString().'.'.$extension;
        $file->move($targetDir, $filename);

        return $subDir.'/'.$filename;
    }

    private function deletePublicFile(string $relativePath): void
    {
        $cleanPath = ltrim($relativePath, '/');
        if (! str_starts_with($cleanPath, 'uploads/')) {
            return;
        }
        $fullPath = public_path($cleanPath);
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }
}
