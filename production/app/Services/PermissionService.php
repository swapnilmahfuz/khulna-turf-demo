<?php

namespace App\Services;

use App\Models\User;
use App\Support\Capabilities;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what (docs/06). The Owner may do everything. Others: a per-user override (grant or denial)
 * wins over the role default. Unknown permission keys are always refused.
 */
class PermissionService
{
    /** @var array<string,array<int,string>> role => permission keys */
    private array $roleCache = [];

    /** @var array<int,array<string,bool>> user id => key => allow */
    private array $userCache = [];

    public function can(?User $user, string $key): bool
    {
        if ($user === null || ! $user->is_active || ! array_key_exists($key, Capabilities::ALL)) {
            return false;
        }
        if ($user->role === 'owner') {
            return true;
        }
        if ($user->role === 'partner') {
            return $key !== 'pin.set';   // R78: everything the Owner has, except setting the void PIN
        }
        $overrides = $this->userCache[$user->id] ??= DB::table('user_permissions')
            ->join('permissions', 'permissions.id', '=', 'user_permissions.permission_id')
            ->where('user_permissions.user_id', $user->id)
            ->pluck('user_permissions.allow', 'permissions.key')
            ->map(fn ($v) => (bool) $v)->all();
        if (array_key_exists($key, $overrides)) {
            return $overrides[$key];
        }
        $roleKeys = $this->roleCache[$user->role] ??= DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role', $user->role)
            ->pluck('permissions.key')->all();

        return in_array($key, $roleKeys, true);
    }

    /** Owner grants or denies one permission to one user (e.g. Staff gets prices.edit). null removes the override. */
    public function setUserOverride(User $by, User $target, string $key, ?bool $allow): void
    {
        abort_unless($by->isOwnerLike(), 403);
        abort_unless(array_key_exists($key, Capabilities::ALL), 422);
        DB::transaction(function () use ($by, $target, $key, $allow) {
            $permissionId = DB::table('permissions')->where('key', $key)->value('id');
            if ($permissionId === null) {
                // an update whose database step was not finished can leave a new permission without its row: add what is missing instead of failing (the seeder is safe to repeat)
                app(PermissionSeeder::class)->run();
                $this->flush();
                $permissionId = DB::table('permissions')->where('key', $key)->value('id');
            }
            $before = DB::table('user_permissions')->where('user_id', $target->id)->where('permission_id', $permissionId)->value('allow');
            DB::table('user_permissions')->where('user_id', $target->id)->where('permission_id', $permissionId)->delete();
            if ($allow !== null) {
                DB::table('user_permissions')->insert(['user_id' => $target->id, 'permission_id' => $permissionId, 'allow' => $allow, 'created_at' => now(), 'updated_at' => now()]);
            }
            app(Audit::class)->record('permission.override', $target, ['key' => $key, 'allow' => $before === null ? null : (bool) $before], ['key' => $key, 'allow' => $allow], $by);
        });
        unset($this->userCache[$target->id]);
    }

    public function flush(): void
    {
        $this->roleCache = [];
        $this->userCache = [];
    }
}
