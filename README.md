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

Generic email-based invitations for Laravel. Invite anyone to join, access, or accept an action related to any Eloquent model: Organization, Team, Project, Workspace, Document, and more.

## Why Laravel Invitations?

- Invite users to **any Eloquent model**: not just teams
- Secure token-based workflow (HMAC by default)
- Framework-agnostic: no dependency on Jetstream, Breeze, or any starter kit
- Extensible acceptance handlers and custom notifications
- Production-ready with queued emails, i18n, and rate-limited routes

## Quick start

```php
// 1. Send an invitation
$invitation = Invitations::to('john@example.com')
    ->for($project)
    ->invitedBy(auth()->user())
    ->send();

// 2. Accept the invitation (via token from email)
// Refuses if auth()->user()->email does not match the invited address.
Invitations::accept($token, auth()->user());
```

```
Invite → Email sent → User clicks link → Accept → Event dispatched
```

> **Subject**: The model being invited to (Project, Team, Organization, Workspace, etc.). Set via `->for($model)`. An invitation without a subject is a "global" invitation.

## Requirements

- PHP 8.3+
- Laravel 12 or 13

## Installation

```bash
composer require vimatech/laravel-invitation
```

> The Packagist name is singular (`vimatech/laravel-invitation`) while the
> repository is plural. The published name cannot change without breaking
> existing installs, so it stays as it is: install the singular, read the plural.


### Publish the configuration file (optional)

```bash
php artisan vendor:publish --tag="invitation-config"
```

### Publish and run migrations

```bash
php artisan vendor:publish --tag="invitation-migrations"
php artisan migrate
```

The migration stores `subject`, `inviter` and `accepted_by` with `nullableMorphs()`, whose id columns are unsigned big integers. If any model you invite to, invite from, or accept as uses UUID or ULID keys, edit the published migration before running it: replace the matching `nullableMorphs()` with `nullableUuidMorphs()` or `nullableUlidMorphs()`. Without that change, storing such a key fails on MySQL and PostgreSQL.

### Publish views (optional)

```bash
php artisan vendor:publish --tag="invitation-views"
```

## Usage

### Basic invitation

```php
use Vimatech\Invitation\Facades\Invitations;

$invitation = Invitations::to('john@example.com')->send();
```

### Invitation to a User model

If you already have the user model, you can pass it directly, the email will be extracted automatically:

```php
$invitation = Invitations::toUser($user)
    ->for($project)
    ->send();

// Or via the HasInvitations trait:
$project->inviteUser($user)->send();
```

### Invitation linked to a model

```php
$invitation = Invitations::to('john@example.com')
    ->for($project)
    ->invitedBy($currentUser)
    ->expiresInDays(7)
    ->withMeta(['role' => 'admin'])
    ->send();
```

### Using the `HasInvitations` trait

```php
use Illuminate\Database\Eloquent\Model;
use Vimatech\Invitation\Concerns\HasInvitations;

class Project extends Model
{
    use HasInvitations;
}

// Then:
$project->invite('john@example.com')
    ->invitedBy($user)
    ->expiresInDays(10)
    ->withMeta(['role' => 'member'])
    ->send();

// List invitations
$project->invitations;
$project->pendingInvitations;
```

### Accepting an invitation

```php
$invitation = Invitations::accept($token, $user);
```

When `$user` is given, `accept()` compares its email to the invited address (trimmed, case-insensitive) and throws `InvitationEmailMismatchException` on a mismatch, so accepting with the wrong account fails instead of silently granting whatever the invitation grants. Set `invitation.accept.require_matching_email` to `false` only if an application intentionally lets one account accept an invitation addressed to another. Neither this check nor `acceptForNewUser()` verifies that the user's email address is actually owned by them: require a verified address (`MustVerifyEmail` plus the `verified` middleware) before calling either method if that matters. `accept($token)` with no user is unchanged and is never checked.

### Accepting after registration (new user)

```php
// After user registration:
$invitation = Invitations::acceptForNewUser($token, $newUser);
```

`acceptForNewUser()` always compares the invitation email to `$newUser`'s email, whatever `invitation.accept.require_matching_email` says, and throws `InvitationEmailMismatchException` on a mismatch.

### Cancelling an invitation

```php
Invitations::cancel($invitation);
```

### Declining an invitation (by invitee)

The invitee can actively refuse an invitation:

```php
Invitations::decline($token);
Invitations::decline($token, $user); // checked when invitation.decline.require_matching_email is true
```

