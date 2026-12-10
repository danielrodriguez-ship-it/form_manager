-- Applied atomically by app/bin/migrate.php after configuring the PDO connection.
-- All timestamps use UTC, consistently formatted as YYYY-MM-DDTHH:MM:SS.sssZ.
CREATE TABLE admins (
    id INTEGER PRIMARY KEY,
    email TEXT NOT NULL COLLATE NOCASE UNIQUE CHECK(length(trim(email)) > 3),
    password_hash TEXT NOT NULL CHECK(length(password_hash) >= 20),
    auth_version INTEGER NOT NULL DEFAULT 1 CHECK(auth_version >= 1),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
) STRICT;

CREATE TABLE applications (
    id TEXT PRIMARY KEY NOT NULL CHECK(length(id) = 36),
    reference_code TEXT NOT NULL UNIQUE CHECK(reference_code GLOB 'M17-?*'),
    applicant_name TEXT NOT NULL DEFAULT '',
    applicant_email TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'IN_PROGRESS'
        CHECK(status IN ('IN_PROGRESS', 'READY_TO_SIGN', 'COMPLETED')),
    form_data TEXT NOT NULL DEFAULT '{}'
        CHECK(json_valid(form_data) AND json_type(form_data) = 'object'),
    completion_pct INTEGER NOT NULL DEFAULT 0 CHECK(completion_pct BETWEEN 0 AND 100),
    locked_by TEXT CHECK(locked_by IS NULL OR locked_by = 'APPLICANT'
        OR (locked_by GLOB 'OFFICER:[0-9]*'
            AND substr(locked_by, 9) NOT GLOB '*[^0-9]*')),
    locked_at TEXT,
    -- Session/tab ownership prevents two tabs of the same actor sharing a lock.
    lock_owner_hash TEXT CHECK(lock_owner_hash IS NULL OR
        (length(lock_owner_hash) = 64 AND lock_owner_hash NOT GLOB '*[^0-9a-f]*')),
    version INTEGER NOT NULL DEFAULT 1 CHECK(version >= 1),
    signature_meta TEXT CHECK(signature_meta IS NULL OR
        (json_valid(signature_meta) AND json_type(signature_meta) = 'object')),
    -- Relative to CCA_STORAGE, never a public URL or a client-supplied path.
    final_pdf_path TEXT CHECK(final_pdf_path IS NULL OR
        (final_pdf_path GLOB 'signed/*.pdf' AND instr(final_pdf_path, '..') = 0
            AND instr(final_pdf_path, char(92)) = 0)),
    final_pdf_sha256 TEXT CHECK(final_pdf_sha256 IS NULL OR
        (length(final_pdf_sha256) = 64 AND final_pdf_sha256 NOT GLOB '*[^0-9a-f]*')),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    updated_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now')),
    CHECK((locked_by IS NULL AND locked_at IS NULL AND lock_owner_hash IS NULL)
        OR (locked_by IS NOT NULL AND locked_at IS NOT NULL AND lock_owner_hash IS NOT NULL)),
    CHECK(status = 'IN_PROGRESS' OR (completion_pct = 100 AND locked_by IS NULL)),
    CHECK((status = 'COMPLETED' AND signature_meta IS NOT NULL
            AND final_pdf_path IS NOT NULL AND final_pdf_sha256 IS NOT NULL)
        OR (status <> 'COMPLETED' AND signature_meta IS NULL
            AND final_pdf_path IS NULL AND final_pdf_sha256 IS NULL))
) STRICT;

CREATE TABLE access_tokens (
    id INTEGER PRIMARY KEY,
    application_id TEXT NOT NULL REFERENCES applications(id) ON DELETE RESTRICT,
    token_hash TEXT NOT NULL UNIQUE CHECK(length(token_hash) = 64
        AND token_hash NOT GLOB '*[^0-9a-f]*'),
    expires_at TEXT NOT NULL,
    revoked_at TEXT,
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
) STRICT;

CREATE TABLE audit_logs (
    id INTEGER PRIMARY KEY,
    application_id TEXT NOT NULL REFERENCES applications(id) ON DELETE RESTRICT,
    actor_type TEXT NOT NULL CHECK(actor_type IN ('OFFICER', 'APPLICANT', 'SYSTEM')),
    -- Officer id, applicant access-token id, or internal system identifier.
    -- Polymorphic identity; checked by authenticated backend, not a single FK.
    actor_id TEXT NOT NULL CHECK(length(actor_id) > 0),
    action TEXT NOT NULL CHECK(action IN ('CREATED', 'UPDATED', 'LOCK_ACQUIRED',
        'LOCK_RELEASED', 'READY_TO_SIGN', 'REOPENED', 'SIGNED', 'TOKEN_ISSUED',
        'TOKEN_REVOKED', 'PDF_DOWNLOADED')),
    diff_json TEXT NOT NULL DEFAULT '{}'
        CHECK(json_valid(diff_json) AND json_type(diff_json) = 'object'),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ', 'now'))
) STRICT;

CREATE INDEX applications_dashboard ON applications(status, updated_at DESC);
CREATE INDEX applications_applicant_email ON applications(applicant_email COLLATE NOCASE);
CREATE INDEX access_tokens_application ON access_tokens(application_id, revoked_at, expires_at);
CREATE INDEX audit_logs_application ON audit_logs(application_id, id);

CREATE TRIGGER applications_start_in_progress
BEFORE INSERT ON applications WHEN NEW.status <> 'IN_PROGRESS'
BEGIN SELECT RAISE(ABORT, 'application_must_start_in_progress'); END;

CREATE TRIGGER applications_valid_transition
BEFORE UPDATE OF status ON applications
WHEN OLD.status <> NEW.status AND NOT (
    (OLD.status = 'IN_PROGRESS' AND NEW.status = 'READY_TO_SIGN') OR
    (OLD.status = 'READY_TO_SIGN' AND NEW.status IN ('IN_PROGRESS', 'COMPLETED'))
)
BEGIN SELECT RAISE(ABORT, 'invalid_status_transition'); END;

CREATE TRIGGER applications_identity_immutable
BEFORE UPDATE ON applications
WHEN NEW.id IS NOT OLD.id OR NEW.reference_code IS NOT OLD.reference_code
    OR NEW.created_at IS NOT OLD.created_at
BEGIN SELECT RAISE(ABORT, 'application_identity_immutable'); END;

-- Reopening must be a separate update before answers can be changed.
CREATE TRIGGER applications_answers_frozen
BEFORE UPDATE ON applications WHEN OLD.status <> 'IN_PROGRESS' AND (
    NEW.form_data IS NOT OLD.form_data OR NEW.applicant_name IS NOT OLD.applicant_name
    OR NEW.applicant_email IS NOT OLD.applicant_email
    OR NEW.completion_pct IS NOT OLD.completion_pct)
BEGIN SELECT RAISE(ABORT, 'application_answers_frozen'); END;

CREATE TRIGGER applications_completed_no_update
BEFORE UPDATE ON applications WHEN OLD.status = 'COMPLETED'
BEGIN SELECT RAISE(ABORT, 'completed_application_immutable'); END;

CREATE TRIGGER applications_completed_no_delete
BEFORE DELETE ON applications WHEN OLD.status = 'COMPLETED'
BEGIN SELECT RAISE(ABORT, 'completed_application_immutable'); END;

CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs
BEGIN SELECT RAISE(ABORT, 'audit_log_append_only'); END;

CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs
BEGIN SELECT RAISE(ABORT, 'audit_log_append_only'); END;

