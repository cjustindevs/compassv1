<?php

namespace Tests\Feature;

use App\Models\HelpSeeker;
use App\Models\SelfHelpResource;
use App\Models\User;
use App\Models\UserResourceProgress;
use App\Services\SelfHelpExperience;
use App\Support\SelfHelpGuideContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Self-help resources open in the format that fits them instead of one slide reader. */
class SelfHelpFormatsTest extends TestCase
{
    use RefreshDatabase;

    private function seeker(): User
    {
        $user = User::factory()->create(['role' => 'seeker']);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => 'Calm'.$user->id]);

        return $user;
    }

    private function resource(array $data): SelfHelpResource
    {
        return SelfHelpResource::create($data + ['description' => 'About it.', 'category' => 'exercise', 'is_published' => true, 'duration' => '5 min']);
    }

    public function test_formats_are_chosen_from_the_resource(): void
    {
        $x = app(SelfHelpExperience::class);
        $this->assertSame('breathing', $x->format($this->resource(['title' => 'Box Breathing', 'tags' => ['breathing'], 'content' => '## A'])));
        $this->assertSame('grounding', $x->format($this->resource(['title' => 'Grounding Techniques', 'tags' => ['grounding'], 'content' => '## A'])));
        $this->assertSame('relaxation', $x->format($this->resource(['title' => 'Progressive Muscle Relaxation', 'tags' => ['stress'], 'content' => '## A'])));
        $this->assertSame('guided', $x->format($this->resource(['title' => 'Evening Body Scan', 'category' => 'meditation', 'content' => '## A'])));
        $this->assertSame('checklist', $x->format($this->resource(['title' => 'Sleep Hygiene Checklist', 'category' => 'article', 'tags' => ['sleep'], 'content' => '## A'])));
        $this->assertSame('guide', $x->format($this->resource(['title' => 'Exam Nerves', 'category' => 'article', 'content' => '## A'])));
        $this->assertSame('steps', $x->format($this->resource(['title' => 'Study Break', 'content' => '## A'])));
    }

    public function test_grounding_relaxation_and_guided_players_read_their_content(): void
    {
        $this->actingAs($this->seeker());
        $grounding = $this->resource(['title' => 'Grounding Techniques', 'tags' => ['grounding'], 'content' => "## Grounding\n\nIntro.\n\n## The method\n5 things you can SEE.\n4 things you can TOUCH."]);
        $this->get(route('selfhelp.show', $grounding->id))->assertOk()->assertSee('data-tool="grounding"', false)
            ->assertSee('Come back to the here and now')->assertSee('Nothing you type is saved.');
        $senses = app(SelfHelpExperience::class)->toolConfig($grounding, 'grounding')['senses'];
        $this->assertSame(['see', 'touch', 'hear', 'smell', 'taste'], array_column($senses, 'sense'));
        $this->assertSame([5, 4, 3, 2, 1], array_column($senses, 'count'));

        $pmr = $this->resource(['title' => 'Progressive Muscle Relaxation', 'tags' => ['stress'],
            'content' => "## Progressive Muscle Relaxation\n\nIntro.\n\n## How it works\nTense for 6 seconds, then release for 12 seconds.\n\n## The sequence\n1. Hands: make tight fists, then release\n2. Feet: curl your toes, then release"]);
        $config = app(SelfHelpExperience::class)->toolConfig($pmr, 'relaxation');
        $this->assertSame(6, $config['tense']);
        $this->assertSame(12, $config['release']);
        $this->assertSame(['Hands', 'Feet'], array_column($config['groups'], 'name'));
        $this->get(route('selfhelp.show', $pmr->id))->assertOk()->assertSee('data-tool="relaxation"', false)->assertSee('2 muscle groups');

        $scan = $this->resource(['title' => 'Body Scan', 'category' => 'meditation',
            'content' => "## Body Scan\n\nIntro.\n\n## Beginning (0-2 minutes)\nBreathe slowly.\n\n## The scan (2-4 minutes)\n1. Head\n2. Feet\n\n## When the mind wanders\nCome back gently."]);
        $guided = app(SelfHelpExperience::class)->toolConfig($scan, 'guided');
        $this->assertSame([120, 60, 60], array_column($guided['cues'], 'seconds'));
        $this->assertSame('When the mind wanders', $guided['notes'][0]['title']);
        $this->get(route('selfhelp.show', $scan->id))->assertOk()->assertSee('data-tool="guided"', false)->assertSee('About 4 minutes')->assertSee('When the mind wanders');
    }

    public function test_checklist_ticks_are_saved_and_counted(): void
    {
        $user = $this->seeker();
        $list = $this->resource(['title' => 'Sleep Hygiene Checklist', 'category' => 'article', 'tags' => ['sleep'],
            'content' => "## Sleep Hygiene Checklist\n\nIntro.\n\n## Morning\n- Wake up on time\n- Get daylight\n\n## Night\n- Phone away\n- Cool room"]);
        $this->actingAs($user)->get(route('selfhelp.show', $list->id))->assertOk()->assertSee('data-checklist', false)
            ->assertSee('Wake up on time')->assertSee('Your ticks are saved for next time.');

        $this->postJson(route('selfhelp.checklist', $list->id), ['checked' => ['0-0', '1-1']])->assertOk()->assertJson(['checked' => 2, 'total' => 4, 'percentage' => 50]);
        $this->assertSame(['0-0', '1-1'], UserResourceProgress::where('user_id', $user->id)->where('resource_id', $list->id)->first()->checklist);
        $html = $this->get(route('selfhelp.show', $list->id))->getContent();
        $this->assertMatchesRegularExpression('/data-key="0-0"\s+checked/', $html, 'Saved ticks are shown again.');
        $this->postJson(route('selfhelp.checklist', $list->id), ['checked' => ['bad']])->assertUnprocessable();

        $other = $this->resource(['title' => 'Box Breathing', 'tags' => ['breathing'], 'content' => '## A']);
        $this->postJson(route('selfhelp.checklist', $other->id), ['checked' => []])->assertNotFound();
    }

    public function test_guides_show_summary_self_check_myths_and_a_tool_to_try(): void
    {
        $this->actingAs($this->seeker());
        $breathing = $this->resource(['title' => 'Box Breathing', 'tags' => ['breathing'], 'content' => '## A']);
        $guide = $this->resource(['title' => 'Exam Nerves', 'category' => 'article', 'tags' => ['anxiety'],
            'content' => "## Exam Nerves\n\nIntro text.\n\n## In 30 seconds\nNerves are normal.\n\n## Quick self-check\n- I cannot sleep before exams\n- My mind goes blank\n\nTry one small step.\n\n## Myth vs fact\n- Myth: Nerves mean you will fail. | Fact: Some nerves help you focus.\n\n## What helps\n- Breathe slowly"]);
        $this->get(route('selfhelp.show', $guide->id))->assertOk()->assertSee('data-guide', false)
            ->assertSee('In 30 seconds')->assertSee('Nerves are normal.')
            ->assertSee('Quick self-check')->assertSee('I cannot sleep before exams')->assertSee('it is not a diagnosis')
            ->assertSee('Nerves mean you will fail.')->assertSee('data-fact="Some nerves help you focus."', false)
            ->assertSee('What helps')->assertSee('Try this now')->assertSee(route('selfhelp.show', $breathing->id), false)
            ->assertSee('Mark as read')->assertDontSee('Step 1 of');

        $crisis = $this->resource(['title' => 'Crisis Coping Strategies', 'category' => 'article', 'tags' => ['coping', 'crisis'], 'content' => "## Crisis\n\nIntro."]);
        $this->get(route('selfhelp.show', $crisis->id))->assertOk()->assertSee('href="tel:911"', false)->assertSee('href="tel:1553"', false);
    }

    public function test_self_help_home_suggests_tools_for_what_you_need(): void
    {
        $this->resource(['title' => 'Box Breathing', 'tags' => ['breathing'], 'content' => '## A']);
        $this->resource(['title' => 'Grounding Techniques', 'tags' => ['grounding'], 'content' => '## A']);
        $this->resource(['title' => 'Mood Journal', 'category' => 'tool', 'tags' => ['journal'], 'content' => '## A']);
        $this->actingAs($this->seeker())->get(route('selfhelp'))->assertOk()
            ->assertSee('What do you need right now?')->assertSee('Anxious or panicky')->assertSee('data-need-picks="anxious"', false)
            ->assertSee('Ground yourself')->assertSee('Write it down')->assertSee(route('seeker.journal', ['entry' => 'new']), false);
        $this->actingAs(User::factory()->create(['role' => 'helper']))->get(route('selfhelp'))->assertOk()->assertDontSee('Write it down');
    }

    public function test_guide_content_upgrade_fixes_quotes_and_only_adds_missing_sections(): void
    {
        $this->assertSame("Say \u{201C}hi\u{201D}", SelfHelpGuideContent::upgrade('Anything', 'Say “hi”'));
        $base = "## Managing Social Anxiety\n\nIntro.\n\n## What helps\n- Small steps";
        $upgraded = SelfHelpGuideContent::upgrade('Managing Social Anxiety', $base);
        $this->assertStringStartsWith("## Managing Social Anxiety\n\nIntro.\n\n## In 30 seconds", $upgraded);
        $this->assertStringContainsString('## Quick self-check', $upgraded);
        $this->assertStringEndsWith("## What helps\n- Small steps", $upgraded);
        $this->assertSame($upgraded, SelfHelpGuideContent::upgrade('Managing Social Anxiety', $upgraded), 'Running it again changes nothing.');
        $custom = "## Managing Social Anxiety\n\n## In 30 seconds\nAn Adviser's own summary.";
        $this->assertStringContainsString("An Adviser's own summary.", SelfHelpGuideContent::upgrade('Managing Social Anxiety', $custom));
        $this->assertSame(1, substr_count(SelfHelpGuideContent::upgrade('Managing Social Anxiety', $custom), '## In 30 seconds'));
    }
}
