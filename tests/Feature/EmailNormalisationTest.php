<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Models\Invitation;
use Vimatech\Invitation\Tests\Fixtures\User;

beforeEach(function () {
    Notification::fake();
});

it('lower-cases non-ASCII letters when storing the address', function () {
    expect(app(InvitationManager::class)->to('JOSÉ@example.com')->create()->email)->toBe('josé@example.com');
});

it('accepts for a user whose address differs only by the case of a non-ASCII letter', function () {
    $invitation = app(InvitationManager::class)->to('JOSÉ@example.com')->create();
    $user = User::create(['name' => 'José', 'email' => 'josé@example.com']);

    expect(app(InvitationManager::class)->accept($invitation->plainToken, $user)->isAccepted())->toBeTrue();
});

it('does not fold accents', function () {
    expect(Invitation::normalizeEmail('José@Example.com'))->toBe('josé@example.com')
        ->and(Invitation::normalizeEmail('José@Example.com'))->not->toBe('jose@example.com');
});
