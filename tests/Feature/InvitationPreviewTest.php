<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Tests\Fixtures\User;

beforeEach(function () {
    Notification::fake();
});

it('shows an accepted invitation as accepted after its expiry date', function () {
    $user = User::create(['name' => 'A', 'email' => 'a@example.com']);
    $invitation = app(InvitationManager::class)->to('a@example.com')->create();
    app(InvitationManager::class)->accept($invitation->plainToken, $user);

    $this->travel(8)->days();

    $this->get(route('invitations.preview', ['token' => $invitation->plainToken]))
        ->assertOk()
        ->assertSee('already been accepted')
        ->assertDontSee('has expired');
});

it('answers an unknown token with a 404 instead of following the Referer', function () {
    $this->withHeader('Referer', 'https://evil.example/x')
        ->get(route('invitations.preview', ['token' => str_repeat('a', 64)]))
        ->assertNotFound();
});
