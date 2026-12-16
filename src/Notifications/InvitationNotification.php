<?php

declare(strict_types=1);

namespace Vimatech\Invitation\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Vimatech\Invitation\Exceptions\InvitationConfigurationException;
use Vimatech\Invitation\Models\Invitation;

class InvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public readonly Invitation $invitation,
        public readonly ?string $plainToken = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = $this->generateUrl();

        $message = (new MailMessage)
            ->subject($this->getSubjectLine())
            ->line($this->getGreetingLine())
            ->action($this->getActionText(), $url)
            ->line($this->getExpirationLine());

        $inviterName = $this->getInviterName();
        if ($inviterName) {
            $message->line(__('Invited by: :name', ['name' => static::escapeMarkdown($inviterName)]));
        }

        return $message;
    }

    /**
     * The mail template HTML-escapes the line before Markdown parses it, so <, > and & must stay unescaped.
     */
    protected static function escapeMarkdown(string $text): string
    {
        $inline = (string) preg_replace('/([\\\\`*_\[\]!~])/', '\\\\$1', $text);

        return (string) preg_replace('/^(\s*)(?:([#+\-])|(\d+)([.)]))/', '$1$3\\\\$2$4', $inline);
    }

    protected function getSubjectLine(): string
    {
        return __('You have been invited');
    }

    protected function getGreetingLine(): string
    {
        return __('You have been invited.');
    }

    protected function getActionText(): string
    {
        return __('View Invitation');
    }

    protected function getExpirationLine(): string
    {
        if (! $this->invitation->expires_at) {
            return __('This invitation does not expire.');
        }

        $date = $this->invitation->expires_at->toFormattedDateString();

        return __('This invitation will expire on :date.', ['date' => $date]);
    }

    protected function getInviterName(): ?string
    {
        $inviter = $this->invitation->inviter;

        if (! $inviter) {
            return null;
        }

        return $inviter->getAttribute('name') ?? __('Someone');
    }

    protected function generateUrl(): string
    {
        $urlGenerator = config('invitation.url_generator');

        if ($urlGenerator) {
            return app()->call($urlGenerator, ['token' => $this->plainToken]);
        }

        return route(self::routeName(), ['token' => $this->plainToken]);
    }

    /**
     * Runs before anything is written or queued: otherwise the failure only
     * surfaces in the worker, leaving a job that carries a live token.
     */
    public static function ensureUrlCanBeBuilt(): void
    {
        if (config('invitation.url_generator') || Route::has(self::routeName()) || self::buildsItsOwnUrl()) {
            return;
        }

        throw InvitationConfigurationException::invitationUrlUnavailable(self::routeName());
    }

    private static function buildsItsOwnUrl(): bool
    {
        foreach (['toMail', 'generateUrl'] as $method) {
            if ((new ReflectionMethod(static::class, $method))->class !== self::class) {
                return true;
            }
        }

        return false;
    }

    private static function routeName(): string
    {
        return config('invitation.route_name', 'invitations.preview');
    }
}
