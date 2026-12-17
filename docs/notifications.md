# Notifications

How to customise the invitation email, its language and its translations.

The default notification implements `ShouldBeEncrypted`. Its queued job is encrypted with `APP_KEY`, so the queue backend and `failed_jobs` never hold the plain token or the invitee's address.

## Extend the default notification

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

## Locale

The manager sets the notification's locale to the application locale at send time. A queued email is rendered in the sender's language. A locale set with `Notification::locale(...)` still wins. A notification that sets its own locale keeps it, which is also how you send every invitation in one language:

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

## Write your own notification

Point `notification` in the config at your class. It receives the `Invitation` model and the plain token in its constructor.

A class that does not extend `InvitationNotification` inherits neither `ShouldBeEncrypted` nor `ShouldQueueAfterCommit`. Implement them yourself if you want the payload encrypted and held until commit. You also have to escape user-controlled values yourself.

## Translations

Notification strings, the preview page and the messages flashed by the accept and decline routes all use `__()`. To translate them, add a JSON file such as `lang/fr.json`:

```json
{
    "You have been invited": "Vous avez été invité",
    "View Invitation": "Voir l'invitation",
    "This invitation will expire on :date.": "Cette invitation expirera le :date.",
    "Invited by: :name": "Invité par : :name"
}
```

To change the preview page, publish the views with `php artisan vendor:publish --tag="invitation-views"`.
