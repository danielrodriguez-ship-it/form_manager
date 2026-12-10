ALTER TABLE access_tokens ADD COLUMN token_ciphertext TEXT;

CREATE TABLE auth_throttles (
    bucket_hash TEXT PRIMARY KEY NOT NULL,
    attempts INTEGER NOT NULL DEFAULT 0,
    window_started INTEGER NOT NULL
) STRICT;

