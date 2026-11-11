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
 * A link only ever logs in the user it was made for, expires, and stops
 * working when that user's password or email changes. An invalid or expired
 * link opens the issue if you are already signed in, otherwise it goes to
 * the normal login page and then on to the issue.
 */
class MagicLinkController extends Controller
{
    public function __invoke(Request $request, Issue $issue, User $user): RedirectResponse
    {
        $issueUrl = IssueResource::getUrl('view', ['record' => $issue], panel: 'admin');

        $isValid = $request->hasValidSignature()
            && hash_equals($user->magicLinkVersion(), (string) $request->query('v'));

        if (! $isValid) {
            // Already signed in: an expired link still just opens the issue.
            return Auth::guard($this->guard())->check()
                ? redirect()->to($issueUrl)
                : $this->toLogin($issueUrl);
        }

        if (! Auth::guard($this->guard())->user()?->is($user)) {
            Auth::guard($this->guard())->login($user);
            $request->session()->regenerate();
        }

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
