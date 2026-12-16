<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Vimatech\Invitation\Exceptions\InvitationAlreadyExistsException;
use Vimatech\Invitation\Exceptions\InvitationConfigurationException;
use Vimatech\Invitation\Facades\Invitations;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Tests\Fixtures\Project;

beforeEach(function () {
    Notification::fake();
});

it('does not carry a failed invitation subject into the next one', function () {
    $project = Project::create(['name' => 'Acme']);

    Invitations::to('first@example.com')->for($project)->create();

    try {
        Invitations::to('first@example.com')->for($project)->withMeta(['role' => 'owner'])->create();
    } catch (InvitationAlreadyExistsException) {
        // the duplicate guard throws before the builder is reset
    }

    $second = Invitations::to('second@example.com')->create();

    expect($second->subject_id)->toBeNull()
        ->and($second->subject_type)->toBeNull()
        ->and($second->meta)->toBeNull();
});

it('does not carry an abandoned chain into a later invitation', function () {
    $project = Project::create(['name' => 'Acme']);

    Invitations::to('abandoned@example.com')->for($project)->withMeta(['role' => 'admin']);

    $next = Invitations::to('next@example.com')->create();

    expect($next->subject_id)->toBeNull()
        ->and($next->meta)->toBeNull();
});

it('does not carry a failed invitation into the next one on an injected manager', function () {
    $project = Project::create(['name' => 'Acme']);
    $manager = app(InvitationManager::class);

    $manager->to('first@example.com')->for($project)->create();

    try {
        $manager->to('first@example.com')->for($project)->withMeta(['role' => 'owner'])->neverExpires()->create();
    } catch (InvitationAlreadyExistsException) {
    }

    $second = $manager->to('second@example.com')->create();

    expect($second->subject_id)->toBeNull()
        ->and($second->subject_type)->toBeNull()
        ->and($second->meta)->toBeNull()
        ->and($second->expires_at)->not->toBeNull();
});

it('does not carry a send refused for configuration into the next invitation', function () {
    $project = Project::create(['name' => 'Acme']);
    $manager = app(InvitationManager::class);
    config()->set('invitation.route_name', 'route.that.does.not.exist');

    expect(fn () => $manager->to('first@example.com')->for($project)->withMeta(['role' => 'owner'])->send())
        ->toThrow(InvitationConfigurationException::class);

    $second = $manager->to('second@example.com')->create();

    expect($second->subject_id)->toBeNull()
        ->and($second->meta)->toBeNull();
});

it('does not carry a chain whose email was refused into the next invitation on an injected manager', function () {
    $project = Project::create(['name' => 'Acme']);
    $manager = app(InvitationManager::class);

    expect(fn () => $manager->for($project)->withMeta(['role' => 'owner'])->to('not-an-email'))
        ->toThrow(ValidationException::class);

    $next = $manager->to('next@example.com')->create();

    expect($next->subject_id)->toBeNull()
        ->and($next->meta)->toBeNull();
});