By default, declining is not bound to the invitee: anyone holding the link can decline, signed in or not, and the package's decline route accepts guests. A declined invitation cannot be resent, but the inviter can send a new one to the same address. Set `invitation.decline.require_matching_email` to `true` to bind declining to the invitee: `decline($token, $user)` then throws `InvitationEmailMismatchException` when `$user`'s email differs from the invited address (trimmed, case-insensitive), and the package's decline route sends a guest to the login page first, as the accept route does. `decline($token)` with no user is never checked, exactly like `accept($token)`: an application that calls it directly decides itself who may decline.

### Resending an invitation

Resend generates a new token and resets the expiration. Only pending or expired invitations can be resent: accepted, cancelled and declined invitations throw the matching exception. Resending an expired invitation while another invitation is pending for the same email and subject throws `InvitationAlreadyExistsException`, under the same duplicate policy as `send()`.

```php
Invitations::resend($invitation);
```

### Querying invitations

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

Every address goes through `Invitation::normalizeEmail()`: surrounding spaces are trimmed and letters are lower-cased, including non-ASCII ones (`JOSÉ@example.com` is stored as `josé@example.com`). That is the only normalisation: accents are not folded (`josé` and `jose` are different addresses for the package), Gmail-style dots and `+tags` are kept, and internationalised domains are not converted to punycode. The same function is used to store the address, by `forEmail()`, and by the email check on accept and decline.

The database can still compare more loosely than the package. On MySQL with an accent-insensitive collation (the default `utf8mb4_0900_ai_ci`, for example), `josé@example.com` and `jose@example.com` are equal, so the duplicate guard treats them as the same address and `forEmail()` returns both.

## Metadata

Store any custom data with an invitation:

```php
$invitation = Invitations::to('john@example.com')
    ->withMeta(['role' => 'editor', 'department' => 'engineering'])
    ->send();

// Access later:
$invitation->meta['role']; // 'editor'
```

## Expiration

Invitations expire based on the `expires_after_days` config (default: 7 days). You can also set a custom expiration:

```php
Invitations::to('john@example.com')
    ->expiresInDays(30)
    ->send();

// Or with a specific date:
Invitations::to('john@example.com')
    ->expiresAt(now()->addWeeks(2))
    ->send();
```

### No expiration

For use cases like friend requests where invitations should stay active indefinitely:

```php
// Per invitation:
Invitations::to('jane@example.com')
    ->for($user)
    ->neverExpires()
    ->send();

// Or globally via config:
// 'expires_after_days' => null,
```

## Delivery failures

`send()` creates the invitation, then queues the email. On the `sync` queue the email is sent inside `send()`, so a mail transport failure throws from `send()` after the invitation row was written. Inside a database transaction, the email waits for the transaction to commit (the notification implements `ShouldQueueAfterCommit`): on the `sync` queue a transport failure then throws from the commit, after the invitation row is committed, not from `send()` inside your transaction, so the transaction no longer rolls the invitation back. Either way, calling `send()` again for the same address and subject then throws `InvitationAlreadyExistsException`: use `resend($invitation)` to retry delivery, which issues a new token for the existing invitation.

## Duplicate Policy

By default, sending a second invitation to the same email for the same subject throws an `InvitationAlreadyExistsException`:

```php
$project->invite('john@example.com')->send(); // ✅
$project->invite('john@example.com')->send(); // ❌ InvitationAlreadyExistsException
```

The guard ignores invitations past their `expires_at`, and `resend()` applies it too. It is a check made before the write, not a database constraint: two requests inviting the same address to the same subject at the same instant can both pass it.

To allow duplicate pending invitations, set this in your config:

```php
'duplicates' => [
    'allow_pending_for_same_email_and_subject' => true,
],
```

## Events

The following events are dispatched:

| Event | When |
|-------|------|
| `InvitationCreated` | Invitation record created |
| `InvitationSent` | Notification sent |
| `InvitationAccepted` | Invitation accepted |
| `InvitationDeclined` | Invitation declined by invitee |
| `InvitationExpired` | Expired invitation discovered during acceptance |
| `InvitationCancelled` | Invitation cancelled |
| `InvitationResent` | Invitation resent with new token |

All events contain the `$invitation` property. `InvitationAccepted` also contains the `$user`.

### Listening to events

```php
use Vimatech\Invitation\Events\InvitationAccepted;

Event::listen(InvitationAccepted::class, function ($event) {
    $event->invitation->subject->members()->attach($event->user);
});
```

## Custom Acceptance Handler

### Via callback

```php
use Vimatech\Invitation\InvitationManager;

InvitationManager::acceptedUsing(function ($invitation, $user) {
    $invitation->subject->members()->attach($user, [
        'role' => $invitation->meta['role'] ?? 'member',
    ]);
});
```

