<?php

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Tests\Fixtures\User;

beforeEach(function () {
    Notification::fake();
});

it('shows the invitation preview page with valid token', function () {
    $invitation = app(InvitationManager::class)
        ->to('john@example.com')
        ->create();

    $response = $this->get(route('invitations.preview', ['token' => $invitation->plainToken]));

    $response->assertStatus(200);
    $response->assertViewIs('invitation::preview');
    $response->assertViewHas('invitation');
});

it('answers a preview with an invalid token with a 404', function () {
    $token = Str::random(64);

    $this->get(route('invitations.preview', ['token' => $token]))->assertNotFound();
});

it('redirects to login when accepting without auth', function () {
    Route::get('/login', fn () => 'login')->name('login');

    $invitation = app(InvitationManager::class)
        ->to('john@example.com')
        ->create();

    $response = $this->post(route('invitations.accept', ['token' => $invitation->plainToken]));

    $response->assertRedirect();
});

it('shows error for invalid token when accepting', function () {
    $user = User::create(['name' => 'John', 'email' => 'john@example.com']);

    $token = Str::random(64);

    $response = $this->actingAs($user)
        ->post(route('invitations.accept', ['token' => $token]));

    $response->assertSessionHasErrors('invitation');
});

it('can decline an invitation via route', function () {
    $invitation = app(InvitationManager::class)
        ->to('john@example.com')
        ->create();

    $response = $this->post(route('invitations.decline', ['token' => $invitation->plainToken]));

    $response->assertRedirect();
    $response->assertSessionHas('status', 'Invitation declined.');
});

it('shows error when declining with invalid token', function () {
    $token = Str::random(64);

    $response = $this->post(route('invitations.decline', ['token' => $token]));

    $response->assertSessionHasErrors('invitation');
});

it('translates the messages it flashes', function () {
    app('translator')->addJsonPath(__DIR__.'/../Fixtures/lang');
    app()->setLocale('fr');
    $invitation = app(InvitationManager::class)->to('john@example.com')->create();

    $this->post(route('invitations.decline', ['token' => $invitation->plainToken]))
        ->assertSessionHas('status', 'Invitation refusée.');
});

it('translates the error it flashes for a refused transition', function () {
    app('translator')->addJsonPath(__DIR__.'/../Fixtures/lang');
    app()->setLocale('fr');
    $invitation = app(InvitationManager::class)->to('john@example.com')->create();
    app(InvitationManager::class)->decline($invitation->plainToken);

    $this->post(route('invitations.decline', ['token' => $invitation->plainToken]))
        ->assertSessionHasErrors(['invitation' => 'Cette invitation a déjà été refusée.']);
});
