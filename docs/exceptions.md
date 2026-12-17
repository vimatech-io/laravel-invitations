# Exceptions

The exceptions the package throws and when.

All exceptions extend `InvitationException`.

- `InvitationNotFoundException`: the token is invalid or matches no invitation.
- `InvitationEmailMismatchException`: extends `InvitationNotFoundException`. The user's email does not match the invited address (on accept, and on decline when `invitation.decline.require_matching_email` is `true`).
- `InvitationExpiredException`: the invitation has expired.
- `InvitationAlreadyAcceptedException`: it was already accepted.
- `InvitationCancelledException`: it was cancelled.
- `InvitationDeclinedException`: the invitee declined it.
- `InvitationAlreadyExistsException`: a pending invitation already exists for this email and subject.
- `InvitationConfigurationException`: the package is misconfigured. Causes: an unknown `token_strategy`, a dedicated HMAC key shorter than 32 characters, no HMAC key at all (`APP_KEY` is empty too), or no way to build the invitation link when sending.
