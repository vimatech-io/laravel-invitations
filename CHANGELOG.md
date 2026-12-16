# Changelog

All notable changes to `vimatech/laravel-invitation` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Upgrading

Behaviour changes first, then the steps that only some applications need.

- **`invitation.token_strategy`** must now be exactly `hmac` or `hash`. Any other value, `null` included, throws `InvitationConfigurationException` where it used to select bcrypt silently: if yours is not one of the two, set it to `hash` to keep the tokens already issued working.
- **Unknown preview token:** `GET /invitations/{token}` now answers `404` instead of redirecting back to the `Referer` with an `invitation` error.
- **`resend()`** throws `InvitationAlreadyExistsException` when another invitation is pending for the same email and subject: cancel the other one first, or resend that one.
- **Inside a database transaction** the invitation email is queued after commit. On the `sync` queue a mail failure then throws after the invitation is committed, leaving it pending with no email sent; retry with `resend($invitation)`.
- **Invitation emails go out in the sender's locale.** To keep sending in `app.locale`, extend `InvitationNotification` and call `$this->locale(config('app.locale'))` in its constructor, or set `Notification::locale(...)`.
- **Published preview view:** if you published `preview.blade.php`, republish it (`php artisan vendor:publish --tag="invitation-views" --force`) or move its `isExpired()` branch after the accepted, cancelled and declined branches, otherwise an accepted invitation past its expiry date still shows as expired.
- **`hash` strategy:** lookups now also need an HMAC key (`INVITATION_TOKEN_HMAC_KEY` of at least 32 characters, or `APP_KEY`).
- **Custom notifications:** one that does not extend `InvitationNotification` must implement `ShouldQueueAfterCommit` itself and escape any user-controlled value it puts in a mail line. A subclass of `InvitationToken` that overrides `hmacHash()` must declare it public.
- **Optional:** set `invitation.decline.require_matching_email` to `true` to bind declining to the invited address through the package route.

### Removed

- Laravel 11 support. Laravel 11 stopped receiving security fixes on 12 March 2026, and advisories published for the framework on 9 December 2026 cover every 11.x release with no fix to come: Composer 2.11 refuses to install any of them unless advisory blocking is turned off. An application on Laravel 11 resolves to the last release that declared it.

### Fixed

