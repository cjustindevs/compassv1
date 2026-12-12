<?php

namespace Tests\Feature;

use App\Services\HelperEligibilityService;
use Tests\TestCase;

/** QA Dec 13: "Capacity free" was jargon; the rule now says plainly that sessions come one at a time. */
class HelperSessionWordingTest extends TestCase
{
    public function test_the_one_session_at_a_time_rule_uses_plain_words(): void
    {
        $view = file_get_contents(resource_path('views/components/eligibility-check.blade.php'));
        $this->assertStringContainsString("'Free for a new session'", $view);
        $this->assertStringContainsString('You already have a session in progress or waiting for you.', $view);
        $this->assertStringContainsString('Sessions come one at a time.', $view);
        $this->assertStringNotContainsString('Capacity free', $view);
        $this->assertStringNotContainsString('occupies your capacity', file_get_contents(app_path('Services/HelperEligibilityService.php')));

        $this->assertSame('In session', app(HelperEligibilityService::class)->labelForReason('You already have a session in progress or waiting for you.'));
    }
}
