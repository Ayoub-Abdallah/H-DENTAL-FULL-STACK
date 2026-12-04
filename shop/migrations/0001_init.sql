-- H Dental Products — initial schema (Cloudflare D1 / SQLite)
-- Prices are stored as integers in Algerian dinars (DA).

PRAGMA foreign_keys = ON;

CREATE TABLE users (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  email         TEXT    NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT    NOT NULL,
  full_name     TEXT    NOT NULL,
  phone         TEXT,
  company       TEXT,                       -- cabinet / clinic / laboratory
  role          TEXT    NOT NULL DEFAULT 'customer' CHECK (role IN ('customer', 'admin')),
  wilaya        TEXT,
  commune       TEXT,
  address       TEXT,
  is_active     INTEGER NOT NULL DEFAULT 1,
  created_at    TEXT    NOT NULL DEFAULT (datetime('now')),
  updated_at    TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE categories (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  slug           TEXT    NOT NULL UNIQUE,
  name_fr        TEXT    NOT NULL,
  name_ar        TEXT    NOT NULL,
  name_en        TEXT    NOT NULL,
  description_fr TEXT,
  description_ar TEXT,
  description_en TEXT,
  image_key      TEXT,
  sort_order     INTEGER NOT NULL DEFAULT 0,
  is_active      INTEGER NOT NULL DEFAULT 1,
  created_at     TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE brands (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  slug        TEXT    NOT NULL UNIQUE,
  name        TEXT    NOT NULL,
  logo_key    TEXT,
  country     TEXT,
  website     TEXT,
  sort_order  INTEGER NOT NULL DEFAULT 0,
  is_active   INTEGER NOT NULL DEFAULT 1,
  created_at  TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE products (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  slug             TEXT    NOT NULL UNIQUE,
  sku              TEXT    NOT NULL UNIQUE,
  category_id      INTEGER REFERENCES categories(id) ON DELETE SET NULL,
  brand_id         INTEGER REFERENCES brands(id) ON DELETE SET NULL,
  name_fr          TEXT    NOT NULL,
  name_ar          TEXT    NOT NULL,
  name_en          TEXT    NOT NULL,
  short_fr         TEXT,
  short_ar         TEXT,
  short_en         TEXT,
  description_fr   TEXT,
  description_ar   TEXT,
  description_en   TEXT,
  specs            TEXT    NOT NULL DEFAULT '[]', -- JSON: [{ "label": {fr,ar,en}, "value": "..." }]
  price            INTEGER NOT NULL CHECK (price >= 0),
  compare_at_price INTEGER,
  stock            INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0),
  unit             TEXT,                          -- e.g. "boîte de 50", "seringue 4 g"
  image_key        TEXT,
  badge            TEXT    CHECK (badge IN ('top', 'new', 'promo') OR badge IS NULL),
  is_featured      INTEGER NOT NULL DEFAULT 0,
  is_active        INTEGER NOT NULL DEFAULT 1,
  rating           REAL    NOT NULL DEFAULT 0,
  review_count     INTEGER NOT NULL DEFAULT 0,
  sales_count      INTEGER NOT NULL DEFAULT 0,
  created_at       TEXT    NOT NULL DEFAULT (datetime('now')),
  updated_at       TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_products_category ON products(category_id);
CREATE INDEX idx_products_brand    ON products(brand_id);
CREATE INDEX idx_products_featured ON products(is_featured, is_active);

CREATE TABLE product_images (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  image_key  TEXT    NOT NULL,
  sort_order INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX idx_product_images_product ON product_images(product_id);

CREATE TABLE reviews (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  rating     INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
  comment    TEXT,
  created_at TEXT    NOT NULL DEFAULT (datetime('now')),
  UNIQUE (product_id, user_id)
);

CREATE TABLE wishlist (
  user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  created_at TEXT    NOT NULL DEFAULT (datetime('now')),
  PRIMARY KEY (user_id, product_id)
);

CREATE TABLE orders (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  number         TEXT    NOT NULL UNIQUE,
  user_id        INTEGER REFERENCES users(id) ON DELETE SET NULL,
  status         TEXT    NOT NULL DEFAULT 'pending'
                 CHECK (status IN ('pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled')),
  customer_name  TEXT    NOT NULL,
  email          TEXT,
  phone          TEXT    NOT NULL,
  company        TEXT,
  country        TEXT    NOT NULL DEFAULT 'DZ',
  wilaya         TEXT    NOT NULL,
  commune        TEXT,
  address        TEXT    NOT NULL,
  notes          TEXT,
  payment_method TEXT    NOT NULL CHECK (payment_method IN ('cod', 'bank_transfer')),
  subtotal       INTEGER NOT NULL,
  shipping_fee   INTEGER NOT NULL DEFAULT 0,
  total          INTEGER NOT NULL,
  locale         TEXT    NOT NULL DEFAULT 'fr',
  created_at     TEXT    NOT NULL DEFAULT (datetime('now')),
  updated_at     TEXT    NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX idx_orders_user   ON orders(user_id);
CREATE INDEX idx_orders_status ON orders(status);

CREATE TABLE order_items (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id   INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  product_id INTEGER REFERENCES products(id) ON DELETE SET NULL,
  sku        TEXT    NOT NULL,
  name       TEXT    NOT NULL,
  image_key  TEXT,
  unit_price INTEGER NOT NULL,
  quantity   INTEGER NOT NULL CHECK (quantity > 0),
  line_total INTEGER NOT NULL
);
CREATE INDEX idx_order_items_order ON order_items(order_id);

CREATE TABLE order_events (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id   INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  status     TEXT    NOT NULL,
  note       TEXT,
  created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE messages (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  name       TEXT    NOT NULL,
  email      TEXT    NOT NULL,
  phone      TEXT,
  subject    TEXT,
  message    TEXT    NOT NULL,
  is_read    INTEGER NOT NULL DEFAULT 0,
  created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE settings (
  key   TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

INSERT INTO settings (key, value) VALUES
  ('shipping_fee', '800'),
  ('free_shipping_threshold', '50000'),
  ('international_shipping_fee', '6500'),
  ('contact_phone', '+213 555 00 00 00'),
  ('contact_email', 'contact@hdentalproducts.dz'),
  ('contact_address', 'Alger, Algérie'),
  ('bank_details', 'RIB / CCP communiqué après confirmation de la commande.'),
  ('facebook_url', 'https://facebook.com'),
  ('instagram_url', 'https://instagram.com'),
  ('youtube_url', 'https://youtube.com');
