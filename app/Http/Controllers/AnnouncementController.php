<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Services\AnnouncementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Program announcements. Administrators (admin.announcements*) and Advisers (adviser.announcements*)
 * write and withdraw them; every recipient can read the full text (announcements.show).
 */
class AnnouncementController extends Controller
{
    public function __construct(private AnnouncementService $announcements) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->is_active && in_array($user->role, ['admin', 'adviser'], true), 403);

        // Advisers switch between reading announcements and writing one (QA). Errors reopen the form.
        $tab = $request->query('tab') === 'write' || session('errors')?->any() ? 'write' : 'view';

        return view($user->role === 'admin' ? 'admin.announcements' : 'adviser.announcements', [
            'admin' => $user,
            'audiences' => $this->announcements->audiences($user),
            'items' => $this->announcements->managed($user)->paginate(10)->appends(['tab' => 'view']),
            'received' => $user->role === 'adviser' ? $this->announcements->received($user) : collect(),
            'tab' => $tab,
            'storeRoute' => $user->role.'.announcements.store',
            'destroyRoute' => $user->role.'.announcements.destroy',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->is_active && in_array($user->role, ['admin', 'adviser'], true), 403);
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'message' => 'required|string|max:2000',
            'audience' => 'required|array|min:1',
            'audience.*' => ['string', Rule::in(array_keys($this->announcements->audiences($user)))],
        ], ['audience.required' => 'Choose who should receive the announcement.', 'audience.min' => 'Choose who should receive the announcement.']);

        if ($this->announcements->recipients($user, $data['audience'])->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => 'Nobody active is in the chosen group yet.']);
        }
        $announcement = $this->announcements->post($user, trim($data['title']), trim($data['message']), array_values(array_unique($data['audience'])));

        return redirect()->route($user->role.'.announcements')
            ->with('success', 'Announcement sent to '.$announcement->recipient_count.' '.($announcement->recipient_count === 1 ? 'person' : 'people').'.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->is_active && ($user->role === 'admin' || ($user->role === 'adviser' && $announcement->author_user_id === $user->id)), 403);
        $this->announcements->withdraw($announcement);

        return redirect()->route($user->role.'.announcements')->with('success', 'Announcement withdrawn. It no longer appears in anyone\'s notifications.');
    }

    public function show(Request $request, Announcement $announcement): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->is_active && $announcement->visibleTo($user), 404);
        if ($user->role === 'admin' || ($user->role === 'adviser' && $announcement->author_user_id === $user->id)) {
            return redirect()->route($user->role.'.announcements');
        }

        return view('announcements.show', [
            'announcement' => $announcement->load('author'),
            'layout' => $user->role === 'helper' ? 'layouts.helper' : 'layouts.app',
            'admin' => $user,
        ]);
    }
}
