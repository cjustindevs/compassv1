<?php

namespace Tests\Feature;

use App\Models\HelpSeeker;
use App\Models\SeekerJournalEntry;
use App\Models\SelfHelpResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** QA: the Mood Journal is a private journal for Seekers (add, read, edit, delete entries). */
class SeekerJournalTest extends TestCase
{
    use RefreshDatabase;

    private function seeker(string $alias = 'QuietRiver1'): User
    {
        $user = User::factory()->create(['role' => 'seeker', 'name' => $alias]);
        HelpSeeker::create(['user_account_id' => $user->id, 'generated_alias' => $alias]);

        return $user->fresh();
    }

    private function entry(User $user, array $data = []): SeekerJournalEntry
    {
        return SeekerJournalEntry::create($data + ['seeker_id' => $user->helpSeeker->id, 'content' => 'A note', 'mood' => 'okay', 'intensity' => 4]);
    }

    public function test_empty_journal_opens_a_new_entry_with_prompts_and_the_sidebar_link(): void
    {
        $this->actingAs($this->seeker())->get(route('seeker.journal'))->assertOk()
            ->assertSee('Mood Journal')->assertSee('Save entry')->assertSee('Need a prompt?')
            ->assertSee('What was my main mood today, in one word?')
            ->assertSee('data-viewing="true"', false)
            ->assertSee(route('seeker.journal.store'), false)
            ->assertSee('Only you can read your entries.');
    }

    public function test_seeker_adds_reads_edits_and_deletes_an_entry(): void
    {
        $user = $this->seeker();
        $this->actingAs($user)->post(route('seeker.journal.store'), ['title' => ' Rough exam day ', 'mood' => 'anxious', 'intensity' => 7, 'content' => "Math exam went badly.\n"])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Entry saved.');
        $entry = SeekerJournalEntry::firstOrFail();
        $this->assertSame('Rough exam day', $entry->title);
        $this->assertSame('anxious', $entry->mood);
        $this->assertSame(7, $entry->intensity);
        $this->assertSame('Math exam went badly.', $entry->content);

        $this->get(route('seeker.journal', ['entry' => $entry->id]))->assertOk()
            ->assertSee('Rough exam day')->assertSee('Math exam went badly.')->assertSee('Save changes')->assertSee('Anxious');
        $this->get(route('seeker.journal'))->assertOk()->assertSee('Today')->assertSee('data-viewing="false"', false);

        $this->patch(route('seeker.journal.update', $entry->id), ['title' => '', 'mood' => '', 'intensity' => 9, 'content' => 'Talked to a friend; feeling better.'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Entry updated.');
        $entry->refresh();
        $this->assertNull($entry->title);
        $this->assertNull($entry->mood);
        $this->assertNull($entry->intensity, 'No mood means no intensity.');
        $this->assertSame('Talked to a friend; feeling better.', $entry->content);

        $this->delete(route('seeker.journal.destroy', $entry->id))->assertRedirect(route('seeker.journal'));
        $this->assertDatabaseCount('seeker_journal_entries', 0);
    }

    public function test_entries_are_validated(): void
    {
        $this->actingAs($this->seeker());
        $this->post(route('seeker.journal.store'), ['content' => ''])->assertSessionHasErrors('content');
        $this->post(route('seeker.journal.store'), ['content' => 'x', 'mood' => 'ecstatic'])->assertSessionHasErrors('mood');
        $this->post(route('seeker.journal.store'), ['content' => 'x', 'mood' => 'good', 'intensity' => 11])->assertSessionHasErrors('intensity');
        $this->post(route('seeker.journal.store'), ['content' => 'x', 'title' => str_repeat('t', 121)])->assertSessionHasErrors('title');
        $this->assertDatabaseCount('seeker_journal_entries', 0);
    }

    public function test_title_and_note_are_encrypted_at_rest(): void
    {
        $user = $this->seeker();
        $this->entry($user, ['title' => 'Secret title', 'content' => 'Secret feelings']);
        $row = DB::table('seeker_journal_entries')->first();
        $this->assertStringNotContainsString('Secret', $row->title);
        $this->assertStringNotContainsString('Secret', $row->content);
    }

    public function test_another_seeker_cannot_see_change_or_delete_an_entry(): void
    {
        $owner = $this->seeker('OwnerOne');
        $entry = $this->entry($owner, ['title' => 'Owner private title']);
        $this->actingAs($this->seeker('OtherTwo'));
        $this->get(route('seeker.journal', ['entry' => $entry->id]))->assertNotFound();
        $this->get(route('seeker.journal'))->assertOk()->assertDontSee('Owner private title');
        $this->patch(route('seeker.journal.update', $entry->id), ['content' => 'changed'])->assertNotFound();
        $this->delete(route('seeker.journal.destroy', $entry->id))->assertNotFound();
        $this->assertSame('A note', $entry->fresh()->content);
    }

    public function test_staff_roles_cannot_open_the_journal(): void
    {
        $entry = $this->entry($this->seeker());
        foreach (['helper', 'moderator', 'adviser', 'professional', 'admin'] as $role) {
            $staff = User::factory()->create(['role' => $role]);
            $this->actingAs($staff)->get(route('seeker.journal'))->assertForbidden();
            $this->actingAs($staff)->patch(route('seeker.journal.update', $entry->id), ['content' => 'x'])->assertForbidden();
            $this->actingAs($staff)->delete(route('seeker.journal.destroy', $entry->id))->assertForbidden();
        }
        $this->assertDatabaseCount('seeker_journal_entries', 1);
    }

    public function test_mood_strip_shows_the_last_fourteen_days(): void
    {
        $user = $this->seeker();
        $this->entry($user, ['mood' => 'good']);
        $html = $this->actingAs($user)->get(route('seeker.journal'))->assertOk()->getContent();
        $this->assertSame(14, substr_count($html, 'class="journal-day"'));
        $this->assertStringContainsString(': Good"', $html);
    }

    public function test_self_help_mood_journal_opens_the_journal_for_seekers_only(): void
    {
        $resource = SelfHelpResource::create(['title' => 'Mood Journal', 'description' => 'Journal', 'category' => 'tool', 'content' => '## Mood Journal', 'is_published' => true]);
        $this->actingAs($this->seeker())->get(route('selfhelp.show', $resource->id))->assertRedirect(route('seeker.journal'));
        $helper = User::factory()->create(['role' => 'helper']);
        $this->actingAs($helper)->get(route('selfhelp.show', $resource->id))->assertOk();
    }
}
