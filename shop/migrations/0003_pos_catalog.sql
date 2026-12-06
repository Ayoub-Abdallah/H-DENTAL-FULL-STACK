-- Catalogue published from the H Dental POS.
-- pos_ref links a shop category to its POS category (renames in the POS follow online),
-- pos_managed marks products whose content is maintained by the POS.

ALTER TABLE categories ADD COLUMN pos_ref TEXT;
CREATE UNIQUE INDEX idx_categories_pos_ref ON categories(pos_ref) WHERE pos_ref IS NOT NULL;

ALTER TABLE brands ADD COLUMN pos_ref TEXT;
CREATE UNIQUE INDEX idx_brands_pos_ref ON brands(pos_ref) WHERE pos_ref IS NOT NULL;

ALTER TABLE products ADD COLUMN pos_managed INTEGER NOT NULL DEFAULT 0;
