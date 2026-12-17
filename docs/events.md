# Events

Which events the package dispatches and when.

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
