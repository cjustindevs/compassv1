<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** QA Dec 12: a page title read "COMPASS â€" Reports" (a dash saved with the wrong encoding). */
class TextEncodingTest extends TestCase
{
    public function test_no_view_contains_mis_encoded_punctuation(): void
    {
        $bad = [];
        foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
            // UTF-8 dashes, quotes and dots read as Windows-1252: â€“ â€” â€™ â€œ Â· Ã©
            if (preg_match('/\x{00E2}\x{20AC}|\x{00C2}[\x{00A0}-\x{00BF}]|\x{00C3}[\x{0080}-\x{00BF}]/u', $file->getContents())) {
                $bad[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $bad);
    }

    public function test_professional_reports_title_uses_a_real_dash(): void
    {
        $this->assertStringContainsString('<title>COMPASS – Reports</title>', file_get_contents(resource_path('views/professional/reports.blade.php')));
    }
}
