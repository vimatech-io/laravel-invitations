<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Notifications\InvitationNotification;
use Vimatech\Invitation\Tests\Fixtures\User;

it('renders an inviter name holding Markdown as text, not as a link', function () {
    $inviter = User::create(['name' => '[Claim your bonus](https://evil.example/phish) **now**', 'email' => 'inviter@example.com']);
    $invitation = app(InvitationManager::class)->to('invitee@example.com')->invitedBy($inviter)->create();

    $html = (string) (new InvitationNotification($invitation->fresh(), $invitation->plainToken))
        ->toMail(new stdClass)
        ->render();

    expect($html)->not->toContain('href="https://evil.example/phish"')
        ->and($html)->not->toContain('<strong>now</strong>')
        ->and($html)->toContain('[Claim your bonus](https://evil.example/phish) **now**');
});

it('still shows an inviter name with HTML characters as written', function () {
    $inviter = User::create(['name' => 'Tom & Jerry <Ltd>', 'email' => 'inviter@example.com']);
    $invitation = app(InvitationManager::class)->to('invitee@example.com')->invitedBy($inviter)->create();

    $html = (string) (new InvitationNotification($invitation->fresh(), $invitation->plainToken))
        ->toMail(new stdClass)
        ->render();

    expect($html)->toContain('Invited by: Tom &amp; Jerry &lt;Ltd&gt;');
});

it('sends a queued invitation in the locale of the request that sent it', function () {
    Schema::create('jobs', function ($table) {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database', ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 90]);
    config()->set('mail.default', 'array');
    app('translator')->addLines(['*.You have been invited' => 'Vous avez été invité'], 'fr');

    app()->setLocale('fr');
    app(InvitationManager::class)->to('invitee@example.com')->send();
    app()->setLocale('en');

    Artisan::call('queue:work', ['--once' => true, '--stop-when-empty' => true]);

    $message = app('mailer')->getSymfonyTransport()->messages()->first();

    expect($message?->getOriginalMessage()->getSubject())->toBe('Vous avez été invité');
});
