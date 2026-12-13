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

        // 2. Default Creator Profile
        if (CreatorProfile::count() === 0) {
            CreatorProfile::create([
                'brand_name' => 'LIVEARENA',
                'brand_subtitle' => 'TOURNAMENTS',
                'handle' => '@livearena',
                'display_name' => 'LiveArena Esports',
                'verified_badge' => true,
                'bio_en' => 'Official Esports Kill Race & Custom Lobby Tournaments | TikTok & Discord Community',
                'bio_es' => 'Torneos Oficiales Esports Kill Race y Salas Privadas | Comunidad TikTok y Discord',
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

        // 3. Seed Sample Tournaments only if none exist
        if (Tournament::count() === 0) {
            // Sample 1: Open Trio Tournament (ready for registration & roster editing demo)
            $openTournament = Tournament::create([
                'slug' => 'warzone-copa-livearena-trios',
                'title' => 'WARZONE — COPA LIVEARENA TRIOS',
                'game_label' => 'BATTLE ROYALE',
                'mode' => 'trio',
                'total_matches' => 5,
                'winning_spots' => 5,
                'max_slots' => 50,
                'prize_pool' => '$1,200 USD',
                'description' => "Format: 5 Custom Lobby Kill Race Matches (Crossplay Enabled).\n\nRules:\n1. Only Team Captains submit scores using official end-of-match screenshots.\n2. Teammate Game IDs may be edited before the tournament starts. Once In Progress, rosters lock permanently.\n3. Any cheating, stream sniping, or false reporting results in immediate disqualification and lobby revocation.\n4. Top 5 teams must submit proof screenshots in our Discord channel after Final standings are published.",
                'starts_at' => now()->addHours(3),
                'status' => Tournament::STATUS_OPEN,
                'lobby_code' => 'LA-9042',
                'lobby_code_updated_at' => now(),
                'discord_proof_url' => 'https://discord.gg/livearena-proofs',
            ]);

            foreach (['LA-1001-A1', 'LA-1002-B2', 'LA-1003-C3', 'LA-1004-D4', 'LA-1005-E5'] as $code) {
                Coupon::create([
                    'tournament_id' => $openTournament->id,
                    'code' => $code,
                ]);
            }

            // Sample 2: In Progress Solo Tournament
            $liveTournament = Tournament::create([
                'slug' => 'warzone-kill-race-solo-live',
                'title' => 'WARZONE KILL RACE — SOLO CUP',
                'game_label' => 'BATTLE ROYALE',
                'mode' => 'solo',
                'total_matches' => 5,
                'winning_spots' => 3,
                'max_slots' => 100,
                'prize_pool' => '$500 USD',
                'description' => "Live 5-Match Solo Kill Race.\nScore Formula: Kills x Placement Multiplier (1st: 3.0x down to 10th+: 1.2x).\nWatch this room for live lobby code updates between matches.",
                'starts_at' => now()->subHour(),
                'status' => Tournament::STATUS_IN_PROGRESS,
                'lobby_code' => 'LIVE-8842',
                'lobby_code_updated_at' => now(),
                'discord_proof_url' => 'https://discord.gg/livearena-proofs',
            ]);

            $liveTeamsData = [
                ['code' => 'LV-7742-X8', 'name' => 'Team Alpha', 'players' => ['AlphaLead#101'], 'matches' => [[1, 16, 1], [2, 12, 2], [3, 10, 1]]],
                ['code' => 'LV-9120-K1', 'name' => 'ShadowStrike', 'players' => ['ShadowFan99#1234'], 'matches' => [[1, 14, 2], [2, 15, 1], [3, 10, 3]]],
                ['code' => 'LV-4432-P8', 'name' => 'ViperSquad', 'players' => ['ViperPro#442'], 'matches' => [[1, 11, 3], [2, 10, 2], [3, 8, 4]]],
            ];

            foreach ($liveTeamsData as $td) {
                $coupon = Coupon::create([
                    'tournament_id' => $liveTournament->id,
                    'code' => $td['code'],
                    'used_at' => now()->subHours(2),
                ]);

                $team = Team::create([
                    'tournament_id' => $liveTournament->id,
                    'coupon_id' => $coupon->id,
                    'team_name' => $td['name'],
                    'player_ids' => $td['players'],
                    'session_token' => Str::random(64),
                ]);

                foreach ($td['matches'] as [$mNum, $kills, $place]) {
                    $calc = ScoringService::calculatePoints($kills, $place);
                    MatchResult::create([
                        'tournament_id' => $liveTournament->id,
                        'team_id' => $team->id,
                        'match_number' => $mNum,
                        'kills' => $calc['kills'],
                        'placement' => $calc['placement'],
                        'multiplier' => $calc['multiplier'],
                        'points' => $calc['points'],
                    ]);
                }
            }

            // Sample 3: Final Completed Tournament (for Public Standings & PNG Generator demo)
            $finalTournament = Tournament::create([
                'slug' => 'warzone-sunday-showdown-duos',
                'title' => 'SUNDAY SHOWDOWN — DUOS FINAL',
                'game_label' => 'BATTLE ROYALE',
                'mode' => 'duo',
                'total_matches' => 4,
                'winning_spots' => 3,
                'max_slots' => 60,
                'prize_pool' => '$800 USD',
                'description' => "Completed 4-Match Duos Tournament. Official verified standings published below.",
                'starts_at' => now()->subDays(2),
                'status' => Tournament::STATUS_FINAL,
                'lobby_code' => 'FIN-2026',
                'lobby_code_updated_at' => now()->subDays(2),
                'discord_proof_url' => 'https://discord.gg/livearena-proofs',
            ]);

            $finalTeamsData = [
                ['code' => 'FN-001', 'name' => 'Team Alpha', 'players' => ['Alpha#100', 'Nova#200'], 'matches' => [[1, 14, 1], [2, 12, 1], [3, 12, 2], [4, 10, 1]]],
                ['code' => 'FN-002', 'name' => 'CrimsonReapers', 'players' => ['Reaper#99', 'Ghost#77'], 'matches' => [[1, 13, 2], [2, 14, 1], [3, 12, 3], [4, 9, 2]]],
                ['code' => 'FN-003', 'name' => 'ViperSquad', 'players' => ['Viper#55', 'Venom#44'], 'matches' => [[1, 10, 2], [2, 11, 3], [3, 8, 1], [4, 10, 4]]],
                ['code' => 'FN-004', 'name' => 'DeltaForce', 'players' => ['Delta#11', 'Echo#22'], 'matches' => [[1, 9, 4], [2, 8, 3], [3, 11, 4], [4, 7, 2]]],
                ['code' => 'FN-005', 'name' => 'GhostRiders', 'players' => ['Rider#88', 'Blaze#66'], 'matches' => [[1, 7, 5], [2, 9, 4], [3, 6, 5], [4, 8, 3]]],
            ];

            foreach ($finalTeamsData as $td) {
                $coupon = Coupon::create([
                    'tournament_id' => $finalTournament->id,
                    'code' => $td['code'],
                    'used_at' => now()->subDays(3),
                ]);

                $team = Team::create([
                    'tournament_id' => $finalTournament->id,
                    'coupon_id' => $coupon->id,
                    'team_name' => $td['name'],
                    'player_ids' => $td['players'],
                    'session_token' => Str::random(64),
                ]);

                foreach ($td['matches'] as [$mNum, $kills, $place]) {
                    $calc = ScoringService::calculatePoints($kills, $place);
                    MatchResult::create([
                        'tournament_id' => $finalTournament->id,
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
    }
}