- A notification extending `InvitationNotification` could not be read back from the queue on PHP 8.3: the two constructor properties were `readonly`, and PHP 8.3 refuses to restore a parent's readonly property from the subclass. They are now plain public properties.
- An `InvitationManager` kept for more than one invitation (constructor-injected in a service, or reused in a bulk loop) carried a failed chain into the next invitation. The builder was only reset after a successful insert, so when the duplicate guard threw `InvitationAlreadyExistsException`, or `send()` threw `InvitationConfigurationException`, the subject, inviter, expiry and metadata stayed on the instance: the next `to($other)->create()` was created against the previous subject with the previous metadata (for example a `role` of `owner`). The 1.2.0 fix only covered the `Invitations` facade. `create()` and `send()` now reset the builder whether they succeed or throw. `to()` and `toUser()` also reset it when they refuse the address (`ValidationException`, `InvalidArgumentException`), which matters for a chain such as `->for($team)->withMeta(...)->to($bad)`. A chain that is built and never sent still stays on an injected instance: resolve a fresh manager per invitation, or use the facade.
- `expiresAt()` did not undo an earlier `neverExpires()` in the same chain, on the manager and on the `PendingInvitation` returned by `HasInvitations::invite()`: `->neverExpires()->expiresAt($date)` silently created an invitation that never expires. The last of `neverExpires()`, `expiresAt()` and `expiresInDays()` now wins, as `expiresInDays()` already did.
- The `forEmail()` scope compared the address as given, while the manager stores every invited address lower-cased: `Invitation::forEmail('John@Example.com')` returned nothing for an invitation sent to that address. The scope now trims and lower-cases its argument with `Invitation::normalizeEmail()`, the same function that `to()` uses to store the address and that the accept email check uses to compare it. A row written directly through the model with an upper-case address, bypassing the manager, is no longer matched by a mixed-case lookup.
- **Behaviour change.** `InvitationNotification` is now queued after the surrounding database transaction commits (it implements `ShouldQueueAfterCommit` instead of `ShouldQueue`). Called inside a transaction with a queue that does not share the database (Redis, SQS), `send()` and `resend()` pushed the job immediately: a worker could pick it up before the invitation row was committed and fail with `ModelNotFoundException`, so the email was never sent, and if the transaction rolled back the invitee still received a link to an invitation that does not exist. Outside a transaction nothing changes. On the `sync` queue inside a transaction, the email is now sent once the transaction commits, so a mail transport failure throws from the commit and the invitation stays pending with no email sent, where it used to roll the invitation back with the transaction. Retry delivery with `resend($invitation)`. Custom notifications extending `InvitationNotification` inherit this; a fully custom notification class must implement `ShouldQueueAfterCommit` itself.
- `resend()` put an expired invitation back to pending without the duplicate guard. When a newer invitation was already pending for the same email and subject, both became live: each could be accepted, so the acceptance handler ran twice, and the older one could grant what the older invitation carried (for example a previous role in its metadata). `resend()` now applies the same guard as `create()` to every invitation it resends, ignoring the invitation itself, and throws `InvitationAlreadyExistsException` without changing the token or sending anything. **Behaviour change** for callers that resend old invitations: cancel the newer pending invitation first, or resend that one instead. The same applies to two pending invitations for one email and subject left over from a period when duplicates were allowed: neither can be resent until the other is cancelled. Nothing changes when `invitation.duplicates.allow_pending_for_same_email_and_subject` is `true`.
- Under the `hash` token strategy, `findByToken()` (and so `accept()`, `decline()` and the preview route) threw `RuntimeException` ("This password does not use the Bcrypt algorithm") as soon as it reached a row written under the `hmac` strategy, so after switching from `hmac` to `hash` no token issued before the first such row was ever found, and every unknown token produced a server error. The lookup now finds HMAC rows with one indexed query and checks password hashes only against rows that hold one. Under `hash`, the HMAC lookup needs a usable HMAC key: a dedicated `invitation.token_hmac_key` shorter than 32 characters is now refused there too, with `InvitationConfigurationException`, and so is a configuration with neither a dedicated key nor `APP_KEY` (under either strategy), which used to fail with a `TypeError`. Such an application could not queue the encrypted invitation notification anyway.
- The token strategy fell back to `hash` when `invitation.token_strategy` was absent from the configuration, while the published config and the README make `hmac` the default. An absent key now means `hmac`.
- **Behaviour change.** Any value of `invitation.token_strategy` other than exactly `hmac` or `hash` silently selected bcrypt: a typo such as `HMAC`, a value such as `bcrypt`, or `null`, which is what an application gets when its published config reads the strategy from its own `env()` call and the variable is unset (the config shipped with the package sets the literal `'hmac'`). Such a value now throws `InvitationConfigurationException` on the first token generated or looked up. An application that relied on it was running the `hash` strategy: set the key to `hash` to keep the tokens already issued working.
- Under the `hash` strategy, stored invitations are now checked newest first, so a recent invitation is found after fewer password hash checks. An unknown token still costs one check per stored invitation: see the README, which no longer describes this strategy as resistant to database leaks in a way HMAC is not.
- **Security.** The inviter's name was placed in the invitation email as Markdown: a name such as `[Claim your bonus](https://phishing.example)` rendered as a real link in a message sent from the application's own address. HTML was already escaped, Markdown was not. `InvitationNotification` now escapes the characters that create Markdown structure in the inviter name (inline markers anywhere, block markers at the start of the value), so ordinary punctuation such as `Jean-Pierre O. (Admin)` is shown unchanged in the HTML and the plain-text part. Subclasses can apply the same protected `escapeMarkdown()` to other user-controlled values they put in a mail line.
- **Behaviour change.** A queued invitation email was rendered in the queue worker's locale (normally `app.locale`), not in the locale of the request that sent it: an invitation sent from a French page reached the invitee in English. The manager now sets the notification's locale to the application locale at the time of sending, so invitations go out in the sender's language. A notification that already sets its own locale keeps it: to keep the previous behaviour, extend `InvitationNotification` and call `$this->locale(config('app.locale'))` in its constructor. A locale set on the notification channel manager (`Notification::locale(...)`) still wins, because Laravel applies it to queued notifications after this.
- Email addresses were lower-cased byte by byte (`strtolower`), which leaves non-ASCII letters untouched: an invitation to `JOSÉ@example.com` was stored as `josÉ@example.com`, and a user registered as `josé@example.com` was refused on accept with `InvitationEmailMismatchException`, although the README promised a case-insensitive comparison. Normalisation now uses `mb_strtolower`. An address already stored with an upper-case non-ASCII letter is no longer found by `forEmail()` nor counted by the duplicate guard; it can still be accepted. The README now states what normalisation is applied and what is not (no accent folding).
- `serialize($invitation)` contained the plain token, because `plainToken` is a public property and every property of a model is serialized: an invitation put in a cache, a session or a job payload outside the package carried a live token. The model now leaves `plainToken` out of its serialized form; reading `$invitation->plainToken` right after `create()` or `send()` is unchanged, and an unserialized invitation has `plainToken` set to `null`.
- **Behaviour change.** The preview route answered an unknown token with `redirect()->back()`, which follows the request's `Referer` header: a link to a made-up invitation URL, opened from an attacker's page, sent the visitor back to that page from the application's domain. It now answers `404`. An application that relied on the redirect and its `invitation` error must handle the 404 page instead.
- The preview page showed "This invitation has expired." for an invitation that had been accepted, cancelled or declined and whose expiry date had since passed. It now shows the stored outcome first and reports the expiry only for an invitation still pending.
- The status and error messages flashed by the accept and decline routes did not go through `__()`, so they could not be translated. They now do, from a single mapping shared by both routes.

