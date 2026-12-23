<?php

namespace App\Http\Controllers\Adviser;

use App\Http\Controllers\Controller;
use App\Models\Session;
use App\Services\AdviserScope;
use App\Services\SupportAudit;

class AdviserSessionController extends Controller
{
    public function show($id)
    {
        app(AdviserScope::class)->actor();
        $session = Session::findOrFail($id);
        app(AdviserScope::class)->session($session);
        $session->load(['helper', 'concern', 'report']);
        SupportAudit::record('session_documentation_viewed', $session, ['purpose' => 'adviser_supervision']);

        return view('adviser.session', compact('session'));
    }
}