### Via config

Create a class implementing the `AcceptsInvitations` contract:

```php
use Vimatech\Invitation\Contracts\AcceptsInvitations;
use Vimatech\Invitation\Models\Invitation;
use Illuminate\Database\Eloquent\Model;

class MyAcceptanceHandler implements AcceptsInvitations
{
    public function accept(Invitation $invitation, ?Model $user = null): void
    {
        // Your logic here
    }
}
```

Then set it in config:

```php
// config/invitation.php
'acceptance_handler' => App\Invitations\MyAcceptanceHandler::class,
```

## Custom Notification

The default notification implements `ShouldBeEncrypted`, so its queued job is encrypted with `APP_KEY` and does not carry the plain token or the invitee's address in clear text in the queue backend or in `failed_jobs`. You can customize the invitation email in several ways:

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

The inviter's name is escaped before it goes into the mail, so a name cannot turn into a link, emphasis or a heading. Only the characters that create Markdown structure are escaped (`\`, `` ` ``, `*`, `_`, `[`, `]`, `!`, `~`, and a leading `#`, `+`, `-` or number followed by `.` or `)`), so an ordinary name such as `Jean-Pierre O. (Admin)` appears unchanged in both the HTML and the plain-text part. A notification extending `InvitationNotification` can apply the same protected `static::escapeMarkdown()` to any other value a user controls (a subject name, a custom message) that it puts in a mail line; the subject line is a header and is not parsed as Markdown. A fully custom notification has to escape such values itself.

The manager sets the notification's locale to the application locale at the time of sending, so a queued email is rendered in the sender's language, not the queue worker's. A locale set with `Notification::locale(...)` still takes precedence. A notification that sets its own locale keeps it, which is also how to send every invitation in one fixed language:

```php
class CustomInvitationNotification extends InvitationNotification
{
    public function __construct(Invitation $invitation, ?string $plainToken = null)
    {
        parent::__construct($invitation, $plainToken);

        $this->locale(config('app.locale'));
    }
}
```

### Or create a fully custom notification

```php
// config/invitation.php
'notification' => App\Notifications\CustomInvitationNotification::class,
```

The default notification also implements `ShouldQueueAfterCommit`: when `send()` or `resend()` runs inside a database transaction, the email is queued once the transaction commits, and not at all if it rolls back.

A notification that does not extend `InvitationNotification` inherits neither `ShouldBeEncrypted` nor `ShouldQueueAfterCommit`: implement them directly if the queued payload should be encrypted and held until commit.

Your notification will receive the `Invitation` model and the plain token in its constructor.

### Translations

All notification strings, the preview page and the messages flashed by the accept and decline routes use Laravel's `__()` helper. Add translations via JSON files:

```json
// lang/fr.json
{
    "You have been invited": "Vous avez été invité",
    "View Invitation": "Voir l'invitation",
    "This invitation will expire on :date.": "Cette invitation expirera le :date.",
    "Invited by: :name": "Invité par : :name"
}
```

## Public Routes

When `routes.enabled` is `true` (default), the package registers:

| Method | URI | Name |
|--------|-----|------|
| GET | `/invitations/{token}` | `invitations.preview` |
| POST | `/invitations/{token}/accept` | `invitations.accept` |
| POST | `/invitations/{token}/decline` | `invitations.decline` |

Configure in `config/invitation.php`:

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

`route_names` holds the route names that the preview view's accept and decline forms, and the controller's redirect for a guest, resolve. The package registers its routes under these default names, so change them only if you disable `routes.enabled` and register your own routes under other names.

Disabling `routes.enabled` removes these three routes, and it also removes the route that `invitation.route_name` points to by default. `send()` and `resend()` then need `invitation.url_generator` set to build the invitation link; without it, they now throw `InvitationConfigurationException` before writing anything, rather than failing later in a queue worker.

### Authentication and routes

The **preview page** (`GET`) is public: anyone with the link can view the invitation details. An unknown token gets a `404`.

The **accept route** (`POST`) does not carry an `auth` middleware by default, but it does not accept anonymously either: the controller checks for a signed-in user itself. A guest is redirected to the named `login` route (when one exists; otherwise the request is redirected back with an error), with the preview page stored as the session's intended URL, so a login flow that finishes with `redirect()->intended()` returns the user to the invitation. The token is not passed in the login URL's query string.

