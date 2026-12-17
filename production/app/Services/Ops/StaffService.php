<?php

namespace App\Services\Ops;

use App\Exceptions\BookingException;
use App\Models\User;
use App\Services\Audit;
use App\Services\PermissionService;
use App\Support\Capabilities;
use App\Support\Phone;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\DB;

/** Staff management (Owner only): create people, set their role, switch them off, reset passwords, grant the gear (⚙) permissions. */
class StaffService
{
    /** The permissions the Owner may grant one by one (docs/06 ⚙ rows). */
    public const GRANTABLE = ['prices.edit', 'inventory.manage', 'reports.finance'];

    public const ROLES = ['staff', 'pos_operator'];

    /** R78: the roles a new person can be added as. A Managing partner is added here too, but afterwards NOBODY can change, switch off or reset one in the app. */
    public const CREATE_ROLES = ['staff', 'pos_operator', 'partner'];

    /** Everything the Owner can tick on or off for a person. Only adding people and roles (staff.manage) stays with the Owner alone. */
    public static function tickable(): array
    {
        return array_values(array_filter(Capabilities::keys(), fn (string $k) => $k !== 'staff.manage'));
    }

    public function __construct(private Audit $audit, private PermissionService $permissions) {}

    private function owner(User $by): void
    {
        abort_unless($this->permissions->can($by, 'staff.manage'), 403);
    }

    private function cleanLogin(string $login): string
    {
        $login = trim($login);
        if (! str_contains($login, '@')) {
            $login = Phone::normalize($login) ?? $login;     // +8801712345678 is stored as 01712345678
        }
        if (! preg_match('/^01[3-9]\d{8}$/', $login) && ! filter_var($login, FILTER_VALIDATE_EMAIL)) {
            throw BookingException::invalid('The login must be a mobile number (01XXXXXXXXX) or an email address.');
        }

        return mb_strtolower($login);
    }

    private function cleanPassword(string $password): string
    {
        if (mb_strlen($password) < 8 || mb_strlen($password) > 100) {
            throw BookingException::invalid('The password must be at least 8 characters.');
        }

        return $password;
    }

