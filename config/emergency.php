<?php

return [
    // Operational follow-up intervals. Zero disables the corresponding reminder. Panel comment (Dec 15):
    // remind every minute until acknowledged, then after 5 minutes without recorded progress.
    'reminder_minutes' => (int) env('EMERGENCY_REMINDER_MINUTES', 1),
    'progress_reminder_minutes' => (int) env('EMERGENCY_PROGRESS_REMINDER_MINUTES', 5),
];
