<?php

declare(strict_types=1);

namespace Vimatech\Invitation;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Vimatech\Invitation\Contracts\AcceptsInvitations;
use Vimatech\Invitation\Enums\InvitationStatus;
use Vimatech\Invitation\Events\InvitationAccepted;
use Vimatech\Invitation\Events\InvitationCancelled;
use Vimatech\Invitation\Events\InvitationCreated;
use Vimatech\Invitation\Events\InvitationDeclined;
use Vimatech\Invitation\Events\InvitationExpired;
use Vimatech\Invitation\Events\InvitationResent;
use Vimatech\Invitation\Events\InvitationSent;
use Vimatech\Invitation\Exceptions\InvitationAlreadyAcceptedException;
use Vimatech\Invitation\Exceptions\InvitationAlreadyExistsException;
use Vimatech\Invitation\Exceptions\InvitationCancelledException;
use Vimatech\Invitation\Exceptions\InvitationDeclinedException;
use Vimatech\Invitation\Exceptions\InvitationEmailMismatchException;
use Vimatech\Invitation\Exceptions\InvitationException;
use Vimatech\Invitation\Exceptions\InvitationExpiredException;
use Vimatech\Invitation\Exceptions\InvitationNotFoundException;
use Vimatech\Invitation\Models\Invitation;
use Vimatech\Invitation\Notifications\InvitationNotification;
use Vimatech\Invitation\Support\InvitationToken;

class InvitationManager
{
    private ?string $email = null;

    private ?Model $subject = null;

    private ?Model $inviter = null;

    private ?CarbonInterface $expiresAt = null;

    private bool $neverExpires = false;

    /** @var array<string, mixed> */
    private array $meta = [];

    protected static ?Closure $acceptedUsing = null;

    public function to(string $email): static
    {
        $validator = Validator::make(
            ['email' => $email],
            ['email' => 'required|email']
        );

        if ($validator->fails()) {
            $this->reset();

            throw ValidationException::withMessages(['email' => 'The provided email address is invalid.']);
        }

        $this->email = Invitation::normalizeEmail($email);

        return $this;
    }

    public function toUser(Model $user): static
    {
        $email = $user->getAttribute('email');

        if (! is_string($email) || $email === '') {
            $this->reset();

            throw new \InvalidArgumentException('The given model does not have an email attribute.');
        }

        return $this->to($email);
    }

