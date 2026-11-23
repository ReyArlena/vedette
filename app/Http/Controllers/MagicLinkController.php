<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Issues\IssueResource;
use App\Models\Issue;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

/**
 * Signed links in alert emails that log the recipient in and open the issue.
 *
 * Anyone already signed in just goes to the issue on their own account,
 * whoever the link was made for and whether or not it is still valid.
 * Otherwise a link only ever logs in the user it was made for, expires, and
 * stops working when that user's password or email changes; an invalid or
 * expired link goes to the normal login page and then on to the issue.
 */
class MagicLinkController extends Controller
{
    public function __invoke(Request $request, Issue $issue, User $user): RedirectResponse
    {
        $issueUrl = IssueResource::getUrl('view', ['record' => $issue], panel: 'admin');

        if (Auth::guard($this->guard())->check()) {
            return redirect()->to($issueUrl);
        }

        $isValid = $request->hasValidSignature()
            && hash_equals($user->magicLinkVersion(), (string) $request->query('v'));

        if (! $isValid) {
            return $this->toLogin($issueUrl);
        }

        Auth::guard($this->guard())->login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->to($issueUrl);
    }

    /**
     * Make the email link for one recipient.
     */
    public static function urlFor(Issue $issue, User $user): string
    {
        return URL::temporarySignedRoute(
            'magic-link.issue',
            now()->addHours(max(1, (int) config('vedette.magic_link_hours'))),
            ['issue' => $issue->id, 'user' => $user->id, 'v' => $user->magicLinkVersion()],
        );
    }

    protected function toLogin(string $intendedUrl): RedirectResponse
    {
        redirect()->setIntendedUrl($intendedUrl);

        return redirect()->to(Filament::getPanel('admin')->getLoginUrl());
    }

    protected function guard(): string
    {
        return Filament::getPanel('admin')->getAuthGuard();
    }
}
