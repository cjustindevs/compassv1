<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\Moderator;
use App\Models\PsychologyProfessional;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every role can turn sounds off for their device in Settings. Seekers and Helpers, who take
 * voice calls, also get a switch for call sounds.
 */
class SoundSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_each_role_settings_page_has_sound_switches_and_only_callers_get_call_sounds(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);
        HelpSeeker::create(['user_account_id' => $seeker->id, 'generated_alias' => 'QuietRiver11']);
        $helper = User::factory()->create(['role' => 'helper']);
        Helper::create(['user_account_id' => $helper->id, 'first_name' => 'Rina', 'last_name' => 'Helper', 'email' => $helper->email]);
        $adviser = User::factory()->create(['role' => 'adviser']);
        Adviser::create(['user_account_id' => $adviser->id, 'first_name' => 'Ana', 'last_name' => 'Reyes', 'email' => $adviser->email]);
        $moderator = User::factory()->create(['role' => 'moderator']);
        Moderator::create(['user_account_id' => $moderator->id, 'first_name' => 'Mod', 'last_name' => 'Erator', 'email' => $moderator->email, 'assigned_shift' => 'Morning']);
        $professional = User::factory()->create(['role' => 'professional']);
        PsychologyProfessional::create(['user_account_id' => $professional->id, 'first_name' => 'Lia', 'last_name' => 'Santos', 'email' => $professional->email, 'is_available' => true]);

        foreach ([
            [$seeker, route('settings.preferences'), true],
            [$helper, route('helper.settings'), true],
            [$adviser, route('adviser.settings'), false],
            [$moderator, route('moderator.settings'), false],
            [$professional, route('professional.settings'), false],
        ] as [$user, $url, $calls]) {
            $html = $this->actingAs($user)->get($url)->assertOk()
                ->assertSee('data-sound-settings', false)
                ->assertSee('Message and notification sounds')
                ->assertSee('data-sound-setting="messages"', false)
                ->assertSee('Saved on this device only')
                ->getContent();
            $this->assertSame($calls, str_contains($html, 'data-sound-setting="calls"'), $user->role);
            // The switches are not form fields, so saving other settings never sends them.
            $this->assertDoesNotMatchRegularExpression('/name="[^"]*sound/i', $html, $user->role);
        }
    }

    public function test_the_sound_player_reads_the_saved_choices_and_the_admin_switch_shares_them(): void
    {
        $player = file_get_contents(public_path('js/compass-sounds.js'));
        $this->assertStringContainsString("messages: 'compass-sounds-messages', calls: 'compass-sounds-calls'", $player);
        $this->assertStringContainsString("!enabled('messages')", $player);
        $this->assertSame(2, substr_count($player, "!enabled('calls')"));
        $this->assertStringContainsString("in_app_sounds: 'compass-sounds-messages'", file_get_contents(public_path('js/admin-dashboard.js')));
    }
}
