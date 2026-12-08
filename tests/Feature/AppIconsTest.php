<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The browser-tab and home-screen icons all exist at the sizes the page and manifest promise. */
class AppIconsTest extends TestCase
{
    public function test_manifest_icons_exist_at_their_declared_sizes(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true);
        $this->assertNotEmpty($manifest['icons']);
        foreach ($manifest['icons'] as $icon) {
            $path = public_path(ltrim(strtok($icon['src'], '?'), '/'));
            $this->assertFileExists($path);
            [$w, $h] = getimagesize($path);
            $this->assertSame($icon['sizes'], "{$w}x{$h}", $icon['src']);
            $this->assertStringContainsString('?v=4', $icon['src']);
        }
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));
    }

    public function test_page_icon_links_point_to_the_new_icons(): void
    {
        $meta = file_get_contents(resource_path('views/layouts/partials/pwa-meta.blade.php'));
        $this->assertStringNotContainsString('favicon.svg', $meta, 'An SVG favicon would win over the PNG icons.');
        $this->assertFileDoesNotExist(public_path('favicon.svg'));
        preg_match_all('/href="(\/[^"?]+\.(?:png|ico))\?v=4"/', $meta, $links);
        $this->assertGreaterThanOrEqual(8, count($links[1]));
        foreach ($links[1] as $href) {
            $this->assertFileExists(public_path(ltrim($href, '/')), $href);
        }
        [$w, $h] = getimagesize(public_path('images/compass/apple-touch-icon.png'));
        $this->assertSame([180, 180], [$w, $h]);
    }
}
