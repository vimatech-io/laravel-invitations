# Acceptance handler

How to run your own logic when an invitation is accepted.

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
