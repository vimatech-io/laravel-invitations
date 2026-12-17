# Configuration

Every option in `config/invitation.php`.

Publish the file with `php artisan vendor:publish --tag="invitation-config"`.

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

See [Public routes](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/routes.md), [Token security](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/token-security.md), [Delivery and duplicates](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/delivery-and-duplicates.md), [Notifications](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/notifications.md) and [Acceptance handler](https://github.com/vimatech-io/laravel-invitations/blob/main/docs/acceptance-handler.md) for what each option does.
