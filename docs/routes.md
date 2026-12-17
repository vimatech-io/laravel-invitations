# Public routes

The three routes the package registers, how they treat guests, and how to configure or turn them off.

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

## Authentication and routes

- **Preview (`GET`)** is public. Anyone with the link can see the invitation. An unknown token gets a `404`.
- **Accept (`POST`)** has no `auth` middleware by default, but it does not accept anonymously either: the controller checks for a signed-in user.
  - A guest is redirected to the `login` route if one exists, otherwise back with an error.
  - The preview page is stored as the intended URL, so a login flow that ends with `redirect()->intended()` returns the user to the invitation. The token is never put in the login URL.
  - A signed-in user whose email does not match gets "This invitation was sent to a different email address." instead of being accepted.
- **Decline (`POST`)** accepts guests by default. With `invitation.decline.require_matching_email` set to `true`, it treats a guest like the accept route and refuses a signed-in user whose email does not match. See [Responding to invitations](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/responding.md).

Two common patterns:

- **Existing user:** add `auth` middleware if you want a hard redirect to login whatever the route does itself, then call `Invitations::accept($token, auth()->user())`.
- **New user:** send them to registration, then call `Invitations::acceptForNewUser($token, $newUser)` after signup. It always checks that the registered email matches the invitation.

To require authentication on every package route, add `auth` to the middleware in the config:

```php
'middleware' => ['web', 'auth'],
```
