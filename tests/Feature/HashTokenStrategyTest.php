<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Vimatech\Invitation\Exceptions\InvitationNotFoundException;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Support\InvitationToken;

beforeEach(function () {
    Notification::fake();
});

it('finds an invitation by token under the hash strategy', function () {
    config()->set('invitation.token_strategy', 'hash');
    app(InvitationManager::class)->to('other@example.com')->create();
    $invitation = app(InvitationManager::class)->to('invitee@example.com')->create();

    expect(app(InvitationManager::class)->findByToken($invitation->plainToken)->id)->toBe($invitation->id);
});

it('still finds both kinds of token after switching from hmac to hash', function () {
    $issuedUnderHmac = app(InvitationManager::class)->to('first@example.com')->create();
    config()->set('invitation.token_strategy', 'hash');
    $issuedUnderHash = app(InvitationManager::class)->to('second@example.com')->create();

    expect(app(InvitationManager::class)->findByToken($issuedUnderHash->plainToken)->id)->toBe($issuedUnderHash->id)
        ->and(app(InvitationManager::class)->findByToken($issuedUnderHmac->plainToken)->id)->toBe($issuedUnderHmac->id);
});

it('reports an unknown token as not found when hmac and hash rows are mixed', function () {
    app(InvitationManager::class)->to('first@example.com')->create();
    config()->set('invitation.token_strategy', 'hash');
    app(InvitationManager::class)->to('second@example.com')->create();

    expect(fn () => app(InvitationManager::class)->findByToken(str_repeat('a', 64)))
        ->toThrow(InvitationNotFoundException::class);
});

it('uses the hmac strategy when the setting is missing, as the published config does', function () {
    config()->set('invitation', Arr::except(config('invitation'), 'token_strategy'));

    [$plain, $hashed] = InvitationToken::generate();

    expect($hashed)->toMatch('/^[0-9a-f]{64}$/')
        ->and(InvitationToken::verify($plain, $hashed))->toBeTrue();

    $invitation = app(InvitationManager::class)->to('invitee@example.com')->create();
    expect(app(InvitationManager::class)->findByToken($invitation->plainToken)->id)->toBe($invitation->id);
});
