-- AI assistant hosted with the shop (site chat + WhatsApp). Configured and consulted from the H Dental POS:
-- settings and knowledge base are pushed by the POS, conversations are pulled into its inbox.

CREATE TABLE assistant_settings (
  key   TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

CREATE TABLE kb_articles (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  pos_id      INTEGER UNIQUE,
  title       TEXT    NOT NULL,
  content     TEXT    NOT NULL,
  category    TEXT,
  tags        TEXT,
  is_active   INTEGER NOT NULL DEFAULT 1,
  usage_count INTEGER NOT NULL DEFAULT 0,
  updated_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE chat_conversations (
  id                       INTEGER PRIMARY KEY AUTOINCREMENT,
  token                    TEXT    NOT NULL UNIQUE,
  channel                  TEXT    NOT NULL CHECK (channel IN ('web', 'whatsapp', 'test')),
  contact_id               TEXT,                       -- WhatsApp number (wa_id)
  contact_name             TEXT,
  contact_phone            TEXT,
  status                   TEXT    NOT NULL DEFAULT 'bot' CHECK (status IN ('bot', 'human', 'closed')),
  needs_attention          INTEGER NOT NULL DEFAULT 0,
  language                 TEXT,
  messages_count           INTEGER NOT NULL DEFAULT 0,
  last_message             TEXT,
  last_message_at          TEXT,
  last_customer_message_at TEXT,
  page_url                 TEXT,
  ip_address               TEXT,
  meta                     TEXT    NOT NULL DEFAULT '{}',
  created_at               TEXT    NOT NULL DEFAULT (datetime('now')),
  updated_at               TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_chat_conversations_contact ON chat_conversations(channel, contact_id);
CREATE INDEX idx_chat_conversations_updated ON chat_conversations(updated_at);

CREATE TABLE chat_messages (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  conversation_id INTEGER NOT NULL REFERENCES chat_conversations(id) ON DELETE CASCADE,
  role            TEXT    NOT NULL CHECK (role IN ('user', 'assistant', 'agent')),
  content         TEXT    NOT NULL DEFAULT '',
  products        TEXT    NOT NULL DEFAULT '[]',
  parts           TEXT,
  tokens_in       INTEGER NOT NULL DEFAULT 0,
  tokens_out      INTEGER NOT NULL DEFAULT 0,
  latency_ms      INTEGER NOT NULL DEFAULT 0,
  external_id     TEXT,                                -- WhatsApp message id
  delivery_status TEXT,
  error           TEXT,
  author          TEXT,                                -- team member who wrote an agent message
  created_at      TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_chat_messages_conversation ON chat_messages(conversation_id, id);
CREATE UNIQUE INDEX idx_chat_messages_external ON chat_messages(external_id) WHERE external_id IS NOT NULL;

CREATE TABLE chat_demands (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  conversation_id INTEGER NOT NULL REFERENCES chat_conversations(id) ON DELETE CASCADE,
  message_id      INTEGER,
  channel         TEXT,
  type            TEXT    NOT NULL,
  query           TEXT,
  product_sku     TEXT,
  results_count   INTEGER NOT NULL DEFAULT 0,
  created_at      TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_chat_demands_conversation ON chat_demands(conversation_id);

-- Orders taken by the assistant are real shop orders, linked to their conversation.
ALTER TABLE orders ADD COLUMN source TEXT NOT NULL DEFAULT 'web';
ALTER TABLE orders ADD COLUMN conversation_id INTEGER REFERENCES chat_conversations(id) ON DELETE SET NULL;
