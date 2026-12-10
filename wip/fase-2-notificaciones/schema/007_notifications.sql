CREATE TABLE password_resets (
    id TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id),
    token_hash TEXT NOT NULL UNIQUE,
    auth_version INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    consumed_at INTEGER,
    revoked_at INTEGER,
    created_at INTEGER NOT NULL
) STRICT;
CREATE INDEX password_resets_user ON password_resets(user_id);
CREATE TABLE notification_outbox (
    id TEXT PRIMARY KEY,
    dedupe_key TEXT NOT NULL UNIQUE,
    user_id INTEGER NOT NULL REFERENCES users(id),
    application_id TEXT REFERENCES applications(id),
    reset_id TEXT REFERENCES password_resets(id),
    template TEXT NOT NULL,
    template_version INTEGER NOT NULL,
    payload TEXT,
    state TEXT NOT NULL DEFAULT 'PENDING' CHECK(state IN ('PENDING','PROCESSING','ACCEPTED','FAILED','CANCELLED','UNCERTAIN')),
    attempts INTEGER NOT NULL DEFAULT 0,
    available_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    lease_id TEXT,
    lease_until INTEGER,
    created_at INTEGER NOT NULL,
    finished_at INTEGER
) STRICT;
CREATE INDEX notification_ready ON notification_outbox(state,available_at);
CREATE TABLE notification_attempts (
    id INTEGER PRIMARY KEY,
    notification_id TEXT NOT NULL REFERENCES notification_outbox(id),
    outcome TEXT NOT NULL CHECK(outcome IN ('ACCEPTED','RETRY','FAILED','CANCELLED','UNCERTAIN')),
    reason TEXT NOT NULL,
    created_at INTEGER NOT NULL
) STRICT;
CREATE TRIGGER notification_attempts_no_update BEFORE UPDATE ON notification_attempts
BEGIN SELECT RAISE(ABORT,'notification_attempts_append_only'); END;
CREATE TRIGGER notification_attempts_no_delete BEFORE DELETE ON notification_attempts
BEGIN SELECT RAISE(ABORT,'notification_attempts_append_only'); END;
