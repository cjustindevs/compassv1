<?php

namespace App\Console\Commands;

use App\Models\SystemAdministrator;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Creates one Administrator from the server shell (for example Render > Shell), for addresses that
 * cannot receive an invitation email. The password is typed twice with hidden input, so it is never
 * stored in the code, the command line or the shell history. Two-factor sign-in is still required at
 * the first sign-in. An email that already has an account is never changed.
 */
class CreateAdministrator extends Command
{
    protected $signature = 'compass:create-admin {email : The new Administrator\'s email} {--first=COMPASS : First name} {--last=Administrator : Last name}';

    protected $description = 'Create an Administrator account; asks for the password with hidden input';

    public function handle(AuditLogger $audit): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $first = trim((string) $this->option('first')) ?: 'COMPASS';
        $last = trim((string) $this->option('last')) ?: 'Administrator';
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
            $this->error('This email already has an account. It was left unchanged.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (8+ characters with upper and lower case, a number and a symbol)');
        $errors = Validator::make(['password' => $password], ['password' => ['required', Password::defaults()]])->errors();
        if ($errors->isNotEmpty()) {
            $this->error($errors->first('password'));

            return self::FAILURE;
        }
        if (! hash_equals($password, (string) $this->secret('Type the password again'))) {
            $this->error('The passwords do not match. Nothing was created.');

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($email, $password, $first, $last) {
            $user = User::create(['name' => $first.' '.$last, 'email' => $email, 'password' => $password, 'role' => 'admin']);
            // Not mass-assignable on purpose: set the same way an accepted invitation does.
            $user->forceFill(['is_active' => true, 'email_verified_at' => now(), 'approval_status' => 'approved', 'approved_at' => now()])->save();
            SystemAdministrator::create(['user_account_id' => $user->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email]);

            return $user;
        });
        $audit->record(null, 'account_created', 'users', 'Administrator account created from the server shell: '.$user->name, null, $user);

        $this->info('Administrator created: '.$email.'. Sign in with it; two-factor sign-in is set up at the first sign-in.');

        return self::SUCCESS;
    }
}
