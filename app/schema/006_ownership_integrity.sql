-- Ownership is mutable, but the association and organization remain permanent.
CREATE TRIGGER case_identity_immutable BEFORE UPDATE OF application_id ON case_ownership
BEGIN SELECT RAISE(ABORT,'case_identity_immutable'); END;
CREATE TRIGGER case_ownership_no_delete BEFORE DELETE ON case_ownership
BEGIN SELECT RAISE(ABORT,'case_ownership_permanent'); END;
CREATE INDEX case_ownership_owner ON case_ownership(organization_id,owner_user_id);
