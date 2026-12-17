# Email addresses

How the package normalises an email address, and where that stops.

Every address goes through `Invitation::normalizeEmail()`. It trims spaces and lower-cases letters, non-ASCII ones included: `JOSÉ@example.com` is stored as `josé@example.com`. The same function is used to store the address, in `forEmail()`, and in the email check on accept and decline.

That is all it does:

- Accents are not folded: `josé` and `jose` are different addresses.
- Gmail-style dots and `+tags` are kept.
- Internationalised domains are not converted to punycode.

Your database may compare more loosely. On MySQL with an accent-insensitive collation (the default `utf8mb4_0900_ai_ci`, for example), `josé@example.com` and `jose@example.com` are equal. The duplicate guard then treats them as one address, and `forEmail()` returns both.
