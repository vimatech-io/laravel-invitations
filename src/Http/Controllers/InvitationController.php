<?php

declare(strict_types=1);

namespace Vimatech\Invitation\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Vimatech\Invitation\Exceptions\InvitationAlreadyAcceptedException;
use Vimatech\Invitation\Exceptions\InvitationCancelledException;
use Vimatech\Invitation\Exceptions\InvitationDeclinedException;
use Vimatech\Invitation\Exceptions\InvitationEmailMismatchException;
use Vimatech\Invitation\Exceptions\InvitationExpiredException;
use Vimatech\Invitation\Exceptions\InvitationNotFoundException;
use Vimatech\Invitation\InvitationManager;

class InvitationController extends Controller
{
    public function __construct(
        private readonly InvitationManager $manager,
    ) {}

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        try {
            $invitation = $this->manager->findByToken($token);
            $invitation->loadMissing(['inviter', 'subject']);
        } catch (InvitationNotFoundException) {
            return redirect()->back()->withErrors(['invitation' => __('Invalid invitation token.')]);
        }

        if (! $request->user()) {
            redirect()->setIntendedUrl($request->url());
        }

        return view('invitation::preview', [
            'token' => $token,
            'invitation' => $invitation,
            'user' => $request->user(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return $this->redirectGuestToLogin($token, 'Please log in to accept the invitation.');
        }

        try {
            /** @var Model $user */
            $this->manager->accept($token, $user);

            return redirect()->back()->with('status', 'Invitation accepted successfully.');
        } catch (InvitationEmailMismatchException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation was sent to a different email address.']);
        } catch (InvitationNotFoundException) {
            return redirect()->back()->withErrors(['invitation' => 'Invalid invitation token.']);
        } catch (InvitationExpiredException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has expired.']);
        } catch (InvitationAlreadyAcceptedException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has already been accepted.']);
        } catch (InvitationCancelledException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has been cancelled.']);
        } catch (InvitationDeclinedException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has already been declined.']);
        }
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();

        if (! $user && config('invitation.decline.require_matching_email', false)) {
            return $this->redirectGuestToLogin($token, 'Please log in to decline the invitation.');
        }

        try {
            /** @var Model|null $user */
            $this->manager->decline($token, $user);

            return redirect()->back()->with('status', 'Invitation declined.');
        } catch (InvitationEmailMismatchException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation was sent to a different email address.']);
        } catch (InvitationNotFoundException) {
            return redirect()->back()->withErrors(['invitation' => 'Invalid invitation token.']);
        } catch (InvitationExpiredException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has expired.']);
        } catch (InvitationAlreadyAcceptedException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has already been accepted.']);
        } catch (InvitationCancelledException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has been cancelled.']);
        } catch (InvitationDeclinedException) {
            return redirect()->back()->withErrors(['invitation' => 'This invitation has already been declined.']);
        }
    }

    private function redirectGuestToLogin(string $token, string $message): RedirectResponse
    {
        if (Route::has('login')) {
            redirect()->setIntendedUrl(route(config('invitation.route_names.preview', 'invitations.preview'), ['token' => $token]));

            return redirect()
                ->route('login')
                ->with('message', $message);
        }

        return redirect()->back()
            ->withErrors(['invitation' => $message]);
    }
}
