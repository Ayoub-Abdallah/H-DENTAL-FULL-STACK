-- Password reset by e-mailed code, session revocation, rate limiting and order notifications.

-- Bumped on every password change or reset: tokens signed with an older version stop working.
ALTER TABLE users ADD COLUMN token_version INTEGER NOT NULL DEFAULT 0;

CREATE TABLE password_resets (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  code_hash  TEXT    NOT NULL,              -- SHA-256 of the 6-digit code, never the code itself
  attempts   INTEGER NOT NULL DEFAULT 0,     -- wrong guesses; the code dies after 5
  expires_at TEXT    NOT NULL,
  used_at    TEXT,
  created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_password_resets_user ON password_resets(user_id, created_at);

-- Sliding-window counters for login failures and reset requests (key = "login:email", "reset-ip:1.2.3.4", ...).
CREATE TABLE rate_limits (
  key        TEXT    NOT NULL,
  created_at INTEGER NOT NULL                -- unix seconds
);
CREATE INDEX idx_rate_limits ON rate_limits(key, created_at);

-- Where new-order and contact-form alerts are sent (falls back to contact_email when empty).
INSERT INTO settings (key, value) VALUES ('notification_email', '') ON CONFLICT(key) DO NOTHING;
