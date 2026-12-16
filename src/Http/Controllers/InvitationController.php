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
use Vimatech\Invitation\Exceptions\InvitationException;
use Vimatech\Invitation\Exceptions\InvitationExpiredException;
use Vimatech\Invitation\Exceptions\InvitationNotFoundException;
use Vimatech\Invitation\InvitationManager;

class InvitationController extends Controller
{
    public function __construct(
        private readonly InvitationManager $manager,
    ) {}

    public function preview(Request $request, string $token): View
    {
        try {
            $invitation = $this->manager->findByToken($token);
        } catch (InvitationNotFoundException) {
            abort(404);
        }

        $invitation->loadMissing(['inviter', 'subject']);

        if (! $request->user()) {
            redirect()->setIntendedUrl($request->url());
        }

        // @phpstan-ignore argument.type (Larastan cannot resolve a package view namespace)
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
            return $this->redirectGuestToLogin($token, __('Please log in to accept the invitation.'));
        }

        try {
            /** @var Model $user */
            $this->manager->accept($token, $user);
        } catch (InvitationException $exception) {
            return $this->refuse($exception);
        }

        return redirect()->back()->with('status', __('Invitation accepted successfully.'));
    }

    public function decline(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();

        if (! $user && $this->manager->declineRequiresMatchingEmail()) {
            return $this->redirectGuestToLogin($token, __('Please log in to decline the invitation.'));
        }

        try {
            /** @var Model|null $user */
            $this->manager->decline($token, $user);
        } catch (InvitationException $exception) {
            return $this->refuse($exception);
        }

        return redirect()->back()->with('status', __('Invitation declined.'));
    }

    private function refuse(InvitationException $exception): RedirectResponse
    {
        $message = match (true) {
            $exception instanceof InvitationEmailMismatchException => __('This invitation was sent to a different email address.'),
            $exception instanceof InvitationNotFoundException => __('Invalid invitation token.'),
            $exception instanceof InvitationExpiredException => __('This invitation has expired.'),
            $exception instanceof InvitationAlreadyAcceptedException => __('This invitation has already been accepted.'),
            $exception instanceof InvitationCancelledException => __('This invitation has been cancelled.'),
            $exception instanceof InvitationDeclinedException => __('This invitation has already been declined.'),
            default => throw $exception,
        };

        return redirect()->back()->withErrors(['invitation' => $message]);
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
