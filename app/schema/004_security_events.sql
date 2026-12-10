CREATE TABLE security_events (
    id INTEGER PRIMARY KEY,
    event TEXT NOT NULL CHECK(event IN ('LOGIN_SUCCEEDED', 'LOGIN_FAILED', 'AUTH_THROTTLED',
        'LINK_EXCHANGED', 'LINK_REJECTED', 'LOGOUT', 'SESSION_INVALIDATED', 'ACCOUNT_CREATED', 'PASSWORD_CHANGED')),
    actor_type TEXT NOT NULL CHECK(actor_type IN ('OFFICER', 'APPLICANT', 'SYSTEM')),
    actor_id TEXT,
    subject_hash TEXT CHECK(subject_hash IS NULL OR length(subject_hash) = 64),
    subject_id TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
) STRICT;
CREATE INDEX security_events_time ON security_events(created_at, id);
CREATE TRIGGER security_events_no_update BEFORE UPDATE ON security_events
BEGIN SELECT RAISE(ABORT, 'security_events_append_only'); END;
CREATE TRIGGER security_events_no_delete BEFORE DELETE ON security_events
BEGIN SELECT RAISE(ABORT, 'security_events_append_only'); END;
