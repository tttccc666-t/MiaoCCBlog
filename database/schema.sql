PRAGMA journal_mode = WAL;

CREATE TABLE IF NOT EXISTS site (
    id INTEGER PRIMARY KEY CHECK(id = 1),
    base_url TEXT NOT NULL,
    config TEXT NOT NULL,
    links TEXT NOT NULL,
    updated_at INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS admin (
    id INTEGER PRIMARY KEY CHECK(id = 1),
    username TEXT NOT NULL,
    password TEXT NOT NULL,
    entrance TEXT NOT NULL,
    must_change INTEGER NOT NULL DEFAULT 1,
    version INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE COLLATE NOCASE,
    title TEXT NOT NULL,
    body TEXT NOT NULL,
    summary TEXT NOT NULL DEFAULT '',
    cover TEXT NOT NULL DEFAULT '',
    category TEXT NOT NULL,
    pinned INTEGER NOT NULL DEFAULT 0,
    comments_enabled INTEGER NOT NULL DEFAULT 1,
    status TEXT NOT NULL CHECK(status IN ('published','draft')),
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    published_at INTEGER,
    deleted_at INTEGER,
    revision INTEGER NOT NULL DEFAULT 1
);

CREATE INDEX IF NOT EXISTS posts_feed ON posts(status, deleted_at, published_at DESC, id DESC);
CREATE VIEW IF NOT EXISTS published_posts AS
    SELECT * FROM posts WHERE status = 'published' AND deleted_at IS NULL
        AND published_at <= CAST(strftime('%s','now') AS INTEGER);

CREATE TABLE IF NOT EXISTS post_tags (
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    tag TEXT NOT NULL COLLATE NOCASE,
    PRIMARY KEY(post_id, tag)
);
CREATE INDEX IF NOT EXISTS tag_lookup ON post_tags(tag);

CREATE TABLE IF NOT EXISTS messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER REFERENCES posts(id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    url TEXT NOT NULL DEFAULT '',
    message TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','approved','hidden')),
    created_at INTEGER NOT NULL,
    reply TEXT NOT NULL DEFAULT '',
    replied_at INTEGER
);
CREATE INDEX IF NOT EXISTS messages_thread ON messages(post_id, status, id DESC);
CREATE INDEX IF NOT EXISTS messages_review ON messages(status, id DESC);

CREATE TABLE IF NOT EXISTS likes (
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    visitor TEXT NOT NULL,
    PRIMARY KEY(post_id, visitor)
);

CREATE TABLE IF NOT EXISTS limits (
    key TEXT PRIMARY KEY,
    expires_at INTEGER NOT NULL,
    hits INTEGER NOT NULL
);
