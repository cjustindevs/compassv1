<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'COMPASS'),

    /*
    |--------------------------------------------------------------------------
    | Duty Hours Relaxation (testing mode)
    |--------------------------------------------------------------------------
    |
    | While true, the following eligibility gates are skipped so features can
    | be exercised end to end: institutional verification & training, being
    | on an official duty shift, the operating-hours window, the availability
    | toggle, and the two-session duty-shift limit.
    |
    | These rules are ALWAYS enforced regardless of this flag, including in
    | relaxed mode: the account must be active and belong to a helper, a
    | helper must have an active primary adviser, must not be under review,
    | must hold a current passed readiness check (scheduling or assignment
    | before readiness is never possible), must not hold a concurrent active
    | assignment, and session risk/competency/conflict gates apply.
    |
    | Set RELAX_DUTY_HOURS=false in production to restore full enforcement.
    |
    */

    'relax_duty_hours' => env('RELAX_DUTY_HOURS', false),

    /*
    |--------------------------------------------------------------------------
    | Duty Hours Enforcement
    |--------------------------------------------------------------------------
    |
    | The 6:00-10:30 PM (Mon-Sat) operating-hours window is enforced when
    | this flag is true. It currently defaults to false so features can be
    | tested at any hour. Set ENFORCE_DUTY_HOURS=true in the environment to
    | restore the window immediately.
    |
    */

    'enforce_duty_hours' => env('ENFORCE_DUTY_HOURS', false),

    // A Seeker can start a request only while at least one Helper can take a session; otherwise a
    // pop-up says so and lists the crisis hotlines. Tests turn this off (phpunit.xml) unless they cover it.
    'require_available_helper' => env('REQUIRE_AVAILABLE_HELPER', true),

    // Days an Adviser has to evaluate a documented session before it shows as Overdue.
    'evaluation_deadline_days' => (int) env('EVALUATION_DEADLINE_DAYS', 3),

    /*
    |--------------------------------------------------------------------------
    | Application Branding
    |--------------------------------------------------------------------------
    |
    | COMPASS branding details used across the UI, emails, and PWA metadata.
    |
    */

    'brand' => [
        'full_name' => 'COMPASS',
        'short_name' => 'COMPASS',
        'project' => 'Project Dial-A-Friend',
        'institution' => 'Divine Word College of Calapan',
        'tagline' => 'Connect. Guide. Support.',
        'theme_color' => '#04A052',
        'assets' => [
            'logo_light' => '/images/compass/logo-light.png',
            'logo_dark' => '/images/compass/logo-dark.png',
            'logo_icon' => '/images/compass/logo-icon.png',
            'logo_wordmark' => '/images/compass/logo-wordmark.png',
            'apple_touch_icon' => '/images/compass/apple-touch-icon.png',
            'favicon' => '/favicon.ico',
            'og_image' => '/images/compass/og-image.png',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    // Links in emails are built by background tasks, which only know this address. On Render, a missing
    // APP_URL or a stale *.onrender.com address (for example copied from an older service) is replaced
    // with the service's live address, so email links always open the running site. A custom domain
    // set in APP_URL is kept as is.
    'url' => (function () {
        $configured = env('APP_URL');
        $live = rtrim((string) env('RENDER_EXTERNAL_URL', ''), '/');
        if (preg_match('#^https://[a-z0-9-]+\.onrender\.com$#i', $live) === 1) {
            $host = $configured ? strtolower((string) parse_url($configured, PHP_URL_HOST)) : '';
            if ($host === '' || (str_ends_with($host, '.onrender.com') && $host !== strtolower((string) parse_url($live, PHP_URL_HOST)))) {
                return $live;
            }
        }

        return $configured ?: 'http://localhost';
    })(),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',
    'schedule_timezone' => 'Asia/Manila',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
