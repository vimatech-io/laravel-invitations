<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Vimatech\Invitation\Enums\InvitationStatus;
use Vimatech\Invitation\Exceptions\InvitationEmailMismatchException;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Models\Invitation;
use Vimatech\Invitation\Tests\Fixtures\Project;
use Vimatech\Invitation\Tests\Fixtures\User;

beforeEach(function () {
    Notification::fake();
    $this->project = Project::create(['name' => 'Acme']);
    $this->invitation = app(InvitationManager::class)->to('invitee@example.com')->for($this->project)->create();
});

it('lets the inviter invite the same address again after a decline', function () {
    app(InvitationManager::class)->decline($this->invitation->plainToken);

    $again = app(InvitationManager::class)->to('invitee@example.com')->for($this->project)->create();

    expect($again->isPending())->toBeTrue();
});

it('still lets anyone holding the link decline by default', function () {
    $this->post(route('invitations.decline', ['token' => $this->invitation->plainToken]))
        ->assertSessionHas('status', 'Invitation declined.');

    expect($this->invitation->fresh()->status)->toBe(InvitationStatus::Declined);
});

describe('when declining requires the invited user', function () {
    beforeEach(function () {
        config()->set('invitation.decline.require_matching_email', true);
    });

    it('refuses a decline without a user', function () {
        expect(fn () => app(InvitationManager::class)->decline($this->invitation->plainToken))
            ->toThrow(InvitationEmailMismatchException::class);

        expect($this->invitation->fresh()->isPending())->toBeTrue();
    });

    it('refuses a decline by another user', function () {
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com']);

        expect(fn () => app(InvitationManager::class)->decline($this->invitation->plainToken, $other))
            ->toThrow(InvitationEmailMismatchException::class);

        expect($this->invitation->fresh()->isPending())->toBeTrue();
    });

    it('lets the invited user decline', function () {
        $invitee = User::create(['name' => 'Invitee', 'email' => 'Invitee@Example.com']);

        expect(app(InvitationManager::class)->decline($this->invitation->plainToken, $invitee)->isDeclined())->toBeTrue();
    });

    it('sends a guest to the login page instead of declining', function () {
        Route::get('/login', fn () => 'login')->name('login');

        $this->post(route('invitations.decline', ['token' => $this->invitation->plainToken]))
            ->assertRedirect(route('login'));

        expect($this->invitation->fresh()->isPending())->toBeTrue();
    });

    it('refuses a decline by another signed-in user through the route', function () {
        $other = User::create(['name' => 'Other', 'email' => 'other@example.com']);

        $this->actingAs($other)
            ->post(route('invitations.decline', ['token' => $this->invitation->plainToken]))
            ->assertSessionHasErrors('invitation');

        expect(Invitation::query()->findOrFail($this->invitation->id)->isPending())->toBeTrue();
    });

    it('lets the invited user decline through the route', function () {
        $invitee = User::create(['name' => 'Invitee', 'email' => 'invitee@example.com']);

        $this->actingAs($invitee)
            ->post(route('invitations.decline', ['token' => $this->invitation->plainToken]))
            ->assertSessionHas('status', 'Invitation declined.');
    });
});
