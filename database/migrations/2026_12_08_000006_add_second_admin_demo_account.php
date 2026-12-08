<?php

use Database\Seeders\DemoAccountsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the admin@compass.local administrator (password Admin@123) to databases that were seeded
 * before it existed. The deployed site skips the seeders once demo accounts are present, so a
 * one-time migration is how it reaches the live database. An existing account is left unchanged.
 * Tests build their own users, so this is skipped while they run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        DemoAccountsSeeder::ensureAdmin();
    }

    public function down(): void
    {
        // Accounts are never deleted by rolling back a migration.
    }
};