The **decline route** (`POST`) accepts a guest by default. With `invitation.decline.require_matching_email` set to `true`, it handles a guest like the accept route and refuses a signed-in user whose email does not match. See [Declining an invitation](#declining-an-invitation-by-invitee).

The accept route also inherits the email check described under [Accepting an invitation](#accepting-an-invitation): a signed-in user whose email does not match the invited address gets "This invitation was sent to a different email address." instead of being accepted.

Two common patterns:

- **Existing user**: Add `auth` middleware if you want a hard redirect to login regardless of the route's own guest handling, then call `Invitations::accept($token, auth()->user())`
- **New user**: Redirect to registration, then call `Invitations::acceptForNewUser($token, $newUser)` after signup, which always verifies the registered email matches the invitation

To require authentication, add `auth` to the route middleware in config:

```php
'middleware' => ['web', 'auth'],
```

## Database Schema

```
invitations
├── id
├── uuid
├── email
├── token_hash
├── subject_type / subject_id    (polymorphic, nullable)
├── inviter_type / inviter_id    (polymorphic, nullable)
├── accepted_by_type / accepted_by_id (polymorphic, nullable)
├── status                       (pending, accepted, declined, expired, cancelled)
├── expires_at
├── accepted_at
├── declined_at
├── cancelled_at
├── meta                         (JSON)
└── timestamps
```

## Token Security

- Tokens are generated using `Str::random(64)`
- Tokens are hashed before storage using HMAC (default) or bcrypt
- HMAC (default): deterministic, allows direct DB lookup (O(1))
- The HMAC key is `invitation.token_hmac_key`. Left unset it falls back to `APP_KEY`, which
  ties every pending invitation to it: rotating `APP_KEY` stops every outstanding token from
  matching and holders see "invitation not found". Set `INVITATION_TOKEN_HMAC_KEY` to decouple
  them. To adopt one without invalidating tokens already sent, set it to your current `APP_KEY`
  value first: the hashes are byte-identical. Rotate the two independently afterwards.
- Hash (`token_strategy` set to `hash`, bcrypt by default): non-deterministic, so a lookup cannot
  use the index. A token is checked against the stored invitations one by one, newest first by
  primary key (true for integer, ULID and UUIDv7 keys; with UUIDv4 keys the order is arbitrary),
  accepted and cancelled ones included, until one matches: an unknown token sent to the public
  preview route costs one bcrypt check per stored row. It adds no
  practical protection over HMAC for a database leak: the tokens are 64 random characters, which
  cannot be brute-forced from an HMAC digest either, as long as the HMAC key is not leaked with the
  database. Prefer `hmac` with a dedicated key.
- Under `hash`, a lookup first looks for an HMAC digest of the token (tokens issued before a switch
  from `hmac`), so it still needs an HMAC key: `INVITATION_TOKEN_HMAC_KEY` or `APP_KEY`. Without
  either, or with a dedicated key shorter than 32 characters, it throws `InvitationConfigurationException`.
- Switching from `hmac` to `hash` keeps the tokens already issued working. Switching from `hash`
  to `hmac` does not: tokens issued under `hash` are no longer found.
- The plain token is only available at the moment of creation/sending
- Token verification uses constant-time comparison (`hash_equals` for HMAC, `password_verify` for hash)
- Route tokens are validated via regex constraint (`[a-zA-Z0-9]{64}`)

## Configuration

Full config options in `config/invitation.php`:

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
    'token_strategy' => 'hmac', // 'hmac' (recommended) or 'hash'; any other value is refused
    'token_hmac_key' => env('INVITATION_TOKEN_HMAC_KEY'), // min 32 chars; falls back to APP_KEY
];
```

## Exceptions

All exceptions extend `InvitationException`:

- `InvitationNotFoundException`: Token invalid or no matching invitation
- `InvitationEmailMismatchException`: Extends `InvitationNotFoundException`. The given user's email does not match the invited address (on accept, and on decline when `invitation.decline.require_matching_email` is `true`)
- `InvitationExpiredException`: Invitation has expired
- `InvitationAlreadyAcceptedException`: Already accepted
- `InvitationCancelledException`: Invitation was cancelled
- `InvitationDeclinedException`: Invitation was declined by invitee
- `InvitationAlreadyExistsException`: Duplicate pending invitation
- `InvitationConfigurationException`: The package is misconfigured (an unknown `token_strategy`, a dedicated HMAC key shorter than 32 characters, no HMAC key at all because `APP_KEY` is empty too, or no way to build the invitation link when sending)

## Testing

```bash
composer test       # Pest
composer analyse    # PHPStan
composer format     # Pint
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Changelog

Please see [CHANGELOG.md](CHANGELOG.md) for recent changes.

## Security Vulnerabilities

If you discover a security vulnerability, please review our [security policy](SECURITY.md). **Do not** open a public GitHub issue.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-invitations), Laravel SaaS architect.
