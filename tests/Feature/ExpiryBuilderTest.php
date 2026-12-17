<?php

declare(strict_types=1);

use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Tests\Fixtures\Project;

it('applies an expiry date set after neverExpires on the manager', function () {
    $date = now()->addDay()->startOfSecond();

    $invitation = app(InvitationManager::class)
        ->to('a@example.com')
        ->neverExpires()
        ->expiresAt($date)
        ->create();

    expect($invitation->fresh()->expires_at->equalTo($date))->toBeTrue();
});

it('applies an expiry date set after neverExpires on a pending invitation', function () {
    $date = now()->addDay()->startOfSecond();
    $project = Project::create(['name' => 'Acme']);

    $invitation = $project->invite('a@example.com')
        ->neverExpires()
        ->expiresAt($date)
        ->create();

    expect($invitation->fresh()->expires_at->equalTo($date))->toBeTrue();
});
