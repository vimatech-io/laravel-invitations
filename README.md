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

- Works with any Eloquent model, not just teams.
- Tokens are HMAC-hashed by default and never stored in plain text.
- No dependency on Jetstream, Breeze or any starter kit.
- Plug in your own acceptance handler and your own notification.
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
| Custom acceptance handler and custom notification | Yes |
| Public preview, accept and decline routes with a rate limit | Yes |

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 12 or 13

## Installation

```bash
composer require vimatech/laravel-invitation
php artisan vendor:publish --tag="invitation-migrations"
php artisan migrate
```

The Composer name is singular (`vimatech/laravel-invitation`). The repository name is plural.

Publish the config file or the views (both optional):

```bash
php artisan vendor:publish --tag="invitation-config"
php artisan vendor:publish --tag="invitation-views"
```

## Quick start

```php
use Vimatech\Invitation\Facades\Invitations;

// 1. Send an invitation
$invitation = Invitations::to('john@example.com')
    ->for($project)
    ->invitedBy(auth()->user())
    ->expiresInDays(7)
    ->withMeta(['role' => 'admin'])
    ->send();

// 2. Accept it, with the token from the email.
// This refuses if auth()->user()->email is not the invited address.
Invitations::accept($token, auth()->user());

// Other steps
Invitations::decline($token);
Invitations::cancel($invitation);
Invitations::resend($invitation);
```

Or start from the model:

```php
use Vimatech\Invitation\Concerns\HasInvitations;

class Project extends Model
{
    use HasInvitations;
}

$project->invite('john@example.com')->invitedBy($user)->send();
$project->pendingInvitations;
```

The **subject** is the model people are invited to. You set it with `->for($model)`. An invitation without a subject is a global invitation.

- The migration uses integer ids for the subject, inviter and accepting user. With UUID or ULID keys, edit the published migration first, or storing a key fails. See [Database](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/database.md).
- Decline is open to anyone with the link by default. Set `invitation.decline.require_matching_email` to `true` to tie it to the invitee.
- With `token_hmac_key` unset, tokens depend on `APP_KEY`. Rotating it makes every pending token unusable. Set `INVITATION_TOKEN_HMAC_KEY`.

## Documentation

- [Sending invitations](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/sending.md): the fluent API, the `HasInvitations` trait, metadata and expiration.
- [Responding to invitations](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/responding.md): accept, decline, cancel, resend and query.
- [Delivery and duplicates](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/delivery-and-duplicates.md): what happens when the email fails, and the duplicate guard.
- [Email addresses](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/email-addresses.md): how addresses are normalised.
- [Events](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/events.md): the seven events and when they fire.
- [Acceptance handler](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/acceptance-handler.md): run your own logic when someone accepts.
- [Notifications](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/notifications.md): customise the email, its locale and its translations.
- [Public routes](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/routes.md): the preview, accept and decline routes, and how they treat guests.
- [Token security](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/token-security.md): HMAC or bcrypt, keys and switching strategy.
- [Database](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/database.md): the table and UUID or ULID keys.
- [Configuration](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/configuration.md): every option in `config/invitation.php`.
- [Exceptions](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/exceptions.md): what is thrown and when.

## Testing

```bash
composer test       # Pest
composer analyse    # PHPStan
composer format     # Pint
```

## Changelog

See the [CHANGELOG](https://github.com/vimatech-io/laravel-invitations/blob/main/CHANGELOG.md). Upgrade notes for each version are in the same file.

## Contributing

Contributions are welcome. Run `composer test`, `composer analyse` and `composer format` before you open a pull request. See [CONTRIBUTING](https://github.com/vimatech-io/laravel-invitations/blob/main/CONTRIBUTING.md).

## Security

Do not open a public issue for a vulnerability. Follow the [security policy](https://github.com/vimatech-io/laravel-invitations/blob/main/SECURITY.md).

## License

MIT. See the [license file](https://github.com/vimatech-io/laravel-invitations/blob/main/LICENSE.md).

## Credits

Built and maintained by [Vimatech](https://vimatech.io).
Created by [Adel Zemzemi](https://adelzemzemi.com/?utm_source=github&utm_medium=package&utm_campaign=laravel-invitations), senior software and AI engineer, Laravel specialist.
