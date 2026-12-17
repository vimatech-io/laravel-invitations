# Delivery and duplicates

What happens when an email fails to send, and how the package stops two invitations for the same address.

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