    public function for(?Model $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    public function invitedBy(?Model $inviter): static
    {
        $this->inviter = $inviter;

        return $this;
    }

    public function expiresAt(?CarbonInterface $date): static
    {
        $this->expiresAt = $date;
        $this->neverExpires = false;

        return $this;
    }

    public function expiresInDays(int $days): static
    {
        $this->expiresAt = now()->addDays($days);
        $this->neverExpires = false;

        return $this;
    }

    public function neverExpires(): static
    {
        $this->neverExpires = true;
        $this->expiresAt = null;

        return $this;
    }

    /** @param array<string, mixed> $meta */
    public function withMeta(array $meta): static
    {
        $this->meta = $meta;

        return $this;
    }

    /**
     * Create the invitation and send the notification.
     * Returns the invitation with the plain token set as a transient attribute.
     */
    public function send(): Invitation
    {
        try {
            $this->ensureInvitationUrlCanBeBuilt();

            $invitation = $this->create();
        } finally {
            $this->reset();
        }

        $this->sendNotification($invitation);

        event(new InvitationSent($invitation));

        return $invitation;
    }

    /**
     * Create the invitation without sending notification.
     */
    public function create(): Invitation
    {
        try {
            return $this->createFromBuilder();
        } finally {
            $this->reset();
        }
    }

    private function createFromBuilder(): Invitation
    {
        $this->guardAgainstDuplicate($this->email, $this->subject?->getMorphClass(), $this->subject?->getKey());

        [$plainToken, $hashedToken] = InvitationToken::generate();

        /** @var class-string<Invitation> $modelClass */
        $modelClass = config('invitation.model', Invitation::class);

        $invitation = new $modelClass;
        $invitation->fill([
            'uuid' => (string) Str::uuid(),
            'email' => $this->email,
            'token_hash' => $hashedToken,
            'subject_type' => $this->subject?->getMorphClass(),
            'subject_id' => $this->subject?->getKey(),
            'inviter_type' => $this->inviter?->getMorphClass(),
            'inviter_id' => $this->inviter?->getKey(),
            'status' => InvitationStatus::Pending,
            'expires_at' => $this->resolveExpiration(),
            'meta' => ! empty($this->meta) ? $this->meta : null,
        ]);
        $invitation->save();

        // Store plain token as transient property (not persisted)
        $invitation->plainToken = $plainToken;

        event(new InvitationCreated($invitation));

        return $invitation;
    }

    /**
     * Accept an invitation by token.
     */
    public function accept(string $token, ?Model $user = null): Invitation
    {
        $invitation = $this->findByToken($token);

        if ($user && config('invitation.accept.require_matching_email', true)) {
            $this->ensureEmailMatches($invitation, $user);
        }

        return $this->acceptResolved($invitation, $user);
    }

    /**
     * Accept a resolved invitation instance.
     */
    private function acceptResolved(Invitation $invitation, ?Model $user = null): Invitation
    {
        if ($invitation->isExpired()) {
            $this->transition($invitation, $this->eligible($invitation, InvitationStatus::Pending), [
                'status' => InvitationStatus::Expired->value,
            ]);
            event(new InvitationExpired($invitation));

            throw new InvitationExpiredException;
        }

        $invitation->getConnection()->transaction(function () use ($invitation, $user): void {
            $this->transition($invitation, $this->eligibleUnexpired($invitation), [
                'status' => InvitationStatus::Accepted->value,
                'accepted_at' => now(),
                'accepted_by_type' => $user?->getMorphClass(),
                'accepted_by_id' => $user?->getKey(),
            ]);

            $this->runAcceptanceHandler($invitation, $user);
        });

        event(new InvitationAccepted($invitation, $user));

        return $invitation;
    }

    /**
     * Always compares the emails, whatever invitation.accept.require_matching_email says.
     */
    public function acceptForNewUser(string $token, Model $user): Invitation
    {
        $invitation = $this->findByToken($token);

        $this->ensureEmailMatches($invitation, $user);

        return $this->acceptResolved($invitation, $user);
    }

    /**
     * Cancel an invitation.
     */
    public function cancel(Invitation $invitation): Invitation
    {
        $this->transition($invitation, $this->eligible($invitation, InvitationStatus::Pending, InvitationStatus::Expired), [
            'status' => InvitationStatus::Cancelled->value,
            'cancelled_at' => now(),
        ]);

        event(new InvitationCancelled($invitation));

        return $invitation;
    }

    /**
     * Decline an invitation by token (invitee refuses).
     */
    public function decline(string $token, ?Model $user = null): Invitation
    {
        $invitation = $this->findByToken($token);

        if ($user && $this->declineRequiresMatchingEmail()) {
            $this->ensureEmailMatches($invitation, $user);
        }

        $this->transition($invitation, $this->eligibleUnexpired($invitation), [
            'status' => InvitationStatus::Declined->value,
            'declined_at' => now(),
        ]);

        event(new InvitationDeclined($invitation));

        return $invitation;
    }

    public function declineRequiresMatchingEmail(): bool
    {
        return (bool) config('invitation.decline.require_matching_email', false);
    }

    /**
     * Resend an invitation notification with a new token.
     */
    public function resend(Invitation $invitation): Invitation
    {
        $this->ensureInvitationUrlCanBeBuilt();

        $resendable = [InvitationStatus::Pending, InvitationStatus::Expired];

        if (in_array($invitation->refresh()->status, $resendable, true)) {
            $this->guardAgainstDuplicate($invitation->email, $invitation->subject_type, $invitation->subject_id, $invitation->getKey());
        }

        [$plainToken, $hashedToken] = InvitationToken::generate();

        $this->transition($invitation, $this->eligible($invitation, ...$resendable), [
            'token_hash' => $hashedToken,
            'status' => InvitationStatus::Pending->value,
            'expires_at' => $this->configuredExpiration(),
        ]);

        $invitation->plainToken = $plainToken;

        $this->sendNotification($invitation);

        event(new InvitationResent($invitation));

        return $invitation;
    }

    /**
     * Register a custom acceptance callback.
     *
     * Pass null to clear the callback (recommended in Octane environments).
     */
    public static function acceptedUsing(?Closure $callback): void
    {
        static::$acceptedUsing = $callback;
    }

    /**
     * Flush static state. Useful for Laravel Octane.
     */
    public static function flush(): void
    {
        static::$acceptedUsing = null;
    }

    /**
     * @throws InvitationNotFoundException
     */
    public function findByToken(string $token): Invitation
    {
        /** @var class-string<Invitation> $modelClass */
        $modelClass = config('invitation.model', Invitation::class);

        /** @var Invitation|null $invitation */
        $invitation = $modelClass::query()
            ->where('token_hash', InvitationToken::hmacHash($token))
            ->first();

        if ($invitation) {
            return $invitation;
        }

        if (InvitationToken::usesHmac()) {
            throw new InvitationNotFoundException;
        }

        // Rows written under the hmac strategy are hex digests, never password hashes.
        $invitations = $modelClass::query()
            ->where('token_hash', 'like', '$%')
            ->lazyByIdDesc(500);

        foreach ($invitations as $invitation) {
            if (InvitationToken::verify($token, $invitation->token_hash)) {
                return $invitation;
            }
        }

        throw new InvitationNotFoundException;
    }

    private function guardAgainstDuplicate(?string $email, ?string $subjectType, mixed $subjectId, mixed $exceptKey = null): void
    {
        if (config('invitation.duplicates.allow_pending_for_same_email_and_subject', false)) {
            return;
        }

        /** @var class-string<Invitation> $modelClass */
        $modelClass = config('invitation.model', Invitation::class);

        $query = $this->whereUnexpired($modelClass::query())
            ->where('email', $email)
            ->where('status', InvitationStatus::Pending);

        if ($subjectType !== null) {
            $query->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId);
        } else {
            $query->whereNull('subject_type')
                ->whereNull('subject_id');
        }

        if ($exceptKey !== null) {
            $query->whereKeyNot($exceptKey);
        }

        if ($query->exists()) {
            throw new InvitationAlreadyExistsException;
        }
    }

