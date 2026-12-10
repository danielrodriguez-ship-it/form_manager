-- Least privilege by default: a credential row without an explicit role and activation
-- is an inactive OFFERER. Callers must set role and status ACTIVE in the same transaction.
DROP TRIGGER admins_create_identity;
CREATE TRIGGER admins_create_identity AFTER INSERT ON admins BEGIN
    INSERT INTO users(id) VALUES (NEW.id);
    INSERT INTO memberships(organization_id,user_id,role,status) VALUES (1,NEW.id,'OFFERER','SUSPENDED');
END;

-- Ownership decides who reads, edits and signs. It can only change while the case is a draft:
-- a signer keeps access to the signed document and a transfer cannot change the signer.
CREATE TRIGGER case_owner_frozen BEFORE UPDATE OF owner_user_id ON case_ownership
WHEN OLD.owner_user_id IS NOT NEW.owner_user_id
    AND (SELECT status FROM applications WHERE id = OLD.application_id) <> 'IN_PROGRESS'
BEGIN SELECT RAISE(ABORT,'case_owner_frozen'); END;

CREATE INDEX identity_events_case ON identity_events(application_id, id) WHERE application_id IS NOT NULL;
