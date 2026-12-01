<?php

namespace Database\Seeders;

use App\Support\Capabilities;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Permission keys and the role defaults from docs/06. Safe to run again: it only adds what is missing. */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Capabilities::ALL as $key => $row) {
            DB::table('permissions')->updateOrInsert(['key' => $key], ['label' => $row[0], 'updated_at' => now(), 'created_at' => now()]);
        }
        $ids = DB::table('permissions')->pluck('id', 'key');
        foreach (['owner', 'staff', 'pos_operator'] as $role) {
            foreach (Capabilities::keys() as $key) {
                if (Capabilities::roleHasByDefault($role, $key)) {
                    DB::table('role_permissions')->updateOrInsert(['role' => $role, 'permission_id' => $ids[$key]], ['updated_at' => now(), 'created_at' => now()]);
                }
            }
        }
    }
}