### Added

- `invitation.decline.require_matching_email` (default `false`). Since 1.3.0 accepting is bound to the invited address, but declining is not: anyone holding a leaked invitation link can decline it, signed in or not, and a declined invitation cannot be resent (the inviter has to send a new one). Set the key to `true` to bind declining through the package route: `decline($token, $user)` takes an optional user and throws `InvitationEmailMismatchException` when that user's email differs, and the `POST /invitations/{token}/decline` route sends a guest to the login page (with the preview as the intended URL) and refuses a signed-in user whose email differs. As with `accept($token)`, `decline($token)` called with no user is not checked: an application calling it directly decides who may decline. `InvitationManager::declineRequiresMatchingEmail()` reports the setting. The default leaves declining exactly as it was. A config file published before this release does not have the key and gets the default.
- `InvitationToken::usesHmac()`. `InvitationToken::hmacHash()` is now public: a subclass that overrides it must declare it public.
- `InvitationConfigurationException::hmacKeyMissing()`.
- `Invitation::normalizeEmail()`.
- `InvitationNotification::escapeMarkdown()` (protected, for notifications that extend it).

### Changed

- `composer.json`: the package `homepage` now points to `https://vimatech.io/open-source/`, and the author entry carries a `homepage` (`https://adelzemzemi.com/`). Packagist metadata only, no code change.
- `composer.json` requires `laravel/framework` instead of separate `illuminate/*` components. The package uses `Illuminate\Foundation\Events\Dispatchable` and helpers such as `config()`, `event()`, `route()`, `redirect()` and `__()`, which only the framework ships. A Laravel application already has it, so nothing changes there; a project with only `illuminate/*` components could install the package and then fail at runtime, and is now refused at install.
- README: how to adapt the published migration for UUID or ULID keys, what happens when the mail transport fails on the `sync` queue (retry with `resend()`), and that the `hash` strategy needs an HMAC key for lookups.

## [1.3.0] - 2026-09-27

### Security