    /**
     * The status is re-checked by the UPDATE itself, not by the loaded model:
     * a concurrent request may have changed the row since it was read.
     *
     * @param  Builder<Invitation>  $eligible
     * @param  array<string, mixed>  $attributes
     */
    private function transition(Invitation $invitation, Builder $eligible, array $attributes): void
    {
        $updated = $eligible->update($attributes);

        $invitation->refresh();

        if ($updated === 0) {
            throw $this->refusalFor($invitation);
        }
    }

    /** @return Builder<Invitation> */
    private function eligible(Invitation $invitation, InvitationStatus ...$from): Builder
    {
        $query = $invitation->newQuery()->whereKey($invitation->getKey());
        $query->whereIn('status', array_map(fn (InvitationStatus $status) => $status->value, $from));

        return $query;
    }

    /** @return Builder<Invitation> */
    private function eligibleUnexpired(Invitation $invitation): Builder
    {
        return $this->whereUnexpired($this->eligible($invitation, InvitationStatus::Pending));
    }

    /**
     * @param  Builder<Invitation>  $query
     * @return Builder<Invitation>
     */
    private function whereUnexpired(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereNull('expires_at')
            ->orWhere('expires_at', '>', now()));
    }

    private function refusalFor(Invitation $invitation): InvitationException
    {
        return match ($invitation->status) {
            InvitationStatus::Accepted => new InvitationAlreadyAcceptedException,
            InvitationStatus::Cancelled => new InvitationCancelledException,
            InvitationStatus::Declined => new InvitationDeclinedException,
            InvitationStatus::Expired, InvitationStatus::Pending => new InvitationExpiredException,
        };
    }

    private function ensureEmailMatches(Invitation $invitation, Model $user): void
    {
        if (Invitation::normalizeEmail($invitation->email) !== Invitation::normalizeEmail((string) $user->getAttribute('email'))) {
            throw new InvitationEmailMismatchException;
        }
    }

    private function ensureInvitationUrlCanBeBuilt(): void
    {
        $notificationClass = config('invitation.notification');

        if (is_string($notificationClass) && is_a($notificationClass, InvitationNotification::class, true)) {
            $notificationClass::ensureUrlCanBeBuilt();
        }
    }

    private function sendNotification(Invitation $invitation): void
    {
        /** @var class-string $notificationClass */
        $notificationClass = config('invitation.notification');

        $notification = new $notificationClass($invitation, $invitation->plainToken);

        if ($notification instanceof BaseNotification && $notification->locale === null) {
            $notification->locale(app()->getLocale());
        }

        Notification::route('mail', $invitation->email)->notify($notification);
    }

    private function runAcceptanceHandler(Invitation $invitation, ?Model $user): void
    {
        if (static::$acceptedUsing) {
            (static::$acceptedUsing)($invitation, $user);

            return;
        }

        /** @var class-string<AcceptsInvitations>|null $handlerClass */
        $handlerClass = config('invitation.acceptance_handler');

        if ($handlerClass) {
            /** @var AcceptsInvitations $handler */
            $handler = app($handlerClass);
            $handler->accept($invitation, $user);
        }
    }

    private function reset(): void
    {
        $this->email = null;
        $this->subject = null;
        $this->inviter = null;
        $this->expiresAt = null;
        $this->neverExpires = false;
        $this->meta = [];
    }

    private function resolveExpiration(): ?CarbonInterface
    {
        if ($this->neverExpires) {
            return null;
        }

        if ($this->expiresAt) {
            return $this->expiresAt;
        }

        return $this->configuredExpiration();
    }

    /**
     * Null means invitations do not expire, which is a documented setting. It is
     * not the same as zero days, which would expire the invitation on issue.
     */
    private function configuredExpiration(): ?CarbonInterface
    {
        $days = config('invitation.expires_after_days');

        if ($days === null) {
            return null;
        }

        return now()->addDays((int) $days);
    }
}
