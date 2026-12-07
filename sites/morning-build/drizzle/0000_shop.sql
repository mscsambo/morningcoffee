CREATE TABLE menu_categories (
    slug TEXT PRIMARY KEY,
    name_en TEXT NOT NULL,
    name_km TEXT NOT NULL,
    is_drink INTEGER NOT NULL CHECK (is_drink IN (0, 1))
);
--> statement-breakpoint
CREATE TABLE serving_options (
    slug TEXT PRIMARY KEY,
    name_en TEXT NOT NULL,
    name_km TEXT NOT NULL
);
--> statement-breakpoint
CREATE TABLE menu_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name_en TEXT NOT NULL,
    name_km TEXT NOT NULL,
    category TEXT NOT NULL REFERENCES menu_categories(slug),
    temperature TEXT REFERENCES serving_options(slug),
    price_cents INTEGER NOT NULL,
    small_price_cents INTEGER,
    large_price_cents INTEGER,
    sample_image TEXT,
    poster TEXT,
    active INTEGER NOT NULL CHECK (active IN (0, 1))
);
--> statement-breakpoint
CREATE UNIQUE INDEX menu_item_category_name ON menu_items(category, lower(name_en));
--> statement-breakpoint
CREATE TABLE telegram_customers (
    telegram_user_id TEXT PRIMARY KEY,
    joined_at TEXT NOT NULL,
    language TEXT CHECK (language IN ('en', 'km'))
);
--> statement-breakpoint
CREATE TABLE orders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_key TEXT NOT NULL,
    request_key TEXT NOT NULL,
    items TEXT NOT NULL,
    total_cents INTEGER NOT NULL,
    pickup_minutes INTEGER NOT NULL,
    pickup_at TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'placed' CHECK (status IN ('placed', 'accepted', 'ready', 'delivered', 'cancelled')),
    created_at TEXT NOT NULL,
    UNIQUE (customer_key, request_key)
);
--> statement-breakpoint
CREATE INDEX orders_customer_history ON orders(customer_key, id DESC);
--> statement-breakpoint
CREATE TABLE admin_login_attempts (
    window_key TEXT PRIMARY KEY,
    hits INTEGER NOT NULL,
    expires_at INTEGER NOT NULL
);
--> statement-breakpoint
CREATE TABLE offer_subscribers (
    chat_id TEXT PRIMARY KEY,
    subscribed INTEGER NOT NULL CHECK (subscribed IN (0, 1))
);
--> statement-breakpoint
CREATE TABLE promotions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    source_update TEXT UNIQUE,
    message TEXT NOT NULL,
    created_at TEXT NOT NULL,
    queued_at TEXT
);
--> statement-breakpoint
CREATE TABLE promotion_deliveries (
    promotion_id INTEGER NOT NULL REFERENCES promotions(id),
    chat_id TEXT NOT NULL,
    state TEXT NOT NULL DEFAULT 'pending' CHECK (state IN ('pending', 'sending', 'sent', 'failed', 'skipped')),
    updated_at TEXT NOT NULL,
    PRIMARY KEY (promotion_id, chat_id)
);
