<?php

declare(strict_types=1);

use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Vimatech\Invitation\InvitationManager;
use Vimatech\Invitation\Models\Invitation;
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

/** @return array{0: string, 1: string} */
function renderInvitationMail(string $inviterName, string $notificationClass = InvitationNotification::class): array
{
    $inviter = User::create(['name' => $inviterName, 'email' => 'inviter@example.com']);
    $invitation = app(InvitationManager::class)->to('invitee@example.com')->invitedBy($inviter)->create();
    $message = (new $notificationClass($invitation->fresh(), $invitation->plainToken))->toMail(new stdClass);

    return [
        (string) $message->render(),
        (string) app(Markdown::class)->renderText($message->markdown, $message->data()),
    ];
}

it('shows an ordinary inviter name unchanged in the HTML and the text part', function () {
    [$html, $text] = renderInvitationMail('Jean-Pierre O. (Admin)');

    expect($html)->toContain('Invited by: Jean-Pierre O. (Admin)')
        ->and($text)->toContain('Invited by: Jean-Pierre O. (Admin)');
});

it('keeps an inviter name from starting a Markdown block in a line of its own', function (string $name, string $block) {
    [$html] = renderInvitationMail($name, InviterOnItsOwnLineNotification::class);

    expect($html)->not->toMatch('/<'.$block.'[^>]*>\s*Admin/');
})->with([
    'heading' => ['# Admin', 'h1'],
    'list' => ['- Admin', 'li'],
    'ordered list' => ['1. Admin', 'li'],
    'plus list' => ['+ Admin', 'li'],
]);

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

function sentSubjectWhileRequestIsFrench(): ?string
{
    config()->set('queue.default', 'sync');
    config()->set('mail.default', 'array');
    app('translator')->addLines(['*.You have been invited' => 'Vous avez été invité'], 'fr');
    app()->setLocale('fr');

    app(InvitationManager::class)->to('invitee@example.com')->send();

    return app('mailer')->getSymfonyTransport()->messages()->first()?->getOriginalMessage()->getSubject();
}

it('keeps the locale a custom notification sets for itself', function () {
    config()->set('invitation.notification', FixedLocaleInvitationNotification::class);

    expect(sentSubjectWhileRequestIsFrench())->toBe('You have been invited');
});

it('lets a locale set on the notification channel manager win over the request locale', function () {
    Notification::locale('en');

    expect(sentSubjectWhileRequestIsFrench())->toBe('You have been invited');
});

class FixedLocaleInvitationNotification extends InvitationNotification
{
    public function __construct(Invitation $invitation, ?string $plainToken = null)
    {
        parent::__construct($invitation, $plainToken);

        $this->locale('en');
    }
}

class InviterOnItsOwnLineNotification extends InvitationNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->line(static::escapeMarkdown((string) $this->invitation->inviter?->getAttribute('name')));
    }
}
