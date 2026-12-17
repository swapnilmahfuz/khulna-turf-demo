<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** R78: a new role, "Managing partner" (value `partner`): everything the Owner can do, except setting the void PIN, and nobody can remove it in the app. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users MODIFY role ENUM('owner','partner','staff','pos_operator') NOT NULL");
        DB::statement("ALTER TABLE role_permissions MODIFY role ENUM('owner','partner','staff','pos_operator') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users MODIFY role ENUM('owner','staff','pos_operator') NOT NULL");
        DB::statement("ALTER TABLE role_permissions MODIFY role ENUM('owner','staff','pos_operator') NOT NULL");
    }
};