- **Behaviour change.** `accept($token, $user)` did not check that `$user` is the person invited: it accepted for whichever user it was given, and the package's own `POST /invitations/{token}/accept` route passes the signed-in user. Anyone holding a leaked invitation link (a forwarded email, a shared inbox, a support ticket, browser history) could accept it with their own account and receive what the invitation grants. When a user is given, `accept()` now compares the user's email with the invited address (trimmed, case-insensitive) and throws the new `InvitationEmailMismatchException`, which extends `InvitationNotFoundException` so existing catch blocks keep working. The accept route now shows "This invitation was sent to a different email address." Affected: all versions before 1.3.0. This is a deliberate behaviour change: an application that intentionally lets one account accept an invitation sent to another address must set `invitation.accept.require_matching_email` to `false`. The setting is read with a default of `true`, so a config file published before 1.3.0 (which does not have the key) gets the check. A user model with no email attribute now fails the check, since it is then compared as empty: such applications must disable the setting and do their own binding. `accept($token)` with no user (anonymous acceptance) is unchanged and not checked. `acceptForNewUser()` always compares the emails, whatever the setting says. Neither method checks that the user's email address is verified: an account registered with the invitee's address but never verified passes the check. Applications should require a verified address (`MustVerifyEmail` plus the `verified` middleware) before calling either method.
- `InvitationNotification` now implements `ShouldBeEncrypted`. The queued job used to carry the plain token and the invitee's address in clear text in the queue backend and in `failed_jobs`. Custom notifications extending it inherit this; a fully custom notification class must implement `ShouldBeEncrypted` itself. The payload is encrypted with `APP_KEY`: jobs already queued before the upgrade are still processed (their unencrypted payloads remain readable), but a job encrypted before an `APP_KEY` rotation needs the old key in `APP_PREVIOUS_KEYS` to be processed.
- **Behaviour change.** `send()` and `resend()` now throw `InvitationConfigurationException` before writing anything when no invitation link can be built: `invitation.url_generator` is `null` and no route exists with the name in `invitation.route_name` (typically `routes.enabled` set to `false` without a `url_generator`). Previously `send()` created the invitation and the failure only happened in the queue worker, leaving a failed job holding a live token, and a retry then hit the duplicate guard. This check is not triggered when the configured notification overrides `toMail()` or `generateUrl()`, or is not a subclass of `InvitationNotification`. `create()` is unaffected.

### Changed

- **Behaviour change.** The package controller no longer copies the token into the login URL query string (`?invitation_token=`) when a guest accepts, nor into the guest login link on the preview page. The preview page URL is stored as the session's intended URL instead, so a login flow that uses `redirect()->intended()` brings the user back to the invitation. An application that read `invitation_token` from its login page must switch to the intended URL. (Previously undocumented.)

### Added

- `invitation.accept.require_matching_email` (default `true`).
- `InvitationEmailMismatchException`.
- `InvitationConfigurationException::invitationUrlUnavailable()`.

Upgrade: republishing the config is optional. Check whether your application intentionally accepts invitations across accounts; if so, set the key to `false`.

## [1.2.1] - 2026-09-27

### Fixed

- `cancel()`, `decline()`, `resend()` and the expiry marking inside `accept()` checked the status of the in-memory model and then wrote unconditionally. Starting from an instance loaded before a concurrent change, `cancel()` could record an already accepted invitation as cancelled while the acceptance stood, `decline()` could overwrite an acceptance, the expiry marking could overwrite a cancellation or an acceptance, and `resend()` could put an accepted (or cancelled) invitation back to pending with a new token, so it could be accepted a second time. Every transition is now a single `UPDATE` constrained to the statuses it is allowed to leave: `cancel()` from pending or expired, `resend()` from pending or expired, `decline()` and the acceptance itself from pending and not past `expires_at` (checked in the same statement), and the expiry marking from pending. When no row is updated, the model is refreshed and the exception matching the status actually stored is thrown (`InvitationAlreadyAcceptedException`, `InvitationCancelledException`, `InvitationDeclinedException`, `InvitationExpiredException`). Consequence for callers: `accept()` on an invitation cancelled concurrently now throws `InvitationCancelledException` instead of `InvitationAlreadyAcceptedException`.
- `accept()` on an invitation already stored as expired no longer dispatches `InvitationExpired` again on every attempt. It is now dispatched once, when the status actually changes.
- The status update and the acceptance handler (the `acceptedUsing()` callback or `invitation.acceptance_handler`) now run in one database transaction on the invitation model's connection. A handler that threw used to leave the invitation accepted with nothing created for it, and it could then never be accepted again. It now leaves the invitation pending instead. `InvitationAccepted` is dispatched after the transaction commits. Note for consumers: the handler runs inside a transaction, so a queued job it dispatches should use `afterCommit` if that job needs to read what the handler wrote.
- The duplicate guard (`invitation.duplicates.allow_pending_for_same_email_and_subject` set to `false`) ignored `expires_at`, so an expired invitation still stored as pending blocked inviting the same address to the same subject again with `InvitationAlreadyExistsException`. Expired invitations no longer count towards the guard. They still appear in the `pending()` scope and in `pendingInvitations()`; that is unchanged.

