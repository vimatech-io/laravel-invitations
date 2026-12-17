# Database

The `invitations` table, and how to use UUID or ULID keys.

```
invitations
├── id
├── uuid
├── email
├── token_hash
├── subject_type / subject_id         (polymorphic, nullable)
├── inviter_type / inviter_id         (polymorphic, nullable)
├── accepted_by_type / accepted_by_id (polymorphic, nullable)
├── status                            (pending, accepted, declined, expired, cancelled)
├── expires_at
├── accepted_at
├── declined_at
├── cancelled_at
├── meta                              (JSON)
└── timestamps
```

## UUID or ULID keys

The migration stores `subject`, `inviter` and `accepted_by` with `nullableMorphs()`, which uses unsigned big integer ids. If any model you invite to, invite from or accept as uses UUID or ULID keys, edit the published migration first. Replace the matching `nullableMorphs()` with `nullableUuidMorphs()` or `nullableUlidMorphs()`. Otherwise storing such a key fails on MySQL and PostgreSQL.
