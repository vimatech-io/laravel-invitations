<?php

declare(strict_types=1);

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
