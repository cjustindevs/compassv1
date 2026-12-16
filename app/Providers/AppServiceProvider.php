<?php

namespace App\Providers;

use App\Http\ViewComposers\SidebarComposer;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Services\Backup\DatabaseDumpTool::class, \App\Services\Backup\PostgresDumpTool::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Validation\Rules\Password::defaults(fn () => \Illuminate\Validation\Rules\Password::min(8)->mixedCase()->numbers()->symbols());
        // One pagination look everywhere (the framework default switches to dark colours on devices in dark mode).
        \Illuminate\Pagination\Paginator::defaultView('vendor.pagination.compass');
        $this->registerViewComposers();
        // A staff member whose password was reset accepts the confidentiality agreement again at their next sign-in.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\PasswordReset::class,
            fn (\Illuminate\Auth\Events\PasswordReset $event) => app(\App\Services\StaffAgreement::class)->requireAgain($event->user));
        // The per-request sidebar memo must not outlive a change to the data it summarises.
        foreach ([\App\Models\Helper::class, \App\Models\Session::class] as $model) {
            $model::saved(function () {
                foreach (array_keys(request()->attributes->all()) as $key) {
                    if (str_starts_with((string) $key, 'sidebar_composer_data_')) {
                        request()->attributes->remove($key);
                    }
                }
            });
        }
        foreach (['state'=>60,'credentials'=>10,'start'=>6,'action'=>60,'signal'=>120,'recording'=>30] as $action => $limit) {
            \Illuminate\Support\Facades\RateLimiter::for('voice-'.$action, fn (\Illuminate\Http\Request $request) =>
                \Illuminate\Cache\RateLimiting\Limit::perMinute($limit)->by('voice:'.$action.':'.($request->user()?->id ?? $request->ip())));
        }
        \Illuminate\Support\Facades\Gate::define('seeker-workflow', fn ($user) => $user->role === 'seeker' && $user->is_active && $user->helpSeeker);
        foreach ([\App\Models\Session::class, \App\Models\QueueRequest::class, \App\Models\ScreeningResponse::class, \App\Models\Message::class, \App\Models\HelpSeekerEvaluation::class, \App\Models\Referral::class, \App\Models\IncidentReport::class, \App\Models\EmergencyAlert::class, \App\Models\CallLog::class, \App\Models\ConsentRecord::class] as $model) {
            \Illuminate\Support\Facades\Gate::policy($model, \App\Policies\SeekerRecordPolicy::class);
        }
        \Illuminate\Support\Facades\Gate::define('helper-workflow',fn($user)=>$user->role==='helper' && $user->is_active && $user->helper);
        foreach ([\App\Models\Helper::class,\App\Models\ReadinessCheck::class,\App\Models\HelperSchedule::class,\App\Models\HelperAvailabilityLog::class,\App\Models\SessionReport::class,\App\Models\HelperCompetencyHistory::class,\App\Models\AdviserFeedback::class,\App\Models\HelperJournalEntry::class] as $model) \Illuminate\Support\Facades\Gate::policy($model,\App\Policies\HelperRecordPolicy::class);
        \App\Models\Referral::observe(\App\Observers\ReferralAuditObserver::class);
        \App\Models\Session::observe(\App\Observers\SessionWorkflowObserver::class);
        foreach ([\App\Models\Helper::class, \App\Models\HelperSchedule::class, \App\Models\ReadinessCheck::class, \App\Models\User::class] as $model) {
            $model::observe(\App\Observers\HelperDutyEvidenceObserver::class);
        }

        \Illuminate\Support\Facades\RateLimiter::for('registration-actions', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(30)
                ->by($request->path().':'.$request->ip())
                ->response(fn ($request, $headers) => response()->json([
                    'message' => 'Please wait a moment before trying this action again.',
                    'retry_after' => (int) ($headers['Retry-After'] ?? 60),
                ], 429, $headers));
        });
        \Illuminate\Support\Facades\RateLimiter::for('seeker-registration', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)
                ->by('seeker-registration:'.$request->ip())
                ->response(function ($request, $headers) {
                    $seconds = $headers['Retry-After'] ?? 60;
                    return redirect()->route('register')
                        ->withInput($request->only(['age', 'gender', 'preferred_language']))
                        ->withErrors(['registration' => "Please wait {$seconds} seconds before trying again. Your verification and alias are still saved."]);
                });
        });

        if ($this->app->environment('local')) {
            \Illuminate\Support\Facades\DB::listen(function ($query) {
                if ($query->time > 500) {
                    \Illuminate\Support\Facades\Log::warning('Slow Query', [
                        'sql' => str_replace("\n", ' ', $query->sql),
                        'time' => $query->time . 'ms',
                        'url' => request()->fullUrl(),
                    ]);
                }
            });
        }
    }

    private function registerViewComposers(): void
    {
        View::composer([
            'layouts.partials.helper-sidebar',
            'layouts.partials.adviser-sidebar',
            'layouts.partials.moderator-sidebar',
            'layouts.partials.professional-sidebar',
            'partials.sidebar',
            'partials.emergency-strip',
            'dashboard.adviser',
        ], SidebarComposer::class);
    }
}
