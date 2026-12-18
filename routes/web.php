<?php

use App\Models\CreatorProfile;
use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Serve the Vue 3 SPA for all non-API routes, hydrating initial home data on "/" for instant LCP & zero CLS
Route::get('/{any?}', function (Request $request) {
    $initialHome = null;

    try {
        $profile = CreatorProfile::first();
        if ($request->path() === '/') {
            $tournaments = Tournament::query()
                ->withCount(['activeTeams as registered_teams_count'])
                ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'calculating' THEN 3 WHEN 'final' THEN 4 ELSE 5 END")
                ->orderByDesc('created_at')
                ->get();

            $initialHome = [
                'profile' => $profile,
                'tournaments' => $tournaments,
                'server_time' => now()->toIso8601String(),
            ];
        } elseif ($profile) {
            $initialHome = [
                'profile' => $profile,
                'tournaments' => null,
                'server_time' => now()->toIso8601String(),
            ];
        }
    } catch (\Throwable) {
        $initialHome = null;
    }

    return view('app', ['initialHome' => $initialHome]);
})->where('any', '^(?!api|uploads).*$');
