<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Company user lifecycle. Every method assumes the caller has already been
 * authorised by UserPolicy and that `$user` belongs to the current tenant.
 */
final class UserService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Create a company user and e-mail them an invitation to set a password.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $roles
     */
    public function create(int $companyId, array $data, array $roles, User $actor): User
    {
        $this->assertAssignableRoles($roles);

        return $this->createAndInvite($companyId, $data, $roles, $actor);
    }

    /**
     * Customer portal account: linked to one customer, with the customer role
     * only. Invited by e-mail to choose a password, like staff accounts.
     *
     * @param  array<string, mixed>  $data
     */
    public function createCustomerUser(Customer $customer, array $data, User $actor): User
    {
        return $this->createAndInvite($customer->company_id, [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'job_title' => $data['job_title'] ?? null,
        ], [Role::Customer->value], $actor, $customer->id);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $roles
     */
    private function createAndInvite(int $companyId, array $data, array $roles, User $actor, ?int $customerId = null): User
    {
        $user = DB::transaction(function () use ($companyId, $data, $roles, $actor, $customerId) {
            $user = new User([
                ...$data,
                'email' => Str::lower($data['email']),
                // Unknown random password: the user sets their own through the invitation.
                'password' => Str::password(40),
            ]);
            $user->company_id = $companyId;
            $user->customer_id = $customerId;
            $user->status = UserStatus::Active;
            $user->save();
            $user->syncRoles($roles);

            $this->audit->log($customerId ? 'customer_portal.user_created' : 'user.created', $user, new: [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $roles,
                'customer_id' => $customerId,
            ], actor: $actor);

            return $user;
        });

        $token = Password::broker()->createToken($user);
        $user->notify(new UserInvitationNotification($token, (string) $user->company?->name));

        return $user;
    }

    public function update(User $user, array $data, User $actor): User
    {
        $original = $user->getAttributes();

        if (isset($data['email'])) {
            $data['email'] = Str::lower($data['email']);
        }

        $user->fill($data);
        $user->save();

        $this->audit->logChanges('user.updated', $user, $original, ['actor_id' => $actor->id]);

        return $user;
    }

    public function activate(User $user, User $actor): User
    {
        if ($user->status === UserStatus::Active) {
            return $user;
        }

        $from = $user->status;
        $user->status = UserStatus::Active;
        $user->save();

        $this->audit->log('user.activated', $user, ['status' => $from->value], ['status' => UserStatus::Active->value], actor: $actor);

        return $user;
    }

    public function deactivate(User $user, User $actor): User
    {
        if ($user->is($actor)) {
            throw new BusinessRuleException('You cannot deactivate your own account.', 'CANNOT_DEACTIVATE_SELF');
        }

        return DB::transaction(function () use ($user, $actor) {
            $this->assertNotLastAdmin($user);

            $from = $user->status;
            $user->status = UserStatus::Inactive;
            $user->save();

            // Revoke every active session token immediately.
            $user->tokens()->delete();

            $this->audit->log('user.deactivated', $user, ['status' => $from->value], ['status' => UserStatus::Inactive->value], actor: $actor);

            return $user;
        });
    }

    /** @param  list<string>  $roles */
    public function syncRoles(User $user, array $roles, User $actor): User
    {
        $this->assertAssignableRoles($roles);

        return DB::transaction(function () use ($user, $roles, $actor) {
            $before = $user->getRoleNames()->all();

            if (in_array(Role::CompanyAdmin->value, $before, true) && ! in_array(Role::CompanyAdmin->value, $roles, true)) {
                if ($user->is($actor)) {
                    throw new BusinessRuleException('You cannot remove your own administrator role.', 'CANNOT_DEMOTE_SELF');
                }
                $this->assertNotLastAdmin($user);
            }

            $user->syncRoles($roles);
            $this->audit->log('user.roles_changed', $user, ['roles' => $before], ['roles' => $roles], actor: $actor);

            return $user->load('roles');
        });
    }

    /**
     * Grant direct permissions in addition to role permissions. An actor can
     * only grant permissions they hold themselves, which prevents escalation.
     *
     * @param  list<string>  $permissions
     */
    public function syncDirectPermissions(User $user, array $permissions, User $actor): User
    {
        $tenantPermissions = Permission::values(Permission::tenant());
        $invalid = array_diff($permissions, $tenantPermissions);

        if ($invalid !== []) {
            throw new BusinessRuleException('Some permissions cannot be granted.', 'INVALID_PERMISSIONS', [
                'permissions' => ['Not assignable: '.implode(', ', $invalid)],
            ]);
        }

        $notHeld = array_values(array_filter($permissions, fn (string $p) => ! $actor->hasPermissionTo($p)));

        if ($notHeld !== []) {
            throw new BusinessRuleException('You cannot grant permissions you do not hold.', 'PERMISSION_ESCALATION', [
                'permissions' => ['Not held by you: '.implode(', ', $notHeld)],
            ], 403);
        }

        $before = $user->getDirectPermissions()->pluck('name')->all();
        $user->syncPermissions($permissions);

        $this->audit->log('user.permissions_changed', $user, ['permissions' => $before], ['permissions' => $permissions], actor: $actor);

        return $user->load('permissions');
    }

    public function sendPasswordReset(User $user, User $actor): void
    {
        if (! $user->isActive()) {
            throw new BusinessRuleException('Password resets can only be sent to active users.', 'USER_NOT_ACTIVE');
        }

        $status = Password::broker()->sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            throw new BusinessRuleException(__($status), 'PASSWORD_RESET_THROTTLED', status: 429);
        }

        $this->audit->log('user.password_reset_sent', $user, actor: $actor);
    }

    /** @param  list<string>  $roles */
    private function assertAssignableRoles(array $roles): void
    {
        $allowed = array_map(fn (Role $r) => $r->value, Role::assignableByCompany());
        $invalid = array_diff($roles, $allowed);

        if ($invalid !== []) {
            throw new BusinessRuleException('Some roles cannot be assigned.', 'INVALID_ROLES', [
                'roles' => ['Not assignable: '.implode(', ', $invalid)],
            ], 403);
        }
    }

    private function assertNotLastAdmin(User $user): void
    {
        if (! $user->hasRole(Role::CompanyAdmin->value)) {
            return;
        }

        // Lock the company's admin rows so two concurrent demotions cannot both succeed.
        $activeAdmins = User::query()
            ->where('company_id', $user->company_id)
            ->where('status', UserStatus::Active->value)
            ->role(Role::CompanyAdmin->value)
            ->lockForUpdate()
            ->pluck('id');

        if ($activeAdmins->count() <= 1 && $activeAdmins->contains($user->id)) {
            throw new BusinessRuleException(
                'A company must keep at least one active administrator.',
                'LAST_COMPANY_ADMIN',
            );
        }
    }
}
