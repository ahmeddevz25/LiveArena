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
        // 1. Initial Admin Account (ONLY created when no admin exists — NEVER overwrites client's changed email/password!)
        // For Domain A & Domain B deployments, you can set ADMIN_EMAIL and ADMIN_PASSWORD in environment variables.
        if (User::count() === 0) {
            User::create([
                'name' => env('ADMIN_NAME', 'Tournament Admin'),
                'email' => strtolower(trim((string) env('ADMIN_EMAIL', 'admin@livearena.gg'))),
                'password' => Hash::make((string) env('ADMIN_PASSWORD', 'LiveArena@2026')),
            ]);
        }

        // 2. Creator Profile (Create or upgrade from old LIVEARENA placeholder to exact client Chizqueado profile)
        $profile = CreatorProfile::first();
        $clientProfileData = [
            'brand_name' => 'CHIZQUEADO',
            'brand_subtitle' => 'TOURNAMENTS',
            'handle' => '@chizqueado',
            'display_name' => 'Chizqueado',
            'verified_badge' => true,
            'bio_en' => 'Esports Tournaments | TikTok Community',
            'bio_es' => 'Torneos Esports | Comunidad TikTok',
            'avatar_path' => 'images/creator-dp.png',
            'social_links' => [
                'tiktok' => 'https://tiktok.com/@chizqueado',
                'discord' => 'https://discord.gg/chizqueado',
                'instagram' => 'https://instagram.com/chizqueado',
                'twitch' => 'https://twitch.tv/chizqueado',
                'kick' => 'https://kick.com/chizqueado',
                'youtube' => 'https://youtube.com/@chizqueado',
                'x' => 'https://x.com/chizqueado',
            ],
        ];

        if (! $profile) {
            CreatorProfile::create($clientProfileData);
        } elseif ($profile->brand_name === 'LIVEARENA' || $profile->handle === '@livearena') {
            $profile->update($clientProfileData);
        } elseif ($profile->handle === '@chizqueado') {
            $links = $profile->social_links ?? [];
            $changed = false;
            if (empty($links['twitch'])) {
                $links['twitch'] = 'https://twitch.tv/chizqueado';
                $changed = true;
            }
            if (empty($links['kick'])) {
                $links['kick'] = 'https://kick.com/chizqueado';
                $changed = true;
            }
            if (empty($links['youtube'])) {
                $links['youtube'] = 'https://youtube.com/@chizqueado';
                $changed = true;
            }
            if (empty($links['x'])) {
                $links['x'] = 'https://x.com/chizqueado';
                $changed = true;
            }
            if ($changed) {
                $profile->update(['social_links' => $links]);
            }
        }

        // Allow skipping demo tournaments on fresh production instances (set SEED_DEMO_DATA=false in env)
        if (! filter_var(env('SEED_DEMO_DATA', true), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        // 3. Backfill bilingual EN/ES titles & descriptions on already-seeded Chizqueado tournaments
        $bilingualMap = [
            'warzone-copa-chizqueado' => [
                'title' => 'WARZONE - CHIZQUEADO CUP',
                'title_es' => 'WARZONE - COPA CHIZQUEADO',
                'description' => "Format: 5 Custom Lobby Kill Race Matches (Crossplay Enabled).\nScoring: Kills × Placement Multiplier (1st Place: 3.0x down to 10th: 1.2x, 11th+: 1.0x).\n\nRules:\n1. Only the Team Captain registers using a single-use coupon code.\n2. You can edit squad Game IDs while the tournament is Open. Once In Progress, rosters lock automatically.\n3. Cheating, stream sniping, or fake scores result in immediate disqualification.\n4. Top 5 teams unlock the official Discord proof button when Final standings are published.",
                'description_es' => "Formato: 5 Partidas Kill Race en Salas Privadas (Multiplataforma).\nPuntaje: Kills × Multiplicador de Posición (1.º lugar: 3.0x hasta 10.º: 1.2x, 11.º+: 1.0x).\n\nReglas:\n1. Solo el Capitán del equipo se inscribe usando su cupón único.\n2. Puedes editar los IDs del equipo mientras el torneo esté Abierto. Al pasar a En Curso se bloquean.\n3. Trampas, stream sniping o puntajes falsos causan descalificación inmediata.\n4. El Top 5 desbloquea el botón oficial de Discord al finalizar el torneo.",
            ],
            'kill-race-warzone-en-vivo' => [
                'title' => 'Warzone Kill Race - Match 3 of 5',
                'title_es' => 'Kill Race Warzone - Partida 3 de 5',
                'description' => "Live Warzone Kill Race (5 Matches).\nCopy the private lobby code from your dashboard and report kills + placement after each match.",
                'description_es' => "Kill Race Warzone en vivo (5 Partidas).\nCopia el código de lobby privado en tu panel y reporta tus kills + posición al terminar cada partida.",
            ],
            'warzone-kill-race-final' => [
                'title' => 'WARZONE KILL RACE — OFFICIAL FINAL',
                'title_es' => 'WARZONE KILL RACE — FINAL OFICIAL',
                'description' => "Official verified leaderboard for the 5-Match Warzone Kill Race. Top 5 winners can submit proof screenshots on Discord.",
                'description_es' => "Tabla oficial verificada del torneo Kill Race Warzone (5 Partidas). Los ganadores del Top 5 pueden enviar sus capturas en Discord.",
            ],
            'copa-resurgence-verificacion' => [
                'title' => 'RESURGENCE CUP — VERIFICATION',
                'title_es' => 'COPA RESURGENCE — VERIFICACIÓN',
                'description' => "4-Match Resurgence Duos Cup. All matches completed — administrators are currently auditing final screenshots.",
                'description_es' => "Copa Resurgence Dúos (4 Partidas). Todas las partidas terminaron — el administrador está verificando las capturas finales.",
            ],
        ];

        if (Tournament::where('slug', 'warzone-copa-chizqueado')->exists()) {
            foreach ($bilingualMap as $slug => $copy) {
                $existing = Tournament::where('slug', $slug)->first();
                if ($existing && empty($existing->title_es)) {
                    $existing->update($copy);
                }
            }

            return;
        }

        $legacySlugs = [
            'warzone-copa-livearena-trios',
            'warzone-kill-race-solo-live',
            'warzone-sunday-showdown-duos',
            'warzone-copa-livearena-squads',
            'warzone-kill-race-trios-live',
            'friday-night-duos-cup',
            'sunday-championship-solo-final',
        ];
        Tournament::whereIn('slug', $legacySlugs)->delete();

        // If the user has already manually created their own non-legacy tournaments, don't overwrite them
        if (Tournament::count() > 0) {
            return;
        }

        // =====================================================================
        // TOURNAMENT 1: OPEN (Matches Mockup Screen 1 & Screen 2)
        // - WARZONE - COPA CHIZQUEADO | $1,200 USD | 5 Partidas | Cupos: 84/120
        // - Unused coupons: CQ-7742-XB, CQ-9120-K1, CQ-4432-P8 ...
        // =====================================================================
        $openTournament = Tournament::create([
            'slug' => 'warzone-copa-chizqueado',
            'title' => $bilingualMap['warzone-copa-chizqueado']['title'],
            'title_es' => $bilingualMap['warzone-copa-chizqueado']['title_es'],
            'game_label' => 'BATTLE ROYALE',
            'mode' => 'trio',
            'total_matches' => 5,
            'winning_spots' => 5,
            'max_slots' => 120,
            'prize_pool' => '$1,200 USD',
            'description' => $bilingualMap['warzone-copa-chizqueado']['description'],
            'description_es' => $bilingualMap['warzone-copa-chizqueado']['description_es'],
            'starts_at' => now()->addHours(14)->addMinutes(32),
            'status' => Tournament::STATUS_OPEN,
            'lobby_code' => 'CHIZ-8842',
            'lobby_code_updated_at' => now(),
            'discord_proof_url' => 'https://discord.gg/chizqueado',
        ]);

        // Featured registered teams matching Screen 2 & Screen 5
        $featuredOpenTeams = [
            ['code' => 'CQ-7742-01', 'name' => 'Team Alpha', 'players' => ['AlphaPro#101', 'Titan#202', 'Zero#303']],
            ['code' => 'CQ-7742-02', 'name' => 'ChizFan99', 'players' => ['ChizFan99#1234', 'AlexGamer#442', 'Toxic_Kill#901']],
            ['code' => 'CQ-7742-03', 'name' => 'ViperSquad', 'players' => ['ViperKing#550', 'Venom#442', 'Frost#901']],
            ['code' => 'CQ-7742-04', 'name' => 'DeltaForce', 'players' => ['DeltaAce#114', 'Bravo2#802', 'Echo3#803']],
            ['code' => 'CQ-7742-05', 'name' => 'GhostRiders', 'players' => ['Ghost99#882', 'Flame#912', 'Nitro#913']],
            ['code' => 'CQ-7742-06', 'name' => 'ShadowKill', 'players' => ['ShadowK#771', 'Night#221', 'Vortex#331']],
            ['code' => 'CQ-7742-07', 'name' => 'Team Chiz Esports', 'players' => ['ChizLead#111', 'Koda#222', 'Blaze#333']],
            ['code' => 'CQ-7742-08', 'name' => 'Apex Predators', 'players' => ['ApexCap#101', 'ReaperX#202', 'NovaFire#404']],
            ['code' => 'CQ-7742-09', 'name' => 'Crimson Wolves', 'players' => ['WolfLead#501', 'Fang#503', 'Hunter#504']],
            ['code' => 'CQ-7742-10', 'name' => 'Neon Vipers', 'players' => ['ViperOne#701', 'Cobra#703', 'Strike#704']],
        ];

        foreach ($featuredOpenTeams as $td) {
            $coupon = Coupon::create([
                'tournament_id' => $openTournament->id,
                'code' => $td['code'],
                'used_at' => now()->subMinutes(40),
            ]);
            Team::create([
                'tournament_id' => $openTournament->id,
                'coupon_id' => $coupon->id,
                'team_name' => $td['name'],
                'player_ids' => $td['players'],
                'session_token' => Str::random(64),
            ]);
        }

        // Fill remaining 74 teams so Cupos shows exact 84/120 (70%) on Screen 1 & Equipos Inscritos (84) on Screen 5
        $squadPrefixes = ['Fury', 'Nova', 'Storm', 'Cyber', 'Iron', 'Obsidian', 'Phantom', 'Titan', 'Rogue', 'Valkyrie', 'Solar', 'Inferno'];
        for ($i = 11; $i <= 84; $i++) {
            $code = sprintf('CQ-77%02d-T%d', $i, $i % 10);
            $prefix = $squadPrefixes[$i % count($squadPrefixes)];
            $coupon = Coupon::create([
                'tournament_id' => $openTournament->id,
                'code' => $code,
                'used_at' => now()->subMinutes(10 + $i),
            ]);
            Team::create([
                'tournament_id' => $openTournament->id,
                'coupon_id' => $coupon->id,
                'team_name' => "{$prefix} Squad #{$i}",
                'player_ids' => [
                    "{$prefix}Cap#".(1000 + $i),
                    "{$prefix}P2#".(2000 + $i),
                    "{$prefix}P3#".(3000 + $i),
                ],
                'session_token' => Str::random(64),
            ]);
        }

        // Ready-to-use unused coupons matching exact mockup codes (CQ-7742-XB, CQ-9120-K1, CQ-4432-P8)
        foreach (['CQ-7742-XB', 'CQ-9120-K1', 'CQ-4432-P8', 'CQ-5581-Z4', 'CQ-6629-M7', 'CQ-8814-R2', 'CQ-3305-T9'] as $code) {
            Coupon::create([
                'tournament_id' => $openTournament->id,
                'code' => $code,
            ]);
        }

        // =====================================================================
        // TOURNAMENT 2: IN PROGRESS (Matches Mockup Screen 3 & Screen 5)
        // - Lobby Code: CHIZ-8842 | Recover CQ-7742-49 -> ChizFan99 (#2 LUGAR, 117.6 PTS)
        // =====================================================================
        $liveTournament = Tournament::create([
            'slug' => 'kill-race-warzone-en-vivo',
            'title' => $bilingualMap['kill-race-warzone-en-vivo']['title'],
            'title_es' => $bilingualMap['kill-race-warzone-en-vivo']['title_es'],
            'game_label' => 'BATTLE ROYALE',
            'mode' => 'trio',
            'total_matches' => 5,
            'winning_spots' => 5,
            'max_slots' => 120,
            'prize_pool' => '$1,200 USD',
            'description' => $bilingualMap['kill-race-warzone-en-vivo']['description'],
            'description_es' => $bilingualMap['kill-race-warzone-en-vivo']['description_es'],
            'starts_at' => now()->subMinutes(45),
            'status' => Tournament::STATUS_IN_PROGRESS,
            'lobby_code' => 'CHIZ-8842',
            'lobby_code_updated_at' => now()->subMinutes(3),
            'discord_proof_url' => 'https://discord.gg/chizqueado',
        ]);

        // Exact math totals matching Mockup Screen 3 & Screen 4:
        // #1 Team Alpha = 142.4 PTS | #2 ChizFan99 = 117.6 PTS (M3: 14K #2 = 39.2 PTS) | #3 ViperSquad = 98.2 PTS
        $liveTeamsData = [
            ['code' => 'CQ-LIVE-01', 'name' => 'Team Alpha', 'players' => ['AlphaPro#101', 'Titan#102', 'Zero#103'], 'matches' => [[1, 18, 1], [2, 16, 3], [3, 18, 3]]],
            ['code' => 'CQ-7742-49', 'name' => 'ChizFan99', 'players' => ['ChizFan99#1234', 'AlexGamer#442', 'Toxic_Kill#901'], 'matches' => [[1, 14, 2], [2, 14, 2], [3, 14, 2]]],
            ['code' => 'CQ-LIVE-03', 'name' => 'ViperSquad', 'players' => ['ViperKing#550', 'Venom#442', 'Frost#901'], 'matches' => [[1, 12, 2], [2, 13, 3], [3, 11, 2]]],
            ['code' => 'CQ-LIVE-04', 'name' => 'DeltaForce', 'players' => ['DeltaAce#114', 'Bravo2#802', 'Echo3#803'], 'matches' => [[1, 11, 3], [2, 11, 4], [3, 10, 1]]],
            ['code' => 'CQ-LIVE-05', 'name' => 'GhostRiders', 'players' => ['Ghost99#882', 'Flame#912', 'Nitro#913'], 'matches' => [[1, 10, 4], [2, 11, 4], [3, 10, 4]]],
            ['code' => 'CQ-LIVE-06', 'name' => 'ShadowKill', 'players' => ['ShadowK#771', 'Night#221', 'Vortex#331'], 'matches' => [[1, 11, 6], [2, 10, 6], [3, 10, 6]]],
        ];

        foreach ($liveTeamsData as $td) {
            $this->seedTeamWithMatches($liveTournament, $td, false);
        }

        // 1 Kicked team so Admin immediately sees Kicked list & Restore button
        $this->seedTeamWithMatches($liveTournament, [
            'code' => 'CQ-LIVE-DQ',
            'name' => 'SuspectAimers',
            'players' => ['CheatBot#001', 'Wallz#002', 'Snipe#003'],
            'matches' => [[1, 30, 1]],
        ], true);

        // Unused coupons on Live tournament matching Screen 5 Admin table
        foreach (['CQ-9120-L1', 'CQ-4432-L2', 'CQ-8810-L3'] as $code) {
            Coupon::create([
                'tournament_id' => $liveTournament->id,
                'code' => $code,
            ]);
        }

        // =====================================================================
        // TOURNAMENT 3: FINAL (Matches Mockup Screen 4 Public Final Standings)
        // - #1 Team Alpha (142.4) | #2 ChizFan99 (117.6) | #3 ViperSquad (98.2)
        // - #4 DeltaForce (85.0)  | #5 GhostRiders (74.4) | #6 ShadowKill (62.0)
        // =====================================================================
        $finalTournament = Tournament::create([
            'slug' => 'warzone-kill-race-final',
            'title' => $bilingualMap['warzone-kill-race-final']['title'],
            'title_es' => $bilingualMap['warzone-kill-race-final']['title_es'],
            'game_label' => 'BATTLE ROYALE',
            'mode' => 'solo',
            'total_matches' => 5,
            'winning_spots' => 5,
            'max_slots' => 120,
            'prize_pool' => '$1,200 USD',
            'description' => $bilingualMap['warzone-kill-race-final']['description'],
            'description_es' => $bilingualMap['warzone-kill-race-final']['description_es'],
            'starts_at' => now()->subDays(1),
            'status' => Tournament::STATUS_FINAL,
            'lobby_code' => 'CHIZ-9901',
            'lobby_code_updated_at' => now()->subDays(1),
            'discord_proof_url' => 'https://discord.gg/chizqueado',
        ]);

        $finalTeamsData = [
            ['code' => 'CQ-FIN-001', 'name' => 'Team Alpha', 'players' => ['AlphaPro#100'], 'matches' => [[1, 14, 1], [2, 12, 2], [3, 10, 2], [4, 8, 3], [5, 6, 1]]],       // 142.4 PTS
            ['code' => 'CQ-FIN-002', 'name' => 'ChizFan99', 'players' => ['ChizFan99#1234'], 'matches' => [[1, 14, 2], [2, 10, 1], [3, 8, 2], [4, 5, 3], [5, 5, 3]]],     // 117.6 PTS
            ['code' => 'CQ-FIN-003', 'name' => 'ViperSquad', 'players' => ['ViperKing#550'], 'matches' => [[1, 11, 2], [2, 8, 3], [3, 6, 1], [4, 6, 5], [5, 7, 5]]],      // 98.2 PTS
            ['code' => 'CQ-FIN-004', 'name' => 'DeltaForce', 'players' => ['DeltaAce#114'], 'matches' => [[1, 8, 3], [2, 7, 4], [3, 8, 4], [4, 6, 5], [5, 5, 1]]],        // 85.0 PTS
            ['code' => 'CQ-FIN-005', 'name' => 'GhostRiders', 'players' => ['Ghost99#882'], 'matches' => [[1, 7, 3], [2, 7, 4], [3, 7, 5], [4, 6, 6], [5, 6, 6]]],        // 74.4 PTS
            ['code' => 'CQ-FIN-006', 'name' => 'ShadowKill', 'players' => ['ShadowK#771'], 'matches' => [[1, 7, 6], [2, 6, 6], [3, 6, 6], [4, 6, 6], [5, 6, 6]]],         // 62.0 PTS
            ['code' => 'CQ-FIN-007', 'name' => 'FrostBite', 'players' => ['Frosty#339'], 'matches' => [[1, 6, 7], [2, 6, 7], [3, 6, 7], [4, 6, 7], [5, 6, 7]]],           // 54.0 PTS
            ['code' => 'CQ-FIN-008', 'name' => 'BlazeFury', 'players' => ['BlazeF#210'], 'matches' => [[1, 6, 8], [2, 6, 8], [3, 6, 8], [4, 6, 8], [5, 6, 8]]],           // 48.0 PTS
        ];

        foreach ($finalTeamsData as $td) {
            $this->seedTeamWithMatches($finalTournament, $td, false);
        }

        // =====================================================================
        // TOURNAMENT 4: CALCULATING (Verification Stage Demo)
        // =====================================================================
        $calcTournament = Tournament::create([
            'slug' => 'copa-resurgence-verificacion',
            'title' => $bilingualMap['copa-resurgence-verificacion']['title'],
            'title_es' => $bilingualMap['copa-resurgence-verificacion']['title_es'],
            'game_label' => 'WARZONE RESURGENCE',
            'mode' => 'duo',
            'total_matches' => 4,
            'winning_spots' => 3,
            'max_slots' => 60,
            'prize_pool' => '$600 USD',
            'description' => $bilingualMap['copa-resurgence-verificacion']['description'],
            'description_es' => $bilingualMap['copa-resurgence-verificacion']['description_es'],
            'starts_at' => now()->subHours(3),
            'status' => Tournament::STATUS_CALCULATING,
            'lobby_code' => 'CHIZ-4410',
            'lobby_code_updated_at' => now()->subHours(2),
            'discord_proof_url' => 'https://discord.gg/chizqueado',
        ]);

        $calcTeamsData = [
            ['code' => 'CQ-CALC-01', 'name' => 'StormBreakers', 'players' => ['Storm#11', 'Bolt#12'], 'matches' => [[1, 14, 1], [2, 11, 2], [3, 10, 2], [4, 12, 1]]],
            ['code' => 'CQ-CALC-02', 'name' => 'CyberNinjas', 'players' => ['Ninja#21', 'Kuro#22'], 'matches' => [[1, 12, 2], [2, 13, 1], [3, 9, 3], [4, 10, 2]]],
            ['code' => 'CQ-CALC-03', 'name' => 'IronWolves', 'players' => ['Iron#31', 'Claw#32'], 'matches' => [[1, 9, 3], [2, 10, 3], [3, 11, 1], [4, 8, 4]]],
        ];

        foreach ($calcTeamsData as $td) {
            $this->seedTeamWithMatches($calcTournament, $td, false);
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
