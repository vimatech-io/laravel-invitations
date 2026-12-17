# Responding to invitations

How to accept, decline, cancel and resend an invitation, and how to query invitations.

## Accept

```php
$invitation = Invitations::accept($token, $user);
```

When you pass `$user`, `accept()` compares its email with the invited address (trimmed, case-insensitive). On a mismatch it throws `InvitationEmailMismatchException`. This stops someone from accepting with the wrong account and getting whatever the invitation grants.

- Set `invitation.accept.require_matching_email` to `false` only if your application deliberately lets one account accept an invitation addressed to another.
- Neither this check nor `acceptForNewUser()` proves the user owns that address. If that matters, require a verified address (`MustVerifyEmail` plus the `verified` middleware) before calling either method.
- `accept($token)` with no user is never checked.

### Accept after registration

```php
$invitation = Invitations::acceptForNewUser($token, $newUser);
```

`acceptForNewUser()` always compares the emails, whatever `invitation.accept.require_matching_email` says. It throws `InvitationEmailMismatchException` on a mismatch.

To run your own logic on acceptance, see [Acceptance handler](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/acceptance-handler.md).

## Decline

The invitee can refuse an invitation:

```php
Invitations::decline($token);
Invitations::decline($token, $user); // checked when invitation.decline.require_matching_email is true
```

By default, declining is not tied to the invitee. Anyone with the link can decline, signed in or not, and the package's decline route accepts guests. A declined invitation cannot be resent, but the inviter can send a new one to the same address.

Set `invitation.decline.require_matching_email` to `true` to tie declining to the invitee:

- `decline($token, $user)` throws `InvitationEmailMismatchException` when the user's email differs from the invited address (trimmed, case-insensitive).
- The decline route sends a guest to the login page first, like the accept route.
- `decline($token)` with no user is never checked, like `accept($token)`. If you call it yourself, you decide who may decline.

## Cancel

```php
Invitations::cancel($invitation);
```

## Resend

`resend()` issues a new token and resets the expiration. Only pending or expired invitations can be resent. Accepted, cancelled and declined ones throw the matching exception.

```php
Invitations::resend($invitation);
```

If another invitation is pending for the same email and subject, resending an expired one throws `InvitationAlreadyExistsException`. It follows the same duplicate policy as `send()`.

## Query invitations

```php
use Vimatech\Invitation\Models\Invitation;

Invitation::pending()->get();
Invitation::accepted()->get();
Invitation::expired()->get();
Invitation::declined()->get();
Invitation::cancelled()->get();
Invitation::forEmail('john@example.com')->get();
Invitation::forSubject($project)->get();
Invitation::invitedBy($user)->get();
```
