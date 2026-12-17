<a href="https://vimatech.io/open-source">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://vimatech.io/packages/header/laravel-invitations/dark.webp">
    <img alt="Laravel Invitations" src="https://vimatech.io/packages/header/laravel-invitations/light.webp">
  </picture>
</a>

# Email invitations to any Eloquent model

[![CI](https://github.com/vimatech-io/laravel-invitations/actions/workflows/ci.yml/badge.svg)](https://github.com/vimatech-io/laravel-invitations/actions/workflows/ci.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/vimatech/laravel-invitation.svg)](https://packagist.org/packages/vimatech/laravel-invitation)
[![Total Downloads](https://img.shields.io/packagist/dt/vimatech/laravel-invitation.svg)](https://packagist.org/packages/vimatech/laravel-invitation)
[![License](https://img.shields.io/packagist/l/vimatech/laravel-invitation.svg)](https://packagist.org/packages/vimatech/laravel-invitation)

Invite someone by email to join, access or confirm something on any Eloquent model: an organization, a team, a project, a workspace, a document. The package handles the token, the email, the link and the lifecycle: accept, decline, cancel, resend and expire.

## Why Laravel Invitations?

- Works with **any Eloquent model**, not just teams.
- Tokens are HMAC-hashed by default and never stored in plain text.
- No dependency on Jetstream, Breeze or any starter kit.
- You can plug in your own acceptance handler and your own notification.
- Emails are queued and translatable, and the public routes are rate limited.

## Features

| Feature | Supported |
|---------|-----------|
| Invite to any Eloquent model, or to nothing (global invitation) | Yes |
| Send, accept, decline, cancel, resend | Yes |
| Expiration, or no expiration | Yes |
| Metadata stored with each invitation | Yes |
| Duplicate guard for the same email and subject | Yes, can be turned off |
| Tokens hashed with HMAC (default) or bcrypt | Yes |
| Email check when a user accepts or declines | Yes (accept: on by default, decline: off by default) |
| Queued, translatable email | Yes |
| Custom acceptance handler | Yes |
| Custom notification | Yes |
| Events for each step | Yes |
| Public preview, accept and decline routes with a rate limit | Yes |
| UUID or ULID keys | Yes, edit the migration first |
| Starter kit (Jetstream, Breeze) required | No |

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 12 or 13

## Installation

```bash
composer require vimatech/laravel-invitation
```

The Packagist name is singular (`vimatech/laravel-invitation`) and the repository name is plural. The Packagist name cannot change without breaking existing installs, so install the singular.

Publish the config file (optional):

```bash
php artisan vendor:publish --tag="invitation-config"
```

Publish and run the migration:

```bash
php artisan vendor:publish --tag="invitation-migrations"
php artisan migrate
```

The migration stores `subject`, `inviter` and `accepted_by` with `nullableMorphs()`, which uses unsigned big integer ids. If any model you invite to, invite from or accept as uses UUID or ULID keys, edit the published migration first. Replace the matching `nullableMorphs()` with `nullableUuidMorphs()` or `nullableUlidMorphs()`. Otherwise storing such a key fails on MySQL and PostgreSQL.

Publish the views (optional):

```bash
php artisan vendor:publish --tag="invitation-views"
```

## Upgrading

Coming from 1.3 or earlier, read the 1.4.0 entry in the [CHANGELOG](https://github.com/vimatech-io/laravel-invitations/blob/main/CHANGELOG.md). It lists a few behaviour changes, such as the locale of queued notifications, and what to do for each.

## Quick start

```php
use Vimatech\Invitation\Facades\Invitations;

// 1. Send an invitation
$invitation = Invitations::to('john@example.com')
    ->for($project)
    ->invitedBy(auth()->user())
    ->send();

// 2. Accept it, with the token from the email.
// This refuses if auth()->user()->email is not the invited address.
Invitations::accept($token, auth()->user());
```

```
Invite → Email sent → User clicks the link → Accept → Event dispatched
```

The **subject** is the model people are invited to (a project, a team, a workspace). You set it with `->for($model)`. An invitation without a subject is a global invitation.

## Usage

### Send an invitation

```php
$invitation = Invitations::to('john@example.com')->send();
```

Link it to a model and add options:

```php
$invitation = Invitations::to('john@example.com')
    ->for($project)
    ->invitedBy($currentUser)
    ->expiresInDays(7)
    ->withMeta(['role' => 'admin'])
    ->send();
```

If you already have the user model, pass it and the email is read from it:

```php
$invitation = Invitations::toUser($user)
    ->for($project)
    ->send();
```

### The `HasInvitations` trait

```php
use Illuminate\Database\Eloquent\Model;
use Vimatech\Invitation\Concerns\HasInvitations;

class Project extends Model
{
    use HasInvitations;
}

$project->invite('john@example.com')
    ->invitedBy($user)
    ->expiresInDays(10)
    ->withMeta(['role' => 'member'])
    ->send();

$project->inviteUser($user)->send();

$project->invitations;
$project->pendingInvitations;
```

### Accept an invitation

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

### Cancel an invitation

```php
Invitations::cancel($invitation);
```

### Decline an invitation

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

### Resend an invitation

`resend()` issues a new token and resets the expiration. Only pending or expired invitations can be resent. Accepted, cancelled and declined ones throw the matching exception.

```php
Invitations::resend($invitation);
```

If another invitation is pending for the same email and subject, resending an expired one throws `InvitationAlreadyExistsException`. It follows the same duplicate policy as `send()`.

### Query invitations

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

### Email addresses

Every address goes through `Invitation::normalizeEmail()`. It trims spaces and lower-cases letters, non-ASCII ones included: `JOSÉ@example.com` is stored as `josé@example.com`. The same function is used to store the address, in `forEmail()`, and in the email check on accept and decline.

That is all it does:

- Accents are not folded: `josé` and `jose` are different addresses.
- Gmail-style dots and `+tags` are kept.
- Internationalised domains are not converted to punycode.

Your database may compare more loosely. On MySQL with an accent-insensitive collation (the default `utf8mb4_0900_ai_ci`, for example), `josé@example.com` and `jose@example.com` are equal. The duplicate guard then treats them as one address, and `forEmail()` returns both.

## Metadata

Store any data you like with an invitation:

```php
$invitation = Invitations::to('john@example.com')
    ->withMeta(['role' => 'editor', 'department' => 'engineering'])
    ->send();

$invitation->meta['role']; // 'editor'
```

## Expiration

Invitations expire after `expires_after_days` days (default: 7). You can set another delay or a date for one invitation:

```php
Invitations::to('john@example.com')
    ->expiresInDays(30)
    ->send();

Invitations::to('john@example.com')
    ->expiresAt(now()->addWeeks(2))
    ->send();
```

### No expiration

For cases like friend requests, an invitation can stay valid forever:

```php
// For one invitation:
Invitations::to('jane@example.com')
    ->for($user)
    ->neverExpires()
    ->send();

// For all of them, in config:
// 'expires_after_days' => null,
```

## Delivery failures

`send()` creates the invitation, then queues the email.

- On the `sync` queue, the email is sent inside `send()`. If the mail transport fails, `send()` throws after the invitation row was written.
- Inside a database transaction, the email waits for the commit. The default notification implements `ShouldQueueAfterCommit`, so `send()` and `resend()` queue the email once the transaction commits, and not at all if it rolls back. On the `sync` queue, a transport failure then throws from the commit, not from `send()`. The invitation is already committed, so the transaction no longer rolls it back.

Either way, calling `send()` again for the same address and subject throws `InvitationAlreadyExistsException`. To retry delivery, use `resend($invitation)`: it issues a new token for the existing invitation.

## Duplicate policy

By default, a second invitation to the same email for the same subject throws `InvitationAlreadyExistsException`:

```php
$project->invite('john@example.com')->send(); // works
$project->invite('john@example.com')->send(); // throws InvitationAlreadyExistsException
```

The guard ignores invitations past their `expires_at`, and `resend()` applies it too. It is a check before the write, not a database constraint. Two requests inviting the same address to the same subject at the same instant can both pass.

To allow several pending invitations for the same email and subject:

```php
'duplicates' => [
    'allow_pending_for_same_email_and_subject' => true,
],
```

## Events

| Event | When |
|-------|------|
| `InvitationCreated` | The invitation record is created |
| `InvitationSent` | The email is handed to the queue |
| `InvitationAccepted` | The invitation is accepted |
| `InvitationDeclined` | The invitee declines |
| `InvitationExpired` | An expired invitation is found during acceptance |
| `InvitationCancelled` | The invitation is cancelled |
| `InvitationResent` | The invitation is resent with a new token |

Every event has an `$invitation` property. `InvitationAccepted` also has `$user`.

```php
use Vimatech\Invitation\Events\InvitationAccepted;

Event::listen(InvitationAccepted::class, function ($event) {
    $event->invitation->subject->members()->attach($event->user);
});
```

## Custom acceptance handler

With a callback:

```php
use Vimatech\Invitation\InvitationManager;

InvitationManager::acceptedUsing(function ($invitation, $user) {
    $invitation->subject->members()->attach($user, [
        'role' => $invitation->meta['role'] ?? 'member',
    ]);
});
```

Or with a class that implements the `AcceptsInvitations` contract:

```php
use Illuminate\Database\Eloquent\Model;
use Vimatech\Invitation\Contracts\AcceptsInvitations;
use Vimatech\Invitation\Models\Invitation;

class MyAcceptanceHandler implements AcceptsInvitations
{
    public function accept(Invitation $invitation, ?Model $user = null): void
    {
        // Your logic here
    }
}
```

```php
// config/invitation.php
'acceptance_handler' => App\Invitations\MyAcceptanceHandler::class,
```

The status update and the handler run in one database transaction. If the handler throws, the invitation stays pending. A queued job dispatched from the handler should use `afterCommit` if it reads what the handler wrote.

## Custom notification

The default notification implements `ShouldBeEncrypted`. Its queued job is encrypted with `APP_KEY`, so the queue backend and `failed_jobs` never hold the plain token or the invitee's address.

### Extend the default notification

```php
use Vimatech\Invitation\Notifications\InvitationNotification;

class CustomInvitationNotification extends InvitationNotification
{
    protected function getSubjectLine(): string
    {
        return __('Join :team!', ['team' => $this->invitation->subject?->name]);
    }

    protected function getGreetingLine(): string
    {
        return __('You have been invited to collaborate.');
    }

    protected function getActionText(): string
    {
        return __('Accept Invitation');
    }
}
```

```php
// config/invitation.php
'notification' => App\Notifications\CustomInvitationNotification::class,
```

The inviter's name is escaped before it goes into the mail, so a name cannot become a link, emphasis or a heading. Only characters that create Markdown structure are escaped: `\`, `` ` ``, `*`, `_`, `[`, `]`, `!`, `~`, and a leading `#`, `+`, `-` or number followed by `.` or `)`. A name like `Jean-Pierre O. (Admin)` appears unchanged in the HTML and the plain-text part.

If your subclass puts another user-controlled value in a mail line (a subject name, a custom message), call the protected `static::escapeMarkdown()` on it. The subject line is a header and is not parsed as Markdown.

The constructor properties `$invitation` and `$plainToken` are plain public properties, not `readonly`. Do not redeclare them as `readonly` in your subclass. PHP 8.3 cannot restore a parent's readonly property from a subclass when the job comes back from the queue.

### Locale

The manager sets the notification's locale to the application locale at send time. A queued email is therefore rendered in the sender's language, not the queue worker's. A locale set with `Notification::locale(...)` still wins. A notification that sets its own locale keeps it, which is also how you send every invitation in one language:

```php
use Vimatech\Invitation\Models\Invitation;

class CustomInvitationNotification extends InvitationNotification
{
    public function __construct(Invitation $invitation, ?string $plainToken = null)
    {
        parent::__construct($invitation, $plainToken);

        $this->locale(config('app.locale'));
    }
}
```

### Write your own notification

Point `notification` in the config at your class. It receives the `Invitation` model and the plain token in its constructor.

A class that does not extend `InvitationNotification` inherits neither `ShouldBeEncrypted` nor `ShouldQueueAfterCommit`. Implement them yourself if you want the payload encrypted and held until commit. You also have to escape user-controlled values yourself.

### Translations

Notification strings, the preview page and the messages flashed by the accept and decline routes all use `__()`. To translate them, add a JSON file such as `lang/fr.json`:

```json
{
    "You have been invited": "Vous avez été invité",
    "View Invitation": "Voir l'invitation",
    "This invitation will expire on :date.": "Cette invitation expirera le :date.",
    "Invited by: :name": "Invité par : :name"
}
```

## Public routes

When `routes.enabled` is `true` (the default), the package registers:

| Method | URI | Name |
|--------|-----|------|
| GET | `/invitations/{token}` | `invitations.preview` |
| POST | `/invitations/{token}/accept` | `invitations.accept` |
| POST | `/invitations/{token}/decline` | `invitations.decline` |

Tokens in these URIs must match `[a-zA-Z0-9]{64}`.

Configure them in `config/invitation.php`:

```php
'routes' => [
    'enabled' => true,
    'prefix' => 'invitations',
    'middleware' => ['web'],
    'throttle' => 'throttle:30,1', // Per-IP rate limit. Set to null to disable.
],

'route_names' => [
    'preview' => 'invitations.preview',
    'accept' => 'invitations.accept',
    'decline' => 'invitations.decline',
],
```

`route_names` are the names that the preview view's forms and the controller's guest redirect resolve. The package registers its routes under the default names. Change them only if you turn off `routes.enabled` and register your own routes.

Turning off `routes.enabled` removes these three routes, and also the route that `invitation.route_name` points to by default. `send()` and `resend()` then need `invitation.url_generator` to build the invitation link. Without it, they throw `InvitationConfigurationException` before writing anything.

### Authentication and routes

- **Preview (`GET`)** is public. Anyone with the link can see the invitation. An unknown token gets a `404`.
- **Accept (`POST`)** has no `auth` middleware by default, but it does not accept anonymously either: the controller checks for a signed-in user.
  - A guest is redirected to the `login` route if one exists, otherwise back with an error.
  - The preview page is stored as the intended URL, so a login flow that ends with `redirect()->intended()` returns the user to the invitation. The token is never put in the login URL.
  - A signed-in user whose email does not match gets "This invitation was sent to a different email address." instead of being accepted.
- **Decline (`POST`)** accepts guests by default. With `invitation.decline.require_matching_email` set to `true`, it treats a guest like the accept route and refuses a signed-in user whose email does not match. See [Decline an invitation](#decline-an-invitation).

Two common patterns:

- **Existing user:** add `auth` middleware if you want a hard redirect to login whatever the route does itself, then call `Invitations::accept($token, auth()->user())`.
- **New user:** send them to registration, then call `Invitations::acceptForNewUser($token, $newUser)` after signup. It always checks that the registered email matches the invitation.

To require authentication on every package route, add `auth` to the middleware in the config:

```php
'middleware' => ['web', 'auth'],
```

## Database schema

```
invitations
├── id
├── uuid
├── email
├── token_hash
├── subject_type / subject_id         (polymorphic, nullable)
├── inviter_type / inviter_id         (polymorphic, nullable)
├── accepted_by_type / accepted_by_id (polymorphic, nullable)
├── status                            (pending, accepted, declined, expired, cancelled)
├── expires_at
├── accepted_at
├── declined_at
├── cancelled_at
├── meta                              (JSON)
└── timestamps
```

## Token security

- A token is `Str::random(64)`.
- It is hashed before storage, with HMAC (default) or bcrypt.
- The plain token exists only when the invitation is created or sent.
- Verification uses constant-time comparison: `hash_equals` for HMAC, `password_verify` for hash.

### HMAC (default)

The hash is deterministic, so a token is found with one indexed query.

The key is `invitation.token_hmac_key`. If you leave it unset, it falls back to `APP_KEY`. That ties every pending invitation to `APP_KEY`: after you rotate it, no outstanding token matches and holders see "invitation not found". Set `INVITATION_TOKEN_HMAC_KEY` (at least 32 characters) to decouple the two.

To adopt a dedicated key without invalidating tokens already sent, first set it to your current `APP_KEY` value. The hashes are byte-identical. Then rotate the two independently.

### Hash (bcrypt)

Prefer `hmac` with a dedicated key. The `hash` strategy gives no real extra protection if your database leaks. The tokens are 64 random characters, which cannot be brute-forced from an HMAC digest either, as long as the HMAC key does not leak with the database.

Set `token_strategy` to `hash` to use bcrypt.

#### Cost

The hash is not deterministic, so a lookup cannot use the index. The package checks the token against stored invitations one by one, newest first by primary key, until one matches. Accepted and cancelled invitations are included. The order holds for integer, ULID and UUIDv7 keys. With UUIDv4 keys it is arbitrary.

An unknown token sent to the public preview route therefore costs one bcrypt check per stored row.

#### HMAC key still needed

Under `hash`, a lookup first tries an HMAC digest of the token, to find tokens issued before a switch from `hmac`. It still needs an HMAC key: `INVITATION_TOKEN_HMAC_KEY` or `APP_KEY`. With neither, or with a dedicated key shorter than 32 characters, it throws `InvitationConfigurationException`.

#### Switching strategy

- From `hmac` to `hash`: issued tokens keep working.
- From `hash` to `hmac`: tokens issued under `hash` are no longer found.

## Configuration

The full `config/invitation.php`:

```php
return [
    'table' => 'invitations',
    'model' => \Vimatech\Invitation\Models\Invitation::class,
    'expires_after_days' => 7, // Set to null for invitations that never expire
    'notification' => \Vimatech\Invitation\Notifications\InvitationNotification::class,
    'acceptance_handler' => null,
    'routes' => [
        'enabled' => true,
        'prefix' => 'invitations',
        'middleware' => ['web'],
        'throttle' => 'throttle:30,1',
    ],
    'route_names' => [
        'preview' => 'invitations.preview',
        'accept' => 'invitations.accept',
        'decline' => 'invitations.decline',
    ],
    'route_name' => 'invitations.preview',
    'url_generator' => null,
    'duplicates' => [
        'allow_pending_for_same_email_and_subject' => false,
    ],
    'accept' => [
        'require_matching_email' => true,
    ],
    'decline' => [
        'require_matching_email' => false,
    ],
    'token_strategy' => 'hmac', // 'hmac' (recommended) or 'hash'. Any other value is refused.
    'token_hmac_key' => env('INVITATION_TOKEN_HMAC_KEY'), // At least 32 characters. Falls back to APP_KEY.
];
```

## Exceptions

All exceptions extend `InvitationException`.

- `InvitationNotFoundException`: the token is invalid or matches no invitation.
- `InvitationEmailMismatchException`: extends `InvitationNotFoundException`. The user's email does not match the invited address (on accept, and on decline when `invitation.decline.require_matching_email` is `true`).
- `InvitationExpiredException`: the invitation has expired.
- `InvitationAlreadyAcceptedException`: it was already accepted.
- `InvitationCancelledException`: it was cancelled.
- `InvitationDeclinedException`: the invitee declined it.
- `InvitationAlreadyExistsException`: a pending invitation already exists for this email and subject.
- `InvitationConfigurationException`: the package is misconfigured. Causes: an unknown `token_strategy`, a dedicated HMAC key shorter than 32 characters, no HMAC key at all (`APP_KEY` is empty too), or no way to build the invitation link when sending.

## Testing

```bash
composer test       # Pest
composer analyse    # PHPStan
composer format     # Pint
```

## Changelog

See the [CHANGELOG](https://github.com/vimatech-io/laravel-invitations/blob/main/CHANGELOG.md) for what changed in each release.

## Contributing

Contributions are welcome. Run `composer test`, `composer analyse` and `composer format` before you open a pull request. See [CONTRIBUTING](https://github.com/vimatech-io/laravel-invitations/blob/main/CONTRIBUTING.md).

## Security

Do not open a public issue for a vulnerability. Follow the [security policy](https://github.com/vimatech-io/laravel-invitations/blob/main/SECURITY.md).

## License

MIT. See the [license file](https://github.com/vimatech-io/laravel-invitations/blob/main/LICENSE.md).

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-invitations), Senior Laravel Consultant for SaaS.
