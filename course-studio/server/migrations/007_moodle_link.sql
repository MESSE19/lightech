ALTER TABLE users ADD COLUMN moodle_id INTEGER;
CREATE UNIQUE INDEX users_moodle_id ON users(moodle_id) WHERE moodle_id IS NOT NULL;
CREATE TABLE sso_nonces (
  nonce TEXT PRIMARY KEY,
  expires_at INTEGER NOT NULL
);
CREATE INDEX sso_nonces_expires ON sso_nonces(expires_at);
