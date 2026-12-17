<?php

use Vimatech\Invitation\Models\Invitation;
use Vimatech\Invitation\Notifications\InvitationNotification;

return [
    /*
    |--------------------------------------------------------------------------
    | Table Name
    |--------------------------------------------------------------------------
    */
    'table' => 'invitations',

    /*
    |--------------------------------------------------------------------------
    | Invitation Model
    |--------------------------------------------------------------------------
    */
    'model' => Invitation::class,

    /*
    |--------------------------------------------------------------------------
    | Token Expiration
    |--------------------------------------------------------------------------
    | Number of days before an invitation expires.
    | Set to null for invitations that never expire.
    */
    'expires_after_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Notification Class
    |--------------------------------------------------------------------------
    */
    'notification' => InvitationNotification::class,

    /*
    |--------------------------------------------------------------------------
    | Acceptance Handler
    |--------------------------------------------------------------------------
    | A class implementing AcceptsInvitations contract.
    | Set to null to use default behavior.
    */
    'acceptance_handler' => null,

    /*
    |--------------------------------------------------------------------------
    | Acceptance
    |--------------------------------------------------------------------------
    | accept() refuses a user whose email differs from the invited address and
    | throws InvitationEmailMismatchException. Set to false only if a user may
    | knowingly accept an invitation addressed to someone else.
    | acceptForNewUser() always compares the emails, whatever this says.
    | Neither method checks that the user's email is verified.
    */
    'accept' => [
        'require_matching_email' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Declining
    |--------------------------------------------------------------------------
    | Off by default: anyone holding the link can decline, signed in or not.
    | Set to true and decline($token, $user) throws
    | InvitationEmailMismatchException when the user's email differs from the
    | invited address, and the decline route sends a guest to the login page.
    | decline($token) with no user is never checked, as with accept(): an
    | application calling it itself decides who may decline.
    */
    'decline' => [
        'require_matching_email' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    */
    'routes' => [
        'enabled' => true,
        'prefix' => 'invitations',
        'middleware' => ['web'],
        'throttle' => 'throttle:30,1', // Per-IP rate limit (requests,minutes). Set to null to disable.
    ],

    /*
    |--------------------------------------------------------------------------
    | Route Name for URL Generation
    |--------------------------------------------------------------------------
    */
    'route_name' => 'invitations.preview',

    /*
    |--------------------------------------------------------------------------
    | Route Names
    |--------------------------------------------------------------------------
    | Named routes used in the preview view for form actions.
    */
    'route_names' => [
        'preview' => 'invitations.preview',
        'accept' => 'invitations.accept',
        'decline' => 'invitations.decline',
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom URL Generator
    |--------------------------------------------------------------------------
    | A callable or class that generates the invitation URL.
    | Receives the plain token as argument.
    | Set to null to use default route-based URL.
    */
    'url_generator' => null,

    /*
    |--------------------------------------------------------------------------
    | Duplicate Invitation Policy
    |--------------------------------------------------------------------------
    */
    'duplicates' => [
        'allow_pending_for_same_email_and_subject' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Token Hashing Strategy
    |--------------------------------------------------------------------------
    | Supported: "hmac" (recommended, keyed by token_hmac_key below) and "hash"
    | (Hash::make, bcrypt by default). Any other value is refused. "hmac" finds a token with one indexed
    | query. "hash" runs one password hash check per stored invitation, whatever
    | its status, for every token looked up, including every unknown token sent
    | to the public preview route. Switching from "hash" to "hmac" makes tokens
    | already issued under "hash" unusable.
    */
    'token_strategy' => 'hmac',

    /*
    |--------------------------------------------------------------------------
    | Token HMAC Key
    |--------------------------------------------------------------------------
    | The key used by the "hmac" strategy. At least 32 characters.
    |
    | Left unset, token hashes are derived from APP_KEY. That works, but it ties
    | every pending invitation to it: rotating APP_KEY stops every outstanding
    | token from matching, and holders see "invitation not found". Setting a
    | dedicated key here decouples the two.
    |
    | To adopt one without invalidating tokens already sent, set it to your
    | current APP_KEY value first, which yields identical hashes. Rotate the two
    | independently once the outstanding invitations have expired.
    */
    'token_hmac_key' => env('INVITATION_TOKEN_HMAC_KEY'),
];
