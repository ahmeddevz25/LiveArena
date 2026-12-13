<?php

namespace Database\Seeders;

use App\Models\Coupon;
use App\Models\CreatorProfile;
use App\Models\MatchResult;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use App\Services\ScoringService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Default Admin Account
        User::updateOrCreate(
            ['email' => 'admin@livearena.gg'],
            [
                'name' => 'LiveArena Admin',
                'password' => Hash::make('LiveArena@2026'),
            ]
        );

        // 2. Default Creator Profile (only create if none exists)
        if (CreatorProfile::count() === 0) {
            CreatorProfile::create([
                'brand_name' => 'LIVEARENA',
                'brand_subtitle' => 'TOURNAMENTS',
                'handle' => '@livearena',
                'display_name' => 'LiveArena Esports',
                'verified_badge' => true,
                'bio_en' => 'Official Call of Duty: Warzone Kill Race & Custom Lobby Tournaments | TikTok & Discord Community',
                'bio_es' => 'Torneos Oficiales de Warzone Kill Race y Salas Privadas | Comunidad TikTok y Discord',
                'avatar_path' => null,
                'social_links' => [
                    'tiktok' => 'https://tiktok.com',
                    'twitch' => 'https://twitch.tv',
                    'kick' => 'https://kick.com',
                    'youtube' => 'https://youtube.com',
                    'instagram' => 'https://instagram.com',
                    'x' => 'https://x.com',
                    'discord' => 'https://discord.gg/livearena',
                ],
            ]);
        }

        // 3. Seed 4 Realistic Tournaments covering ALL 4 lifecycle stages (Open, In Progress, Calculating, Final)
        if (Tournament::count() > 0) {
            return;
        }

        // =====================================================================
        // TOURNAMENT 1: OPEN (Registration Active, Countdown Live, Roster Editable)
        // =====================================================================
        $openTournament = Tournament::create([
            'slug' => 'warzone-copa-livearena-squads',
            'title' => 'WARZONE — COPA LIVEARENA SQUADS',
            'game_label' => 'BATTLE ROYALE',
            'mode' => 'squad',
            'total_matches' => 5,
            'winning_spots' => 5,
            'max_slots' => 120,
            'prize_pool' => '$1,500 USD',
            'description' => "Format: 5 Custom Lobby Kill Race Matches (Crossplay Enabled).\nScoring: Kills x Placement Multiplier (1st: 3.0x down to 10th+: 1.2x).\n\nRules:\n1. Only Team Captains register using a single-use coupon code.\n2. Teammate Game IDs can be edited inside your dashboard while status is Open. Once In Progress, rosters lock permanently.\n3. Any cheating, stream sniping, or fake scores result in immediate disqualification and lobby code revocation.\n4. Top 5 teams unlock the Discord proof button when Final standings are published.",
            'starts_at' => now()->addHours(4)->addMinutes(20),
            'status' => Tournament::STATUS_OPEN,
            'lobby_code' => 'LA-9042',
            'lobby_code_updated_at' => now(),
            'discord_proof_url' => 'https://discord.gg/livearena-proofs',
        ]);

        // 3 already-registered squads in Open tournament
        $openTeams = [
            ['code' => 'OPEN-1001-A1', 'name' => 'Apex Predators', 'players' => ['ApexCap#101', 'ReaperX#202', 'GhostOps#303', 'NovaFire#404']],
            ['code' => 'OPEN-1002-B2', 'name' => 'Crimson Wolves', 'players' => ['WolfLead#501', 'Koda#502', 'Fang#503', 'Blaze#504']],
            ['code' => 'OPEN-1003-C3', 'name' => 'Neon Vipers', 'players' => ['ViperOne#701', 'Venom#702', 'Cobra#703', 'Strike#704']],
        ];
        foreach ($openTeams as $td) {
            $coupon = Coupon::create([
                'tournament_id' => $openTournament->id,
                'code' => $td['code'],
                'used_at' => now()->subMinutes(45),
            ]);
            Team::create([
                'tournament_id' => $openTournament->id,
                'coupon_id' => $coupon->id,
                'team_name' => $td['name'],
                'player_ids' => $td['players'],
                'session_token' => Str::random(64),
            ]);
        }

        // 7 ready-to-use unused coupons for testing new registrations
        foreach (['LA-1001-A1', 'LA-1002-B2', 'LA-1003-C3', 'LA-1004-D4', 'LA-1005-E5', 'LA-1006-F6', 'LA-1007-G7'] as $code) {
            Coupon::create([
                'tournament_id' => $openTournament->id,
                'code' => $code,
            ]);
        }

        // =====================================================================
        // TOURNAMENT 2: IN PROGRESS (Live Lobby Code + Live Match Submissions + 1 Kicked Team)
        // =====================================================================
        $liveTournament = Tournament::create([
            'slug' => 'warzone-kill-race-trios-live',
            'title' => 'KILL RACE WARZONE — TRIOS LIVE',
            'game_label' => 'BATTLE ROYALE',
            'mode' => 'trio',
            'total_matches' => 5,
            'winning_spots' => 3,
            'max_slots' => 60,
            'prize_pool' => '$1,000 USD',
            'description' => "Live 5-Match Trios Kill Race.\nCheck your Captain Room for real-time lobby code updates between matches and submit kills + placement right after each match ends.",
            'starts_at' => now()->subMinutes(50),
            'status' => Tournament::STATUS_IN_PROGRESS,
            'lobby_code' => 'CHIZ-8842',
            'lobby_code_updated_at' => now()->subMinutes(5),
            'discord_proof_url' => 'https://discord.gg/livearena-proofs',
        ]);

        $liveTeamsData = [
            ['code' => 'LIVE-2001-A1', 'name' => 'Team Alpha', 'players' => ['AlphaLead#101', 'Titan#102', 'Zero#103'], 'matches' => [[1, 18, 1], [2, 14, 2], [3, 12, 1]]],
            ['code' => 'LIVE-2002-B2', 'name' => 'ShadowStrike', 'players' => ['Shadow99#1234', 'Night#221', 'Vortex#331'], 'matches' => [[1, 15, 2], [2, 16, 1], [3, 11, 3]]],
            ['code' => 'LIVE-2003-C3', 'name' => 'ViperSquad', 'players' => ['ViperPro#442', 'Toxic#901', 'Frost#612'], 'matches' => [[1, 12, 3], [2, 11, 2], [3, 10, 2]]],
            ['code' => 'LIVE-2004-D4', 'name' => 'DeltaForce', 'players' => ['Delta1#801', 'Bravo2#802', 'Echo3#803'], 'matches' => [[1, 10, 4], [2, 9, 4], [3, 13, 3]]],
            ['code' => 'LIVE-2005-E5', 'name' => 'GhostRiders', 'players' => ['RiderX#911', 'Flame#912', 'Nitro#913'], 'matches' => [[1, 8, 5], [2, 10, 5], [3, 7, 6]]],
        ];

        foreach ($liveTeamsData as $td) {
            $this->seedTeamWithMatches($liveTournament, $td, false);
        }

        // Seed 1 kicked team in Live tournament so Admin sees Kicked list & Restore control immediately
        $this->seedTeamWithMatches($liveTournament, [
            'code' => 'LIVE-2099-DQ',
            'name' => 'SuspectAimers',
            'players' => ['CheatBot#001', 'Wallz#002', 'Snipe#003'],
            'matches' => [[1, 30, 1]],
        ], true);

        // =====================================================================
        // TOURNAMENT 3: CALCULATING RESULTS (Submissions Locked — Admin Verifying Scores)
        // =====================================================================
        $calcTournament = Tournament::create([
            'slug' => 'friday-night-duos-cup',
            'title' => 'FRIDAY NIGHT DUOS — VERIFICATION',
            'game_label' => 'WARZONE RESURGENCE',
            'mode' => 'duo',
            'total_matches' => 4,
            'winning_spots' => 3,
            'max_slots' => 50,
            'prize_pool' => '$600 USD',
            'description' => "4-Match Resurgence Duos Cup. All matches completed — administrators are currently auditing final screenshots before publishing the official leaderboard.",
            'starts_at' => now()->subHours(3),
            'status' => Tournament::STATUS_CALCULATING,
            'lobby_code' => 'FRI-4410',
            'lobby_code_updated_at' => now()->subHours(2),
            'discord_proof_url' => 'https://discord.gg/livearena-proofs',
        ]);

        $calcTeamsData = [
            ['code' => 'CALC-3001-A1', 'name' => 'StormBreakers', 'players' => ['Storm#11', 'Bolt#12'], 'matches' => [[1, 14, 1], [2, 11, 2], [3, 10, 2], [4, 12, 1]]],
            ['code' => 'CALC-3002-B2', 'name' => 'CyberNinjas', 'players' => ['Ninja#21', 'Kuro#22'], 'matches' => [[1, 12, 2], [2, 13, 1], [3, 9, 3], [4, 10, 2]]],
            ['code' => 'CALC-3003-C3', 'name' => 'IronWolves', 'players' => ['Iron#31', 'Claw#32'], 'matches' => [[1, 9, 3], [2, 10, 3], [3, 11, 1], [4, 8, 4]]],
            ['code' => 'CALC-3004-D4', 'name' => 'PixelHunters', 'players' => ['Pixel#41', 'Hunter#42'], 'matches' => [[1, 8, 5], [2, 7, 4], [3, 9, 4], [4, 9, 3]]],
        ];

        foreach ($calcTeamsData as $td) {
            $this->seedTeamWithMatches($calcTournament, $td, false);
        }

        // =====================================================================
        // TOURNAMENT 4: FINAL (Public Podium, Leaderboard, Discord Proof & Auto-PNG)
        // =====================================================================
        $finalTournament = Tournament::create([
            'slug' => 'sunday-championship-solo-final',
            'title' => 'SUNDAY CHAMPIONSHIP — SOLO FINAL',
            'game_label' => 'BATTLE ROYALE',
            'mode' => 'solo',
            'total_matches' => 5,
            'winning_spots' => 3,
            'max_slots' => 100,
            'prize_pool' => '$1,200 USD',
            'description' => "Completed 5-Match Solo Kill Race Championship. Official verified final standings are live below — Top 3 winners unlock the Discord proof submission link.",
            'starts_at' => now()->subDays(2),
            'status' => Tournament::STATUS_FINAL,
            'lobby_code' => 'FIN-2026',
            'lobby_code_updated_at' => now()->subDays(2),
            'discord_proof_url' => 'https://discord.gg/livearena-proofs',
        ]);

        $finalTeamsData = [
            ['code' => 'FIN-4001-W1', 'name' => 'Team Alpha', 'players' => ['AlphaPro#100'], 'matches' => [[1, 12, 1], [2, 11, 2], [3, 10, 1], [4, 9, 2], [5, 11, 1]]],
            ['code' => 'FIN-4002-W2', 'name' => 'ChizFan99', 'players' => ['ChizFan99#1234'], 'matches' => [[1, 11, 2], [2, 12, 1], [3, 9, 2], [4, 8, 3], [5, 10, 2]]],
            ['code' => 'FIN-4003-W3', 'name' => 'ViperSquad', 'players' => ['ViperKing#550'], 'matches' => [[1, 9, 2], [2, 10, 3], [3, 8, 1], [4, 9, 4], [5, 8, 3]]],
            ['code' => 'FIN-4004-P4', 'name' => 'DeltaForce', 'players' => ['DeltaAce#114'], 'matches' => [[1, 8, 4], [2, 9, 3], [3, 10, 4], [4, 7, 2], [5, 7, 4]]],
            ['code' => 'FIN-4005-P5', 'name' => 'GhostRiders', 'players' => ['Ghost99#882'], 'matches' => [[1, 7, 5], [2, 8, 4], [3, 6, 5], [4, 8, 3], [5, 6, 5]]],
            ['code' => 'FIN-4006-P6', 'name' => 'ShadowKill', 'players' => ['ShadowK#771'], 'matches' => [[1, 6, 6], [2, 7, 5], [3, 7, 6], [4, 6, 5], [5, 6, 4]]],
            ['code' => 'FIN-4007-P7', 'name' => 'FrostBite', 'players' => ['Frosty#339'], 'matches' => [[1, 5, 7], [2, 6, 6], [3, 5, 7], [4, 7, 6], [5, 5, 6]]],
            ['code' => 'FIN-4008-P8', 'name' => 'BlazeFury', 'players' => ['BlazeF#210'], 'matches' => [[1, 4, 8], [2, 5, 7], [3, 6, 8], [4, 5, 7], [5, 4, 8]]],
        ];

        foreach ($finalTeamsData as $td) {
            $this->seedTeamWithMatches($finalTournament, $td, false);
        }
    }

    private function seedTeamWithMatches(Tournament $tournament, array $td, bool $isKicked): void
    {
        $coupon = Coupon::create([
            'tournament_id' => $tournament->id,
            'code' => $td['code'],
            'used_at' => now()->subHours(4),
        ]);

        $team = Team::create([
            'tournament_id' => $tournament->id,
            'coupon_id' => $coupon->id,
            'team_name' => $td['name'],
            'player_ids' => $td['players'],
            'session_token' => Str::random(64),
            'is_kicked' => $isKicked,
            'kicked_at' => $isKicked ? now()->subMinutes(20) : null,
        ]);

        foreach ($td['matches'] as [$mNum, $kills, $place]) {
            $calc = ScoringService::calculatePoints($kills, $place);
            MatchResult::create([
                'tournament_id' => $tournament->id,
                'team_id' => $team->id,
                'match_number' => $mNum,
                'kills' => $calc['kills'],
                'placement' => $calc['placement'],
                'multiplier' => $calc['multiplier'],
                'points' => $calc['points'],
            ]);
        }
    }
}
