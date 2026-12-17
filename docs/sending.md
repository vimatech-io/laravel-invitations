# Sending invitations

How to create and send an invitation, set its options and use the `HasInvitations` trait.

The **subject** is the model people are invited to (a project, a team, a workspace). You set it with `->for($model)`. An invitation without a subject is a global invitation.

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

## The HasInvitations trait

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

## Next

See [Delivery and duplicates](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/delivery-and-duplicates.md) for what happens when the email fails, and [Responding to invitations](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/responding.md) for accept, decline, cancel and resend.
