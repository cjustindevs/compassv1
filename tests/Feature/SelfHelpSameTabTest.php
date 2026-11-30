<?php

namespace Tests\Feature;

use App\Models\Adviser;
use App\Models\Helper;
use App\Models\HelpSeeker;
use App\Models\SelfHelpResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Self-help opens in the same tab, and shows the viewer's own sidebar (not always the Seeker's). */
class SelfHelpSameTabTest extends TestCase
{
    use RefreshDatabase;

    private function resource(): SelfHelpResource
    {
        return SelfHelpResource::create(['title' => 'Box Breathing', 'description' => 'Breathe', 'category' => 'exercise',
            'content' => "## Box Breathing\n\nBreathe in for four.", 'is_published' => true]);
    }

    public function test_helper_opens_self_help_in_the_same_tab_with_the_helper_sidebar(): void
    {
        $resource = $this->resource();
        $user = User::factory()->create(['role' => 'helper']);
        Helper::create(['user_account_id' => $user->id, 'first_name' => 'Hal', 'last_name' => 'Per', 'email' => $user->email]);

        $this->actingAs($user)->get(route('helper.resources'))->assertOk()
            ->assertSee(route('selfhelp.show', ['id' => $resource->id]), false)->assertDontSee('target="_blank"', false);
        $this->get(route('selfhelp.show', $resource->id))->assertOk()
            ->assertSee(route('helper.dashboard'), false)->assertDontSee(route('request.screening'), false);
    }

    public function test_adviser_sees_the_adviser_sidebar_on_self_help(): void
    {
        $resource = $this->resource();
        $user = User::factory()->create(['role' => 'adviser']);
        Adviser::create(['user_account_id' => $user->id, 'first_name' => 'Ada', 'last_name' => 'Viser', 'email' => $user->email]);
        $this->actingAs($user)->get(route('selfhelp.show', $resource->id))->assertOk()
            ->assertSee(route('adviser.dashboard'), false)->assertDontSee(route('request.screening'), false);
    }

    public function test_seeker_keeps_the_seeker_sidebar_on_every_self_help_page(): void
    {
        $resource = $this->resource();
        $user = User::factory()->create(['role' => 'seeker']);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'CalmLake3']);
        $this->actingAs($user);
        foreach ([route('selfhelp'), route('selfhelp.category', 'exercise'), route('selfhelp.show', $resource->id)] as $url) {
            $this->get($url)->assertOk()->assertSee(route('request.screening'), false)->assertSee(route('seeker.journal'), false)
                ->assertDontSee('target="_blank"', false);
        }
    }
}
