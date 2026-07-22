<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantStaffManagementService
{
    public function __construct(
        private readonly MerchantAccessService $merchantAccessService,
    ) {
    }

    /**
     * @return array{total_admins: int, total_staff: int, active_team_members: int, pending_invites: int}
     */
    public function summary(Store $store): array
    {
        $members = $this->members($store);

        return [
            'total_admins' => $members->where('role', StoreUser::ROLE_ADMIN)->count(),
            'total_staff' => $members->where('role', StoreUser::ROLE_STAFF)->count(),
            'active_team_members' => $members->count(),
            'pending_invites' => 0,
        ];
    }

    /**
     * @return Collection<int, StoreUser>
     */
    public function members(Store $store): Collection
    {
        return StoreUser::query()
            ->with('user')
            ->where('store_id', $store->id)
            ->orderByRaw("case when role = 'admin' then 0 else 1 end")
            ->orderByDesc('updated_at')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    public function permissionOptions(): array
    {
        return $this->merchantAccessService->staffToggleModuleOptions();
    }

    public function addMember(Store $store, string $email, string $role, array $permissions): StoreUser
    {
        $normalizedEmail = strtolower(trim($email));
        $user = User::query()->where('email', $normalizedEmail)->first();

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'email' => 'Ask this team member to create a merchant account first, then add them here.',
            ]);
        }

        if (StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->exists()) {
            throw ValidationException::withMessages([
                'email' => 'This user is already part of your store team.',
            ]);
        }

        return StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => $role,
            'permissions_json' => $this->permissionsForRole($role, $permissions),
        ])->load('user');
    }

    public function updateMember(Store $store, StoreUser $member, string $role, array $permissions): StoreUser
    {
        $this->ensureBelongsToStore($store, $member);

        return DB::transaction(function () use ($store, $member, $role, $permissions): StoreUser {
            $lockedMember = StoreUser::query()
                ->where('store_id', $store->id)
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMember->role === StoreUser::ROLE_ADMIN && $role !== StoreUser::ROLE_ADMIN) {
                $this->ensureAnotherAdminExists($store, $lockedMember->id);
            }

            $lockedMember->forceFill([
                'role' => $role,
                'permissions_json' => $this->permissionsForRole($role, $permissions),
            ])->save();

            return $lockedMember->load('user', 'store');
        });
    }

    public function removeMember(Store $store, StoreUser $member): void
    {
        $this->ensureBelongsToStore($store, $member);

        DB::transaction(function () use ($store, $member): void {
            $lockedMember = StoreUser::query()
                ->where('store_id', $store->id)
                ->whereKey($member->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedMember->role === StoreUser::ROLE_ADMIN) {
                $this->ensureAnotherAdminExists($store, $lockedMember->id);
            }

            $lockedMember->delete();
        });
    }

    public function accessSummary(StoreUser $member): string
    {
        return $this->merchantAccessService->accessSummary($member);
    }

    private function ensureBelongsToStore(Store $store, StoreUser $member): void
    {
        abort_unless($member->store_id === $store->id, 404);
    }

    private function ensureAnotherAdminExists(Store $store, int $ignoringMembershipId): void
    {
        $otherAdminExists = StoreUser::query()
            ->where('store_id', $store->id)
            ->where('role', StoreUser::ROLE_ADMIN)
            ->whereKeyNot($ignoringMembershipId)
            ->exists();

        if (! $otherAdminExists) {
            throw ValidationException::withMessages([
                'role' => 'At least one Store Admin must remain for this store.',
            ]);
        }
    }

    /**
     * @param  array<int, mixed>  $permissions
     * @return list<string>|null
     */
    private function permissionsForRole(string $role, array $permissions): ?array
    {
        if ($role === StoreUser::ROLE_ADMIN) {
            return null;
        }

        return $this->merchantAccessService->normalizePermissions($permissions);
    }
}
