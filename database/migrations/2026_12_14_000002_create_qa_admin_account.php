<?php

use App\Models\{SystemAdministrator, User};
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Log, Validator};
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Str;

/**
 * One extra Administrator for testing, created from two Render environment settings so no
 * email or password is ever stored in the code: QA_ADMIN_EMAIL and QA_ADMIN_PASSWORD (same password
 * rule as everywhere else in COMPASS). Set both before deploying. Two-factor is still required at the first sign-in.
 * Does nothing if either setting is missing or the email already has an account.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Read the process environment directly: env() is empty once the config is cached.
        $email = Str::lower(trim((string) (getenv('QA_ADMIN_EMAIL') ?: ($_SERVER['QA_ADMIN_EMAIL'] ?? ''))));
        $password = (string) (getenv('QA_ADMIN_PASSWORD') ?: ($_SERVER['QA_ADMIN_PASSWORD'] ?? ''));

        $passwordOk = Validator::make(['password' => $password], ['password' => ['required', Password::defaults()]])->passes();
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $passwordOk) {
            Log::warning('QA admin not created: set QA_ADMIN_EMAIL and QA_ADMIN_PASSWORD (8+ characters with upper and lower case, a number and a symbol).');

            return;
        }
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
            Log::info('QA admin not created: the email already has an account.');

            return;
        }

        DB::transaction(function () use ($email, $password) {
            $user = User::create(['name' => 'QA Administrator', 'email' => $email, 'password' => $password, 'role' => 'admin']);
            // Not mass-assignable on purpose: set the same way an accepted invitation does.
            $user->forceFill(['is_active' => true, 'email_verified_at' => now(), 'approval_status' => 'approved', 'approved_at' => now()])->save();
            SystemAdministrator::create(['user_account_id' => $user->id, 'first_name' => 'QA', 'last_name' => 'Administrator', 'email' => $email]);
        });
    }

    public function down(): void
    {
        // Accounts are never deleted by a rollback; deactivate it from Admin > Users instead.
    }
};
