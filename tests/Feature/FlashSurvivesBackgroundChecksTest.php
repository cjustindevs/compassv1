<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** A background poll answered between a redirect and its page must not swallow the flash message. */
class FlashSurvivesBackgroundChecksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->group(function () {
            Route::post('/__flash/save', fn () => redirect('/__flash/page')->with('success', 'Saved for real.'));
            Route::get('/__flash/poll', fn () => response()->json(['ok' => true]));
            Route::get('/__flash/page', fn () => response(session('success', 'no message')));
        });
    }

    public function test_message_survives_background_polls_and_shows_once(): void
    {
        $this->post('/__flash/save')->assertRedirect('/__flash/page');
        $this->getJson('/__flash/poll')->assertOk();
        $this->getJson('/__flash/poll')->assertOk();
        $this->get('/__flash/page')->assertSee('Saved for real.');
        $this->get('/__flash/page')->assertSee('no message');
        $this->getJson('/__flash/poll')->assertOk();
        $this->get('/__flash/page')->assertSee('no message');
    }

    public function test_a_normal_page_still_uses_up_the_message(): void
    {
        $this->post('/__flash/save');
        $this->get('/__flash/page')->assertSee('Saved for real.');
        $this->get('/__flash/page')->assertSee('no message');
    }

    public function test_json_posts_still_use_up_the_message(): void
    {
        Route::middleware('web')->post('/__flash/json-post', fn () => response()->json(['ok' => true]));
        $this->post('/__flash/save');
        $this->postJson('/__flash/json-post')->assertOk();
        $this->get('/__flash/page')->assertSee('no message');
    }
}