    private function cleanName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 100) {
            throw BookingException::invalid('Enter the name (up to 100 characters).');
        }

        return $name;
    }

    private function cleanRole(string $role, bool $creating = false): string
    {
        if (! in_array($role, $creating ? self::CREATE_ROLES : self::ROLES, true)) {
            throw BookingException::invalid($creating ? 'Choose Staff, POS Operator or Managing partner.' : 'Choose Staff or POS Operator.');
        }

        return $role;
    }

    /** The Owner and the Managing partners are never changed by anybody in the app (R78). */
    private function isProtected(User $u): bool
    {
        return in_array($u->role, ['owner', 'partner'], true);
    }

    public function create(User $by, string $name, string $login, string $role, string $password, ?array $ticks = null): int
    {
        $this->owner($by);
        $name = $this->cleanName($name);
        $login = $this->cleanLogin($login);
        $role = $this->cleanRole($role, true);
        $password = $this->cleanPassword($password);

        return DB::transaction(function () use ($by, $name, $login, $role, $password, $ticks) {
            if (DB::table('users')->whereRaw('LOWER(login) = ?', [$login])->exists()) {
                throw BookingException::invalid('Someone already uses this login.');
            }
            $u = User::create(['name' => $name, 'login' => $login, 'password' => $password, 'role' => $role, 'is_active' => true]);
            $this->audit->record('staff.create', $u, null, ['name' => $name, 'login' => $login, 'role' => $role], $by);
            if ($ticks !== null && $role !== 'partner') {
                $this->applyTicks($by, $u->id, $ticks);
            }

            return $u->id;
        }, 3);
    }

    /**
     * Set exactly which features a person may use. $ticks = the keys that are ON. Anything the role gives by default and is left ticked
     * needs no override; only the differences are stored (and audited). staff.manage can never be given.
     *
     * @param  array<int,string>  $ticks
     */
    public function applyTicks(User $by, int $id, array $ticks): void
    {
        $this->owner($by);
        $u = User::findOrFail($id);
        if ($this->isProtected($u)) {
            throw BookingException::invalid('The Owner and a Managing partner already have everything.');
        }
        $on = array_flip(array_intersect($ticks, self::tickable()));
        if (DB::table('permissions')->count() < count(Capabilities::ALL)) {
            app(PermissionSeeder::class)->run();   // a permission row is missing (an unfinished update): add it, then go on
            $this->permissions->flush();
        }
        foreach (self::tickable() as $key) {
            $default = Capabilities::roleHasByDefault($u->role, $key);
            $want = isset($on[$key]);
            $pid = DB::table('permissions')->where('key', $key)->value('id');
            $current = $pid === null ? null : DB::table('user_permissions')->where('user_id', $u->id)->where('permission_id', $pid)->value('allow');
            $target = $want === $default ? null : $want;      // null = no override, follow the role
            if (($current === null ? null : (bool) $current) !== $target) {
                $this->permissions->setUserOverride($by, $u, $key, $target);
            }
        }
    }

    /** The keys that are ON for this person right now (role default plus their own changes). @return array<int,string> */
    public function ticksOf(User $u): array
    {
        return array_values(array_filter(self::tickable(), fn (string $k) => $this->permissions->can($u, $k)));
    }

    public function update(User $by, int $id, string $name, string $role): void
    {
        $this->owner($by);
        $name = $this->cleanName($name);
        $role = $this->cleanRole($role);
        DB::transaction(function () use ($by, $id, $name, $role) {
            $u = User::query()->lockForUpdate()->findOrFail($id);
            if ($this->isProtected($u)) {
                throw BookingException::invalid('The Owner and a Managing partner cannot be changed here.');
            }
            $before = ['name' => $u->name, 'role' => $u->role];
            $u->update(['name' => $name, 'role' => $role]);
            $this->permissions->flush();
            $this->audit->record('staff.update', $u, $before, ['name' => $name, 'role' => $role], $by);
        }, 3);
    }

    /** Switch a person off or on. Their history stays; a switched-off person cannot log in and loses open sessions. */
    public function setActive(User $by, int $id, bool $active): void
    {
        $this->owner($by);
        DB::transaction(function () use ($by, $id, $active) {
            $u = User::query()->lockForUpdate()->findOrFail($id);
            if ($u->id === $by->id || $this->isProtected($u)) {
                throw BookingException::invalid('The Owner and a Managing partner cannot be switched off here.');
            }
            $u->update(['is_active' => $active]);
            if (! $active) {
                DB::table('sessions')->where('user_id', $u->id)->delete();
            }
            $this->audit->record($active ? 'staff.activate' : 'staff.deactivate', $u, null, null, $by);
        }, 3);
    }

    public function resetPassword(User $by, int $id, string $password): void
    {
        $this->owner($by);
        $password = $this->cleanPassword($password);
        DB::transaction(function () use ($by, $id, $password) {
            $u = User::query()->lockForUpdate()->findOrFail($id);
            if ($this->isProtected($u) && $u->id !== $by->id) {
                throw BookingException::invalid('Only that person can change the password of the Owner or of a Managing partner.');
            }
            $u->update(['password' => $password, 'pin_failed_count' => 0, 'pin_locked_until' => null]);
            DB::table('sessions')->where('user_id', $u->id)->delete();   // they must log in again with the new password
            $this->audit->record('staff.password_reset', $u, null, null, $by);   // the password is never logged
        }, 3);
    }

    /** Grant or take back one gear permission for one person. */
    public function setPermission(User $by, int $id, string $key, bool $allow): void
    {
        $this->owner($by);
        if (! in_array($key, self::GRANTABLE, true)) {
            throw BookingException::invalid('That permission cannot be given one by one.');
        }
        $u = User::findOrFail($id);
        if ($this->isProtected($u)) {
            throw BookingException::invalid('The Owner and a Managing partner already have everything.');
        }
        $this->permissions->setUserOverride($by, $u, $key, $allow ? true : null);
    }

    /** @return array<int,array<string,mixed>> */
    public function all(): array
    {
        return DB::table('users')->where('is_system', false)->orderByRaw("FIELD(role,'owner','partner','staff','pos_operator')")->orderBy('name')->get()
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'login' => $u->login, 'role' => $u->role, 'is_active' => (bool) $u->is_active, 'last_login_at' => $u->last_login_at,
                'ticks' => in_array($u->role, ['owner', 'partner'], true) ? [] : $this->ticksOf(User::findOrFail($u->id))])->all();
    }
}
