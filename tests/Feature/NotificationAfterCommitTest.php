<?php

declare(strict_types=1);

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vimatech\Invitation\Enums\InvitationStatus;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Models\Invitation;

beforeEach(function () {
    config()->set('queue.default', 'sync');
    config()->set('mail.default', 'array');

    $this->sent = 0;
    Event::listen(NotificationSent::class, fn () => $this->sent++);
});

it('sends the invitation only once the surrounding transaction commits', function () {
    DB::transaction(function () {
        app(InvitationManager::class)->to('invitee@example.com')->send();

        expect($this->sent)->toBe(0);
    });

    expect($this->sent)->toBe(1);
});

it('does not send the invitation when the surrounding transaction rolls back', function () {
    try {
        DB::transaction(function () {
            app(InvitationManager::class)->to('invitee@example.com')->send();

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect($this->sent)->toBe(0);
});

it('sends the invitation at once outside a transaction', function () {
    app(InvitationManager::class)->to('invitee@example.com')->send();

    expect($this->sent)->toBe(1);
});

it('keeps the committed invitation when the mail fails after commit on the sync queue', function () {
    Event::listen(MessageSending::class, fn () => throw new RuntimeException('transport down'));

    expect(fn () => DB::transaction(fn () => app(InvitationManager::class)->to('invitee@example.com')->send()))
        ->toThrow(RuntimeException::class, 'transport down');

    expect(Invitation::query()->sole()->status)->toBe(InvitationStatus::Pending);
});
