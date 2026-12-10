-- Sidecar association preserves every byte of completed applications and audit rows.
CREATE TABLE form_versions (
    id TEXT PRIMARY KEY NOT NULL,
    form_code TEXT NOT NULL,
    version INTEGER NOT NULL CHECK(version > 0),
    contract_sha256 TEXT NOT NULL CHECK(length(contract_sha256) = 64),
    UNIQUE(form_code, version)
) STRICT;

INSERT INTO form_versions(id, form_code, version, contract_sha256)
VALUES ('m17-v1', 'm17', 1, 'f739fac7c9c0f0c92b6bafa2265a1cfcb0068fdd09b7d92dd9b0295c965c8032');

CREATE TABLE application_forms (
    application_id TEXT PRIMARY KEY NOT NULL REFERENCES applications(id) ON DELETE RESTRICT,
    form_version_id TEXT NOT NULL REFERENCES form_versions(id) ON DELETE RESTRICT
) STRICT;

INSERT INTO application_forms(application_id, form_version_id)
SELECT id, 'm17-v1' FROM applications;

-- Compatibility default for the legacy M17 writer, replaced in the catalog phase.
CREATE TRIGGER applications_bind_m17_v1 AFTER INSERT ON applications
BEGIN INSERT INTO application_forms(application_id, form_version_id) VALUES (NEW.id, 'm17-v1'); END;

CREATE TRIGGER application_forms_no_update BEFORE UPDATE ON application_forms
BEGIN SELECT RAISE(ABORT, 'form_binding_immutable'); END;
CREATE TRIGGER application_forms_no_delete BEFORE DELETE ON application_forms
BEGIN SELECT RAISE(ABORT, 'form_binding_immutable'); END;
CREATE TRIGGER form_versions_no_update BEFORE UPDATE ON form_versions
BEGIN SELECT RAISE(ABORT, 'published_form_immutable'); END;
CREATE TRIGGER form_versions_no_delete BEFORE DELETE ON form_versions
BEGIN SELECT RAISE(ABORT, 'published_form_immutable'); END;
