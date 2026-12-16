<?php

declare(strict_types=1);

use Illuminate\Hashing\BcryptHasher;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Vimatech\Invitation\Exceptions\InvitationConfigurationException;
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

it('refuses a token strategy it does not know', function (mixed $strategy) {
    config()->set('invitation.token_strategy', $strategy);

    expect(fn () => InvitationToken::generate())
        ->toThrow(InvitationConfigurationException::class, 'token_strategy');
})->with(['HMAC', 'bcrypt', null]);

it('refuses an unknown token strategy even for a token it could find', function () {
    $invitation = app(InvitationManager::class)->to('invitee@example.com')->create();
    config()->set('invitation.token_strategy', 'HMAC');

    expect(fn () => app(InvitationManager::class)->findByToken($invitation->plainToken))
        ->toThrow(InvitationConfigurationException::class, 'token_strategy');
});

it('finds the newest invitation after one password check under the hash strategy', function () {
    config()->set('invitation.token_strategy', 'hash');
    foreach (range(1, 3) as $i) {
        app(InvitationManager::class)->to("older{$i}@example.com")->create();
    }
    $newest = app(InvitationManager::class)->to('newest@example.com')->create();

    $hasher = new CountingBcryptHasher;
    Hash::swap($hasher);

    expect(app(InvitationManager::class)->findByToken($newest->plainToken)->id)->toBe($newest->id)
        ->and($hasher->checks)->toBe(1);
});

it('refuses a dedicated HMAC key shorter than 32 characters under the hash strategy', function () {
    config()->set('invitation.token_strategy', 'hash');
    $invitation = app(InvitationManager::class)->to('invitee@example.com')->create();
    config()->set('invitation.token_hmac_key', 'too-short');

    expect(fn () => app(InvitationManager::class)->findByToken($invitation->plainToken))
        ->toThrow(InvitationConfigurationException::class, 'at least 32');
});

it('refuses with a configuration error when there is no HMAC key at all', function () {
    config()->set('invitation.token_strategy', 'hash');
    $invitation = app(InvitationManager::class)->to('invitee@example.com')->create();
    config()->set('invitation.token_hmac_key', null);
    config()->set('app.key', null);

    expect(fn () => app(InvitationManager::class)->findByToken($invitation->plainToken))
        ->toThrow(InvitationConfigurationException::class);
});

class CountingBcryptHasher extends BcryptHasher
{
    public int $checks = 0;

    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
    {
        $this->checks++;

        return parent::check($value, $hashedValue, $options);
    }
}
