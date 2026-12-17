<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid email or password.',
            ], 401);
        }

        $token = $user->createToken('admin-panel')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'master_email_required' => $this->configuredMasterEmail() !== '',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function verifyMaster(Request $request): JsonResponse
    {
        $rules = [
            'master_pin' => ['required', 'string'],
        ];
        if ($this->configuredMasterEmail() !== '') {
            $rules['master_email'] = ['required', 'email'];
        }

        $validated = $request->validate($rules);

        if (! $this->isValidMasterAuth($validated['master_pin'], $validated['master_email'] ?? null)) {
            return response()->json([
                'message' => 'Invalid Master Security credentials. Owner access required.',
            ], 403);
        }

        return response()->json([
            'verified' => true,
            'message' => 'Master Security unlocked.',
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $rules = [
            'master_pin' => ['required', 'string'],
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
        if ($this->configuredMasterEmail() !== '') {
            $rules['master_email'] = ['required', 'email'];
        }

        $validated = $request->validate($rules);

        if (! $this->isValidMasterAuth($validated['master_pin'], $validated['master_email'] ?? null)) {
            return response()->json([
                'message' => 'Invalid Master Security credentials. Owner access required.',
            ], 403);
        }

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        return response()->json(['message' => 'Password updated successfully.']);
    }

    public function updateCredentials(Request $request): JsonResponse
    {
        $user = $request->user();

        $rules = [
            'master_pin' => ['required', 'string'],
            'current_password' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'new_password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ];
        if ($this->configuredMasterEmail() !== '') {
            $rules['master_email'] = ['required', 'email'];
        }

        $validated = $request->validate($rules);

        if (! $this->isValidMasterAuth($validated['master_pin'], $validated['master_email'] ?? null)) {
            return response()->json([
                'message' => 'Invalid Master Security credentials. Owner access required.',
            ], 403);
        }

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect.',
            ], 422);
        }

        $updates = [
            'email' => strtolower(trim($validated['email'])),
        ];

        if (! empty($validated['new_password'])) {
            $updates['password'] = Hash::make($validated['new_password']);
        }

        $user->update($updates);

        return response()->json([
            'message' => ! empty($validated['new_password'])
                ? 'Admin email & password updated successfully.'
                : 'Admin email updated successfully.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
        ]);
    }

    private function configuredMasterPin(): string
    {
        return trim((string) config('services.master_security.pin', '202699'));
    }

    private function configuredMasterEmail(): string
    {
        return strtolower(trim((string) config('services.master_security.email', '')));
    }

    private function isValidMasterAuth(string $pin, ?string $email = null): bool
    {
        $expectedPin = $this->configuredMasterPin();
        if ($expectedPin === '' || ! hash_equals($expectedPin, trim($pin))) {
            return false;
        }

        $expectedEmail = $this->configuredMasterEmail();
        if ($expectedEmail !== '') {
            $providedEmail = strtolower(trim((string) $email));
            if (! hash_equals($expectedEmail, $providedEmail)) {
                return false;
            }
        }

        return true;
    }
}
