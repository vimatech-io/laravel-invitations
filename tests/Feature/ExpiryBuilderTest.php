<?php

declare(strict_types=1);

use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Tests\Fixtures\Project;

it('applies an expiry date set after neverExpires on the manager', function () {
    $invitation = app(InvitationManager::class)
        ->to('a@example.com')
        ->neverExpires()
        ->expiresAt(now()->addDay())
        ->create();

    expect($invitation->expires_at)->not->toBeNull();
});

it('applies an expiry date set after neverExpires on a pending invitation', function () {
    $project = Project::create(['name' => 'Acme']);

    $invitation = $project->invite('a@example.com')
        ->neverExpires()
        ->expiresAt(now()->addDay())
        ->create();

    expect($invitation->expires_at)->not->toBeNull();
});
