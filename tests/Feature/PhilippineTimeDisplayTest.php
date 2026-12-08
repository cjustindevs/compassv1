<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** Times are stored in UTC and shown in Philippine Time (UTC+8). */
class PhilippineTimeDisplayTest extends TestCase
{
    public function test_chat_message_times_are_shown_in_philippine_time(): void
    {
        $message = new Message;
        $message->sent_datetime = CarbonImmutable::parse('2026-12-07 17:30:00', 'UTC');

        $this->assertSame('01:30 AM', $message->time_formatted);
        $this->assertSame('Dec 08, 2026', $message->date_formatted);
    }

    public function test_screens_that_list_dates_convert_before_formatting(): void
    {
        // Every screen that formats a stored timestamp converts it first; date-only fields are exempt.
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match('/->(created_at|updated_at|start_time|end_time|scheduled_start|referral_date|assessment_date|closed_date)\??->(format|isoFormat)\(/', $line)) {
                    $offenders[] = str_replace(resource_path('views'), '', $file->getPathname()).':'.($number + 1);
                }
            }
        }
        $this->assertSame([], $offenders);
    }
}
