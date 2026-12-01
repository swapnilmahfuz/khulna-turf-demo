<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Creates the first Owner from .env (OWNER_LOGIN, OWNER_NAME, OWNER_PASSWORD). Never changes an existing account's password. */
class OwnerSeeder extends Seeder
{
    public function run(): void
    {
        $login = (string) config('turf.owner.login');
        $password = (string) config('turf.owner.password');
        if ($login === '' || strlen($password) < 8) {
            throw new RuntimeException('Set OWNER_LOGIN and OWNER_PASSWORD (at least 8 characters) in the .env file before seeding.');
        }
        User::query()->firstOrCreate(['login' => $login], [
            'name' => (string) config('turf.owner.name'),
            'password' => $password,   // hashed by the model cast
            'role' => 'owner',
            'is_active' => true,
        ]);
    }
}
