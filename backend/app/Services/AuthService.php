<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AuthService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @return array{user: User, token: string}
     */
    public function login(string $email, string $password, ?string $deviceName, ?string $ip): array
    {
        $user = User::query()->where('email', Str::lower($email))->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            $this->audit->log('auth.login_failed', $user, metadata: ['email' => Str::lower($email)], companyId: $user?->company_id, actor: null);

            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        if ($user->status === UserStatus::Inactive) {
            $this->audit->log('auth.login_blocked', $user, metadata: ['reason' => 'inactive'], actor: $user);

            throw new BusinessRuleException(
                'Your account has been deactivated. Contact your company administrator.',
                'ACCOUNT_INACTIVE',
                status: 403,
            );
        }

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->save();

        $token = $user->createToken($deviceName ?: 'web')->plainTextToken;

        $this->audit->log('auth.login', $user, actor: $user);

        return ['user' => $user, 'token' => $token];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
        $this->audit->log('auth.logout', $user, actor: $user);
    }
}
