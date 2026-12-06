<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\AuthUserResource;
use App\Services\AuthService;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->validated('email'),
            $request->validated('password'),
            $request->validated('device_name'),
            $request->ip(),
        );

        return response()->json([
            'data' => [
                'token' => $result['token'],
                'token_type' => 'Bearer',
                'user' => new AuthUserResource($result['user']->load(['company.settings', 'branch'])),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user());

        return response()->json(['message' => 'Signed out.']);
    }

    public function me(Request $request): AuthUserResource
    {
        // Re-read the row so the resource always works with a complete attribute
        // set (guards may hand over a partially hydrated in-memory instance).
        $user = $request->user()->fresh() ?? $request->user();

        return new AuthUserResource($user->load(['company.settings', 'branch']));
    }

    public function updateProfile(UpdateProfileRequest $request, AuditLogger $audit): AuthUserResource
    {
        $user = $request->user();
        $original = $user->getAttributes();
        $user->fill($request->validated())->save();
        $audit->logChanges('auth.profile_updated', $user, $original);

        return new AuthUserResource($user->load(['company.settings', 'branch']));
    }

    public function updatePassword(UpdatePasswordRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $user->password = $request->validated('password');
        $user->save();

        // Sign out every other device.
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        $audit->log('auth.password_changed', $user, actor: $user);

        return response()->json(['message' => 'Password updated. Other sessions have been signed out.']);
    }
}
