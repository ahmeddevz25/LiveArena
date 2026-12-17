<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LiveArenaWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        $user = User::create([
            'name' => 'Test Admin',
            'email' => 'admin@test.gg',
            'password' => Hash::make('SecretPass123!'),
        ]);

        $resp = $this->postJson('/api/admin/login', [
            'email' => 'admin@test.gg',
            'password' => 'SecretPass123!',
        ]);

        $resp->assertOk();

        return $resp->json('token');
    }

    public function test_scoring_multipliers_match_specification(): void
    {
        $this->assertEquals(30.0, ScoringService::calculatePoints(10, 1)['points']);
        $this->assertEquals(28.0, ScoringService::calculatePoints(10, 2)['points']);
        $this->assertEquals(26.0, ScoringService::calculatePoints(10, 3)['points']);
        $this->assertEquals(24.0, ScoringService::calculatePoints(10, 4)['points']);
        $this->assertEquals(22.0, ScoringService::calculatePoints(10, 5)['points']);
        $this->assertEquals(20.0, ScoringService::calculatePoints(10, 6)['points']);
        $this->assertEquals(18.0, ScoringService::calculatePoints(10, 7)['points']);
        $this->assertEquals(16.0, ScoringService::calculatePoints(10, 8)['points']);
        $this->assertEquals(14.0, ScoringService::calculatePoints(10, 9)['points']);
        $this->assertEquals(12.0, ScoringService::calculatePoints(10, 10)['points']);
        $this->assertEquals(10.0, ScoringService::calculatePoints(10, 11)['points']);
        $this->assertEquals(10.0, ScoringService::calculatePoints(10, 25)['points']);
    }

    public function test_admin_can_save_facebook_social_link_in_profile(): void
    {
        $token = $this->adminToken();
        $auth = ['Authorization' => "Bearer {$token}"];

        $resp = $this->postJson('/api/admin/profile', [
            'brand_name' => 'CHIZQUEADO',
            'brand_subtitle' => 'TOURNAMENTS',
            'handle' => '@chizqueado',
            'display_name' => 'Chizqueado',
            'social_links' => [
                'twitch' => 'twitch.tv/chizqueado',
                'kick' => 'kick.com/chizqueado',
                'facebook' => 'facebook.com/chizqueado',
            ],
        ], $auth);

        $resp->assertOk()
            ->assertJsonPath('profile.social_links.facebook', 'https://facebook.com/chizqueado')
            ->assertJsonPath('profile.social_links.twitch', 'https://twitch.tv/chizqueado')
            ->assertJsonPath('profile.social_links.kick', 'https://kick.com/chizqueado');
    }

    public function test_complete_livearena_workflow_and_client_requirements(): void
    {
        $token = $this->adminToken();
        $auth = ['Authorization' => "Bearer {$token}"];

        // 1. Admin creates a Trio tournament with Banner Image & Rules (Client Req #2)
        $banner = UploadedFile::fake()->image('warzone-banner.png', 1200, 675);
        $createResp = $this->post('/api/admin/tournaments', [
            'title' => 'Warzone Trios Championship',
            'game_label' => 'WARZONE',
            'mode' => 'trio',
            'total_matches' => 3,
            'winning_spots' => 2,
            'max_slots' => 20,
            'prize_pool' => '$1,500 USD',
            'description' => 'Rule 1: Screenshots required. Rule 2: Fair play only.',
            'lobby_code' => 'INIT-1111',
            'discord_proof_url' => 'https://discord.gg/proofs',
            'banner' => $banner,
        ], $auth);

        $createResp->assertCreated();
        $tournamentId = $createResp->json('tournament.id');
        $slug = $createResp->json('tournament.slug');
        $bannerPath = $createResp->json('tournament.banner_path');

        $this->assertNotNull($bannerPath);
        $this->assertEquals('Rule 1: Screenshots required. Rule 2: Fair play only.', $createResp->json('tournament.description'));

        // Public home NEVER exposes lobby_code or discord_proof_url
        $homeResp = $this->getJson('/api/home');
        $homeResp->assertOk();
        $this->assertArrayNotHasKey('lobby_code', $homeResp->json('tournaments.0'));
        $this->assertArrayNotHasKey('discord_proof_url', $homeResp->json('tournaments.0'));

        // 2. Admin bulk-generates 3 coupons
        $genResp = $this->postJson("/api/admin/tournaments/{$tournamentId}/coupons/generate", [
            'count' => 3,
            'prefix' => 'WZ',
        ], $auth);
        $genResp->assertCreated();
        $codes = $genResp->json('generated_codes');
        $this->assertCount(3, $codes);

        // 3. Dynamic roster validation: Trio MUST have exactly 3 player IDs
        $this->postJson("/api/tournaments/{$slug}/register", [
            'coupon_code' => $codes[0],
            'team_name' => 'Incomplete Squad',
            'player_ids' => ['Cap#1', 'Mate#2'],
        ])->assertUnprocessable();

        // Register 3 teams
        $reg1 = $this->postJson("/api/tournaments/{$slug}/register", [
            'coupon_code' => $codes[0],
            'team_name' => 'Team Alpha',
            'player_ids' => ['AlphaCap#1', 'Alpha2#2', 'Alpha3#3'],
        ])->assertCreated();
        $cap1Token = $reg1->json('session_token');
        $team1Id = $reg1->json('team.id');

        // Coupon single-use lock: reusing same coupon for another team fails (409)
        $this->postJson("/api/tournaments/{$slug}/register", [
            'coupon_code' => $codes[0],
            'team_name' => 'Hijacker Team',
            'player_ids' => ['H1#1', 'H2#2', 'H3#3'],
        ])->assertStatus(409);

        $reg2 = $this->postJson("/api/tournaments/{$slug}/register", [
            'coupon_code' => $codes[1],
            'team_name' => 'Team Bravo',
            'player_ids' => ['BravoCap#1', 'Bravo2#2', 'Bravo3#3'],
        ])->assertCreated();
        $cap2Token = $reg2->json('session_token');

        $reg3 = $this->postJson("/api/tournaments/{$slug}/register", [
            'coupon_code' => $codes[2],
            'team_name' => 'Team Charlie',
            'player_ids' => ['CharlieCap#1', 'Charlie2#2', 'Charlie3#3'],
        ])->assertCreated();
        $cap3Token = $reg3->json('session_token');

        // 4. Client Req #1: Captain CAN edit teammate IDs while status is Open
        $this->patchJson("/api/tournaments/{$slug}/roster", [
            'player_ids' => ['AlphaCap#1', 'NewMate2#22', 'NewMate3#33'],
        ], ['X-Captain-Token' => $cap1Token])
            ->assertOk()
            ->assertJsonPath('team.player_ids.1', 'NewMate2#22');

        // Lobby code is NOT visible while status is Open
        $this->getJson("/api/tournaments/{$slug}/live-state", ['X-Captain-Token' => $cap1Token])
            ->assertOk()
            ->assertJsonPath('can_edit_roster', true)
            ->assertJsonPath('lobby_code', null);

        // 5. Cross-device session recovery returns same session token
        $this->postJson("/api/tournaments/{$slug}/recover", ['coupon_code' => $codes[0]])
            ->assertOk()
            ->assertJsonPath('session_token', $cap1Token);

        // 6. Admin switches status to In Progress & updates Lobby Code live
        $this->patchJson("/api/admin/tournaments/{$tournamentId}/status", ['status' => 'in_progress'], $auth)->assertOk();
        $this->patchJson("/api/admin/tournaments/{$tournamentId}/lobby-code", ['lobby_code' => 'LIVE-9999'], $auth)->assertOk();

        // Client Req #1: Roster editing MUST now be locked (403)!
        $this->patchJson("/api/tournaments/{$slug}/roster", [
            'player_ids' => ['AlphaCap#1', 'SneakySub#9', 'NewMate3#33'],
        ], ['X-Captain-Token' => $cap1Token])->assertForbidden();

        // Active captain sees live lobby code immediately
        $this->getJson("/api/tournaments/{$slug}/live-state", ['X-Captain-Token' => $cap1Token])
            ->assertOk()
            ->assertJsonPath('can_edit_roster', false)
            ->assertJsonPath('lobby_code', 'LIVE-9999');

        // 7. Captains submit match results (Team Alpha 1st: 20*3.0=60, Team Bravo 2nd: 15*2.8=42, Team Charlie 3rd: 10*2.6=26)
        $this->postJson("/api/tournaments/{$slug}/matches", ['match_number' => 1, 'kills' => 20, 'placement' => 1], ['X-Captain-Token' => $cap1Token])->assertOk();
        $this->postJson("/api/tournaments/{$slug}/matches", ['match_number' => 1, 'kills' => 15, 'placement' => 2], ['X-Captain-Token' => $cap2Token])->assertOk();
        $this->postJson("/api/tournaments/{$slug}/matches", ['match_number' => 1, 'kills' => 10, 'placement' => 3], ['X-Captain-Token' => $cap3Token])->assertOk();

        // Public standings MUST remain hidden while In Progress
        $this->getJson("/api/tournaments/{$slug}/standings")->assertForbidden();

        // 8. Client Req #3: Admin kicks Team Alpha (#1) -> immediately loses lobby code & recovery, Bravo->#1, Charlie->#2 (now in Top 2!)
        $this->postJson("/api/admin/teams/{$team1Id}/kick", [], $auth)->assertOk();

        $kickedLive = $this->getJson("/api/tournaments/{$slug}/live-state", ['X-Captain-Token' => $cap1Token]);
        $kickedLive->assertOk()
            ->assertJsonPath('is_kicked', true)
            ->assertJsonPath('lobby_code', null)
            ->assertJsonPath('can_submit_matches', false);

        // Kicked captain cannot recover session either
        $this->postJson("/api/tournaments/{$slug}/recover", ['coupon_code' => $codes[0]])->assertForbidden();

        // Kicked captain cannot submit scores
        $this->postJson("/api/tournaments/{$slug}/matches", ['match_number' => 2, 'kills' => 10, 'placement' => 1], ['X-Captain-Token' => $cap1Token])->assertForbidden();

        // 9. Switch to Calculating Results -> submissions locked
        $this->patchJson("/api/admin/tournaments/{$tournamentId}/status", ['status' => 'calculating'], $auth)->assertOk();
        $this->postJson("/api/tournaments/{$slug}/matches", ['match_number' => 2, 'kills' => 5, 'placement' => 2], ['X-Captain-Token' => $cap2Token])->assertForbidden();

        // 10. Switch to Final -> Public standings unlocked, Bravo is #1 & Charlie shifted up to #2 (both Top 2 winners with Discord Proof unlocked!)
        $this->patchJson("/api/admin/tournaments/{$tournamentId}/status", ['status' => 'final'], $auth)->assertOk();

        $standingsResp = $this->getJson("/api/tournaments/{$slug}/standings");
        $standingsResp->assertOk();
        $standings = $standingsResp->json('standings');
        $this->assertCount(2, $standings); // Kicked Team Alpha excluded!
        $this->assertEquals('Team Bravo', $standings[0]['team_name']);
        $this->assertEquals(1, $standings[0]['rank']);
        $this->assertEquals('Team Charlie', $standings[1]['team_name']);
        $this->assertEquals(2, $standings[1]['rank']);
        $this->assertTrue($standings[1]['is_winner']);

        // Winner Discord Proof button unlocked for Charlie (#2 in Top 2)
        $this->getJson("/api/tournaments/{$slug}/live-state", ['X-Captain-Token' => $cap3Token])
            ->assertOk()
            ->assertJsonPath('is_final_winner', true)
            ->assertJsonPath('discord_proof_url', 'https://discord.gg/proofs');

        // Cleanup uploaded test banner
        if ($bannerPath && File::exists(public_path($bannerPath))) {
            File::delete(public_path($bannerPath));
        }
    }
}
