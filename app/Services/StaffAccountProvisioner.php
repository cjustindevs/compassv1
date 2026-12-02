<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Accounts that staff add for their team (an Adviser adds a Moderator, a Moderator adds a Helper).
 * The new person gets an active account with a random password nobody knows and an emailed link
 * to set their own. Emails already used by any account or by the role's profile table are refused.
 */
class StaffAccountProvisioner
{
    /**
     * @param  class-string<Model>  $profileModel
     * @param  array{first_name:string,last_name:string,email:string}  $person
     * @param  array<string, mixed>  $profileExtra  extra profile columns
     * @param  (callable(User, Model): void)|null  $after  runs inside the same transaction
     */
    public function create(string $role, string $profileModel, array $person, array $profileExtra, string $mailSubject, string $mailIntro, ?callable $after = null): Model
    {
        $email = Str::lower(trim($person['email']));
        $profileTable = (new $profileModel)->getTable();
        $taken = fn () => User::whereRaw('LOWER(email) = ?', [$email])->exists()
            || DB::table($profileTable)->whereRaw('LOWER(email) = ?', [$email])->exists();
        if ($taken()) {
            throw ValidationException::withMessages(['email' => 'This email already belongs to a COMPASS account.']);
        }

        try {
            $profile = DB::transaction(function () use ($role, $profileModel, $person, $profileExtra, $email, $after) {
                $user = User::create([
                    'name' => trim($person['first_name']).' '.trim($person['last_name']),
                    'email' => $email,
                    'password' => Str::password(32),
                    'role' => $role,
                    'is_active' => true,
                    // Helpers confirm their email themselves (set-password link or emailed code).
                    'email_verified_at' => $role === 'helper' ? null : now(),
                ]);
                $profile = $profileModel::create(['user_account_id' => $user->id, 'first_name' => trim($person['first_name']),
                    'last_name' => trim($person['last_name']), 'email' => $email] + $profileExtra);
                if ($after) {
                    $after($user, $profile);
                }

                return $profile;
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['email' => 'This email already belongs to a COMPASS account.']);
        }

        // Mail problems never undo the account; the person can still use Forgot password.
        try {
            $user = $profile->user;
            $token = Password::broker()->createToken($user);
            app(StaffMailService::class)->enqueue($user, 'account-created-'.$user->id, $mailSubject,
                $mailIntro.' Set your password here: '.url(route('password.reset', ['token' => $token, 'email' => $user->email], false)));
        } catch (\Throwable $e) {
            report($e);
        }

        return $profile;
    }
}
