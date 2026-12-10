-- Existing credential IDs remain stable for historical OFFICER audit records.
CREATE TABLE organizations (id INTEGER PRIMARY KEY, name TEXT NOT NULL) STRICT;
INSERT INTO organizations VALUES (1, 'Client organization');
CREATE TABLE users (
    id INTEGER PRIMARY KEY REFERENCES admins(id) ON DELETE RESTRICT,
    name TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now'))
) STRICT;
CREATE TABLE memberships (
    organization_id INTEGER NOT NULL REFERENCES organizations(id),
    user_id INTEGER NOT NULL REFERENCES users(id),
    role TEXT NOT NULL CHECK(role IN ('PROVIDER','ADMIN','OFFERER')),
    status TEXT NOT NULL DEFAULT 'ACTIVE' CHECK(status IN ('ACTIVE','SUSPENDED')),
    PRIMARY KEY(organization_id,user_id)
) STRICT;
INSERT INTO users(id) SELECT id FROM admins;
INSERT INTO memberships(organization_id,user_id,role) SELECT 1,id,'ADMIN' FROM admins;
CREATE TRIGGER admins_create_identity AFTER INSERT ON admins BEGIN
    INSERT INTO users(id) VALUES (NEW.id);
    INSERT INTO memberships(organization_id,user_id,role) VALUES (1,NEW.id,'ADMIN');
END;
CREATE TABLE case_ownership (
    application_id TEXT PRIMARY KEY REFERENCES applications(id) ON DELETE RESTRICT,
    organization_id INTEGER NOT NULL REFERENCES organizations(id),
    owner_user_id INTEGER,
    version INTEGER NOT NULL DEFAULT 1 CHECK(version>0),
    FOREIGN KEY(organization_id,owner_user_id) REFERENCES memberships(organization_id,user_id)
) STRICT;
INSERT INTO case_ownership(application_id,organization_id) SELECT id,1 FROM applications;
CREATE TRIGGER applications_create_ownership AFTER INSERT ON applications BEGIN
    INSERT INTO case_ownership(application_id,organization_id) VALUES (NEW.id,1);
END;
CREATE TRIGGER case_organization_immutable BEFORE UPDATE OF organization_id ON case_ownership
BEGIN SELECT RAISE(ABORT,'case_organization_immutable'); END;
CREATE TABLE identity_events (
    id INTEGER PRIMARY KEY,
    organization_id INTEGER NOT NULL REFERENCES organizations(id),
    actor_user_id INTEGER REFERENCES users(id),
    subject_user_id INTEGER REFERENCES users(id),
    action TEXT NOT NULL CHECK(action IN ('USER_CREATED','MEMBERSHIP_CHANGED','PASSWORD_CHANGED','OWNER_ASSIGNED')),
    application_id TEXT REFERENCES applications(id),
    created_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now'))
) STRICT;
CREATE TRIGGER identity_events_no_update BEFORE UPDATE ON identity_events
BEGIN SELECT RAISE(ABORT,'identity_events_append_only'); END;
CREATE TRIGGER identity_events_no_delete BEFORE DELETE ON identity_events
BEGIN SELECT RAISE(ABORT,'identity_events_append_only'); END;