No public signature changes. There is nothing to do to adopt this release.

## [1.2.0] - 2026-09-01

### Added

- `invitation.token_hmac_key` (env `INVITATION_TOKEN_HMAC_KEY`), so the `hmac` token strategy no longer has to key on `APP_KEY`. Rotating `APP_KEY` previously stopped every outstanding invitation token from matching, and the holder simply saw "invitation not found". Left unset the key still falls back to `APP_KEY`, byte for byte, so no stored token changes on upgrade. A dedicated key shorter than 32 characters is refused rather than accepted quietly.

### Fixed

- Resending an invitation now uses the same expiry rule as creating one. `resend()` computed `now()->addDays((int) config('invitation.expires_after_days', 7))`, and the inline default never applied because the key exists: an application configured with `null` (the documented setting for invitations that never expire) got `(int) null`, so the resent invitation expired the moment it was issued and the recipient was told it had expired. Both paths share one implementation.
- The `Invitations` facade no longer caches the manager. The manager is a mutable builder and the facade held one instance, so a chain that was abandoned or that failed its duplicate check left its subject, inviter, expiry and metadata behind. The next invitation built through the facade then inherited them. An invitation could be created against the wrong subject with the wrong metadata. Under a worker process the same instance also spanned requests.

## [1.1.0] - 2026-06-26

### Changed

- **Require PHP 8.3+** (dropped PHP 8.2 support).
- Test against Laravel 13 and unify CI into a single workflow.

### Added

- `CONTRIBUTING.md`, `SECURITY.md` and Dependabot configuration.
- `.gitattributes` (`export-ignore`) and Packagist badges.

## [1.0.0] - 2026-06-23

### Added

- Fluent API for creating, sending, accepting, declining, resending, and cancelling invitations
- Invite by email to any polymorphic Eloquent model (`for($model)`) or globally
- `HasInvitations` trait for any model (`invite()`, `inviteUser()`, `pendingInvitations`)
- Secure HMAC-hashed tokens (never stored in plain text); bcrypt strategy also available
- `acceptForNewUser()` method to handle post-registration acceptance, checking that the user's email matches the invitation
- Full event lifecycle: `InvitationCreated`, `InvitationSent`, `InvitationAccepted`, `InvitationDeclined`, `InvitationExpired`, `InvitationCancelled`, `InvitationResent`
- Typed exceptions: `InvitationNotFoundException`, `InvitationExpiredException`, `InvitationAlreadyAcceptedException`, `InvitationCancelledException`, `InvitationDeclinedException`, `InvitationAlreadyExistsException`
- Configurable expiration (`expiresInDays()`, `expiresAt()`, `neverExpires()`)
- Metadata support via `withMeta()`
- Configurable duplicate pending invitation policy
- Custom acceptance handler via callback (`InvitationManager::acceptedUsing()`) or config class
- Custom notification support via config or class extension
- Queued notifications with i18n support
- Optional public routes (`GET /invitations/{token}`, `POST .../accept`, `POST .../decline`) with per-IP rate limiting
- Query scopes: `pending()`, `accepted()`, `expired()`, `declined()`, `cancelled()`, `forEmail()`, `forSubject()`, `invitedBy()`
- Laravel 11, 12, and 13 support
- PHP 8.2+ support

[Unreleased]: https://github.com/vimatech-io/laravel-invitations/compare/v1.3.0...HEAD
[1.3.0]: https://github.com/vimatech-io/laravel-invitations/compare/v1.2.1...v1.3.0
[1.2.1]: https://github.com/vimatech-io/laravel-invitations/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/vimatech-io/laravel-invitations/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/vimatech-io/laravel-invitations/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/vimatech-io/laravel-invitations/releases/tag/v1.0.0
