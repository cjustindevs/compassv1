<?php

namespace Tests\Feature;

use App\Models\HelpSeeker;
use App\Models\User;
use App\Services\VoiceConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Client request: P-DAF history, motto and official accounts on the landing page and inside the Seeker app. */
class AboutPdafTest extends TestCase
{
    use RefreshDatabase;

    private const MOTTO = 'Making a difference, one conversation at a time.';

    private function seeker(): User
    {
        $user = User::factory()->create(['role' => 'seeker', 'is_active' => true]);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Alias'.$user->id]);

        return $user->fresh();
    }

    private function assertPdafStory(\Illuminate\Testing\TestResponse $response): void
    {
        $response->assertSee(self::MOTTO)
            ->assertSeeInOrder(['2021', 'The program begins', '2022', 'Growing impact', '2023', 'Operational hiatus',
                '2025', 'The relaunch', '2026', 'A sustainable future', 'COMPASS'])
            ->assertSee('local and international help seekers')
            ->assertSee('now managed by the DWCC Psychology Society')
            ->assertSee('href="https://www.facebook.com/project.dialafriend"', false)
            ->assertSee('href="https://www.tiktok.com/@proj.dialafriend"', false)
            ->assertSee('href="https://www.instagram.com/project.dialafriend"', false)
            ->assertSee('href="mailto:qa.projectdialafriend@gmail.com"', false)
            ->assertSee('rel="noopener noreferrer"', false);
    }

    public function test_landing_page_shows_the_pdaf_history_motto_and_accounts(): void
    {
        $response = $this->get('/')->assertOk();
        $this->assertPdafStory($response);
        $response->assertSee('November 28, 2021')->assertSee('Making a difference,<br>one conversation at a time.', false)
            ->assertDontSee('A safe place to heal')
            ->assertDontSee('Psychology Department of Divine Word College')
            ->assertDontSee('Facebook era');
    }

    public function test_seeker_can_open_about_pdaf_from_the_sidebar(): void
    {
        $this->actingAs($this->seeker());
        $this->get(route('seeker.journal'))->assertOk()->assertSee(route('seeker.about-pdaf'), false)->assertSee('About P-DAF');
        $response = $this->get(route('seeker.about-pdaf'))->assertOk()->assertSee('History')->assertSee('At a glance')->assertSee('Contact P-DAF')
            ->assertSee('November 28, 2021')->assertSee('DWCC Psychology Society')->assertSee(route('request.screening'), false);
        $this->assertPdafStory($response);
    }

    public function test_other_roles_and_guests_cannot_open_the_seeker_page(): void
    {
        $this->get(route('seeker.about-pdaf'))->assertRedirect(route('login'));
        foreach (['helper', 'moderator', 'adviser', 'professional', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('seeker.about-pdaf'))->assertRoleBlocked();
        }
    }

    public function test_voice_option_says_speak_with_a_helper(): void
    {
        $this->partialMock(VoiceConfiguration::class, fn ($mock) => $mock->shouldReceive('availability')->andReturn('ready'));
        $this->actingAs($this->seeker())->get(route('request.screening'))->assertOk()
            ->assertSee('Speak with a helper')->assertDontSee('Talk out loud');
    }

    public function test_verification_code_email_points_to_the_pdaf_contact_address(): void
    {
        $html = view('emails.otp', ['otp' => '123456'])->render();
        $this->assertStringContainsString('mailto:qa.projectdialafriend@gmail.com', $html);
        $this->assertStringNotContainsString('projectdialafriendorganization@gmail.com', $html);
    }
}
