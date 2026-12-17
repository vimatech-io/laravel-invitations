# Token security

How tokens are generated, hashed and checked, and how to choose a strategy.

- A token is `Str::random(64)`.
- It is hashed before storage, with HMAC (default) or bcrypt.
- The plain token exists only when the invitation is created or sent.
- Verification uses constant-time comparison: `hash_equals` for HMAC, `password_verify` for hash.

## HMAC (default)

The hash is deterministic, so a token is found with one indexed query.

The key is `invitation.token_hmac_key`. If you leave it unset, it falls back to `APP_KEY`. That ties every pending invitation to `APP_KEY`: after you rotate it, no outstanding token matches and holders see "invitation not found". Set `INVITATION_TOKEN_HMAC_KEY` (at least 32 characters) to decouple the two.

To adopt a dedicated key without invalidating tokens already sent, first set it to your current `APP_KEY` value. The hashes are byte-identical. Then rotate the two independently.

## Hash (bcrypt)

Prefer `hmac` with a dedicated key. The `hash` strategy gives no real extra protection if your database leaks. The tokens are 64 random characters, which cannot be brute-forced from an HMAC digest either, as long as the HMAC key does not leak with the database.

Set `token_strategy` to `hash` to use bcrypt. Any value other than `hmac` or `hash` throws `InvitationConfigurationException`.

### Cost

The hash is not deterministic, so a lookup cannot use the index. The package checks the token against stored invitations one by one, newest first by primary key, until one matches. Accepted and cancelled invitations are included. The order holds for integer, ULID and UUIDv7 keys. With UUIDv4 keys it is arbitrary.

An unknown token sent to the public preview route therefore costs one bcrypt check per stored row.

### HMAC key still needed

Under `hash`, a lookup first tries an HMAC digest of the token, to find tokens issued before a switch from `hmac`. It still needs an HMAC key: `INVITATION_TOKEN_HMAC_KEY` or `APP_KEY`. With neither, or with a dedicated key shorter than 32 characters, it throws `InvitationConfigurationException`.

### Switching strategy

- From `hmac` to `hash`: issued tokens keep working.
- From `hash` to `hmac`: tokens issued under `hash` are no longer found.
