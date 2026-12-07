<?php

return [
    /*
    | Administrator sign-in protection.
    | admin_two_factor_required: Administrators must set up an authenticator app before using the
    | Admin pages, and enter its code at every sign-in. Set ADMIN_TWO_FACTOR_REQUIRED=false only for
    | a supervised demo.
    | admin_idle_minutes: Administrators are signed out after this many minutes without activity.
    | admin_failed_login_alert: failed Administrator sign-ins (within 15 minutes) before the other
    | Administrators are alerted.
    */
    'admin_two_factor_required' => (bool) env('ADMIN_TWO_FACTOR_REQUIRED', true),
    'admin_idle_minutes' => (int) env('ADMIN_IDLE_MINUTES', 30),
    'admin_failed_login_alert' => (int) env('ADMIN_FAILED_LOGIN_ALERT', 5),

    // Everyone else (Seekers, Helpers, Moderators, Advisers, Professionals) is signed out after this many
    // minutes without activity, but never during a live chat or voice session. 0 turns it off.
    'idle_minutes' => (int) env('IDLE_MINUTES', 60),

    // Read by System Health: demo accounts with known passwords are created on start when true.
    'run_seed_demo' => filter_var(env('RUN_SEED_DEMO', false), FILTER_VALIDATE_BOOLEAN),
];
