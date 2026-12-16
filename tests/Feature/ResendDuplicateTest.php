<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Vimatech\Invitation\Enums\InvitationStatus;
use Vimatech\Invitation\Exceptions\InvitationAlreadyAcceptedException;
use Vimatech\Invitation\Exceptions\InvitationAlreadyExistsException;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Models\Invitation;
use Vimatech\Invitation\Tests\Fixtures\Project;

beforeEach(function () {
    Notification::fake();
    $this->project = Project::create(['name' => 'Acme']);
    $this->expired = app(InvitationManager::class)->to('a@example.com')->for($this->project)
        ->expiresAt(now()->subDay())->create();
    $this->expired->update(['status' => InvitationStatus::Expired]);
    $this->live = app(InvitationManager::class)->to('a@example.com')->for($this->project)->create();
});

it('refuses to revive an expired invitation when a newer one is pending for the same email and subject', function () {
    $hashBefore = $this->expired->token_hash;

    expect(fn () => app(InvitationManager::class)->resend($this->expired))
        ->toThrow(InvitationAlreadyExistsException::class);

    expect(Invitation::query()->findOrFail($this->expired->id))
        ->status->toBe(InvitationStatus::Expired)
        ->token_hash->toBe($hashBefore);
    Notification::assertNothingSent();
});

it('refuses to revive an invitation stored as pending but past its expiry', function () {
    $this->expired->update(['status' => InvitationStatus::Pending]);

    expect(fn () => app(InvitationManager::class)->resend($this->expired))
        ->toThrow(InvitationAlreadyExistsException::class);
});

it('still resends the live invitation', function () {
    expect(app(InvitationManager::class)->resend($this->live)->isPending())->toBeTrue();
});

it('revives the expired invitation once the newer one is no longer pending', function () {
    app(InvitationManager::class)->cancel($this->live);

    expect(app(InvitationManager::class)->resend($this->expired)->isPending())->toBeTrue();
});

it('revives the expired invitation when duplicates are allowed', function () {
    config()->set('invitation.duplicates.allow_pending_for_same_email_and_subject', true);

    expect(app(InvitationManager::class)->resend($this->expired)->isPending())->toBeTrue();
});

it('reports an accepted invitation as accepted even when another one is pending', function () {
    $this->expired->update(['status' => InvitationStatus::Accepted, 'accepted_at' => now()]);

    expect(fn () => app(InvitationManager::class)->resend($this->expired))
        ->toThrow(InvitationAlreadyAcceptedException::class);
});
