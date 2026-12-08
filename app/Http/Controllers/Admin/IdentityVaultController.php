<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\DataRetention;
use App\Services\IdentityVaultOverview;
use App\Services\IdentityVaultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Identity Vault management for Administrators: status, counts, access history (metadata only),
 * a storage check and the retention erase. Administrators cannot open identity details.
 */
class IdentityVaultController extends Controller
{
    public function index(Request $request, IdentityVaultOverview $overview): View
    {
        $show = $request->query('show') === 'problems' ? 'problems' : 'all';

        return view('admin.identity-vault.index', [
            'admin' => $request->user(),
            'summary' => $overview->summary(),
            'history' => $overview->history($show),
            'show' => $show,
        ]);
    }

    public function verify(Request $request, IdentityVaultService $vault, AuditLogger $audit): RedirectResponse
    {
        $ok = $vault->isAvailable();
        if ($ok) {
            try {
                $vault->verifyStorage();
            } catch (HttpException) {
                $ok = false;
            }
        }
        $audit->record($request->user(), 'identity_vault_checked', 'identity_vault',
            $ok ? 'Identity Vault storage check passed.' : 'Identity Vault storage check failed.', $request);

        return redirect()->route('admin.identity-vault')->with($ok ? 'vault_status' : 'vault_error', $ok
            ? 'Storage check passed: a test value was encrypted, read back and removed.'
            : 'Storage check failed. Check the Identity Vault database and IDENTITY_VAULT_ENCRYPTION_KEY on Render.');
    }

    public function purge(Request $request, IdentityVaultService $vault, DataRetention $retention, AuditLogger $audit): RedirectResponse
    {
        if (! $vault->isAvailable()) {
            return redirect()->route('admin.identity-vault')->with('vault_error', 'The Identity Vault is not connected, so nothing was erased.');
        }
        try {
            $count = $retention->run('identity_vault', $request->user(), false);
        } catch (\Throwable) {
            $audit->record($request->user(), 'identity_vault_erase_failed', 'identity_vault', 'Erasing expired Identity Vault records failed.', $request);

            return redirect()->route('admin.identity-vault')->with('vault_error', 'Erasing stopped because of a storage error. Records already erased stay erased. Try again later.');
        }
        $audit->record($request->user(), 'identity_vault_erased', 'identity_vault',
            'Erased '.$count.' expired Identity Vault '.($count === 1 ? 'record' : 'records').'.', $request);

        return redirect()->route('admin.identity-vault')->with('vault_status', $count === 0
            ? 'No records had passed their retention date.'
            : 'Erased '.$count.' expired '.($count === 1 ? 'record' : 'records').'. The access history keeps who and when, without the details.');
    }
}
