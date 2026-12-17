<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\CaptainController;
use App\Http\Controllers\Api\PublicController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public & Player API Routes
|--------------------------------------------------------------------------
*/
Route::get('/home', [PublicController::class, 'home']);
Route::get('/tournaments/{slug}', [PublicController::class, 'tournament']);
Route::get('/tournaments/{slug}/standings', [PublicController::class, 'standings']);

// Captain registration, session recovery, roster edit (Open only), live room & match reporting
Route::post('/tournaments/{slug}/validate-coupon', [CaptainController::class, 'validateCoupon']);
Route::post('/tournaments/{slug}/register', [CaptainController::class, 'register']);
Route::post('/tournaments/{slug}/recover', [CaptainController::class, 'recover']);
Route::get('/tournaments/{slug}/live-state', [CaptainController::class, 'liveState']);
Route::patch('/tournaments/{slug}/roster', [CaptainController::class, 'updateRoster']);
Route::post('/tournaments/{slug}/matches', [CaptainController::class, 'submitMatch']);

/*
|--------------------------------------------------------------------------
| Admin Authentication & Control Panel API Routes (English Only)
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        Route::post('/verify-master', [AdminAuthController::class, 'verifyMaster']);
        Route::post('/change-password', [AdminAuthController::class, 'changePassword']);
        Route::post('/update-credentials', [AdminAuthController::class, 'updateCredentials']);

        // Creator Profile & Social Links
        Route::get('/profile', [AdminController::class, 'getProfile']);
        Route::post('/profile', [AdminController::class, 'updateProfile']);

        // Tournaments Management
        Route::get('/tournaments', [AdminController::class, 'listTournaments']);
        Route::post('/tournaments', [AdminController::class, 'storeTournament']);
        Route::post('/tournaments/{id}', [AdminController::class, 'updateTournament']);
        Route::delete('/tournaments/{id}', [AdminController::class, 'deleteTournament']);
        Route::patch('/tournaments/{id}/status', [AdminController::class, 'updateStatus']);
        Route::patch('/tournaments/{id}/lobby-code', [AdminController::class, 'updateLobbyCode']);

        // Bulk Coupon Generator
        Route::get('/tournaments/{id}/coupons', [AdminController::class, 'listCoupons']);
        Route::post('/tournaments/{id}/coupons/generate', [AdminController::class, 'generateCoupons']);
        Route::delete('/tournaments/{tournamentId}/coupons/{couponId}', [AdminController::class, 'deleteCoupon']);

        // Teams, Score Editing & Kick/Disqualify
        Route::get('/tournaments/{id}/teams', [AdminController::class, 'listTeams']);
        Route::put('/teams/{teamId}/matches', [AdminController::class, 'updateTeamMatch']);
        Route::delete('/teams/{teamId}/matches/{matchNumber}', [AdminController::class, 'deleteTeamMatch']);
        Route::post('/teams/{teamId}/kick', [AdminController::class, 'kickTeam']);
        Route::post('/teams/{teamId}/restore', [AdminController::class, 'restoreTeam']);
    });
});
