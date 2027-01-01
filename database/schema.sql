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

-- Additive migrations, safe for an installation with existing posts and sessions.
CREATE TABLE IF NOT EXISTS post_aliases (
    slug TEXT PRIMARY KEY COLLATE NOCASE,
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS aliases_by_post ON post_aliases(post_id);

CREATE TABLE IF NOT EXISTS post_versions (
    post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE,
    revision INTEGER NOT NULL,
    title TEXT NOT NULL,
    saved_at INTEGER NOT NULL,
    snapshot TEXT NOT NULL,
    PRIMARY KEY(post_id,revision)
);

CREATE TABLE IF NOT EXISTS work_copies (
    token TEXT PRIMARY KEY,
    post_id INTEGER REFERENCES posts(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    saved_at INTEGER NOT NULL,
    snapshot TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS copies_by_post ON work_copies(post_id,saved_at DESC);

CREATE TABLE IF NOT EXISTS images (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    path TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    alt TEXT NOT NULL DEFAULT '',
    width INTEGER NOT NULL,
    height INTEGER NOT NULL,
    bytes INTEGER NOT NULL,
    created_at INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kind TEXT NOT NULL CHECK(kind IN ('moment','page')),
    title TEXT NOT NULL,
    slug TEXT NOT NULL COLLATE NOCASE,
    body TEXT NOT NULL,
    cards TEXT NOT NULL DEFAULT '[]',
    cover TEXT NOT NULL DEFAULT '',
    position INTEGER NOT NULL DEFAULT 0,
    published_at INTEGER,
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    deleted_at INTEGER,
    revision INTEGER NOT NULL DEFAULT 1,
    UNIQUE(kind,slug)
);
CREATE INDEX IF NOT EXISTS entries_active ON entries(kind,deleted_at,published_at DESC);
CREATE VIEW IF NOT EXISTS public_entries AS
    SELECT * FROM entries WHERE deleted_at IS NULL AND published_at <= CAST(strftime('%s','now') AS INTEGER);

-- A private working copy never changes the public row or its publication time.
CREATE TABLE IF NOT EXISTS entry_versions (
    entry_id INTEGER NOT NULL REFERENCES entries(id) ON DELETE CASCADE,
    revision INTEGER NOT NULL,
    title TEXT NOT NULL,
    saved_at INTEGER NOT NULL,
    snapshot TEXT NOT NULL,
    PRIMARY KEY(entry_id,revision)
);
CREATE TABLE IF NOT EXISTS entry_copies (
    token TEXT PRIMARY KEY,
    kind TEXT NOT NULL CHECK(kind IN ('moment','page')),
    entry_id INTEGER REFERENCES entries(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    saved_at INTEGER NOT NULL,
    snapshot TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS copies_by_entry ON entry_copies(kind,entry_id,saved_at DESC);

CREATE TABLE IF NOT EXISTS daily_views (
    day TEXT NOT NULL,
    section TEXT NOT NULL,
    target INTEGER NOT NULL DEFAULT 0,
    views INTEGER NOT NULL DEFAULT 1,
    PRIMARY KEY(day,section,target)
);

-- Short-lived, pseudonymous counts. No page, user agent or referrer is
-- associated with a visitor token. Other dimensions are aggregated separately.
CREATE TABLE IF NOT EXISTS daily_addresses (
    day TEXT NOT NULL,
    token TEXT NOT NULL,
    country TEXT NOT NULL,
    region TEXT NOT NULL,
    views INTEGER NOT NULL DEFAULT 1,
    last_seen INTEGER NOT NULL,
    PRIMARY KEY(day,token)
) WITHOUT ROWID;
CREATE INDEX IF NOT EXISTS recent_addresses ON daily_addresses(last_seen);

CREATE TABLE IF NOT EXISTS daily_breakdowns (
    day TEXT NOT NULL,
    dimension TEXT NOT NULL,
    bucket TEXT NOT NULL,
    views INTEGER NOT NULL DEFAULT 1,
    PRIMARY KEY(day,dimension,bucket)
) WITHOUT ROWID;

CREATE TABLE IF NOT EXISTS second_factor (
    admin_id INTEGER PRIMARY KEY REFERENCES admin(id) ON DELETE CASCADE,
    secret TEXT NOT NULL,
    last_step INTEGER NOT NULL,
    enabled_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS backup_codes (
    code_hash TEXT PRIMARY KEY,
    admin_id INTEGER NOT NULL REFERENCES second_factor(admin_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS image_focus (
    image_id INTEGER PRIMARY KEY REFERENCES images(id) ON DELETE CASCADE,
    x INTEGER NOT NULL CHECK(x BETWEEN 0 AND 100),
    y INTEGER NOT NULL CHECK(y BETWEEN 0 AND 100)
);
CREATE VIEW IF NOT EXISTS image_info AS
    SELECT i.*,COALESCE(f.x,50) AS x,COALESCE(f.y,CASE WHEN i.height>i.width THEN 21 ELSE 50 END) AS y
    FROM images i LEFT JOIN image_focus f ON f.image_id=i.id;

-- Browser bookmarks only reveal the login page. These tokens cannot establish a session.
CREATE TABLE IF NOT EXISTS studio_bookmarks (
    digest TEXT PRIMARY KEY,
    version INTEGER NOT NULL,
    expires_at INTEGER NOT NULL
);

-- Only the encrypted Gemini credential is stored here. The local decryption key
-- stays outside the public directory and outside database snapshots.
CREATE TABLE IF NOT EXISTS gemini_config (
    id INTEGER PRIMARY KEY CHECK(id = 1),
    revision INTEGER NOT NULL,
    model TEXT NOT NULL,
    voice TEXT NOT NULL,
    daily_limit INTEGER NOT NULL CHECK(daily_limit BETWEEN 1 AND 1000),
    paused INTEGER NOT NULL CHECK(paused IN (0,1)),
    credential TEXT NOT NULL DEFAULT ''
);
CREATE TABLE IF NOT EXISTS gemini_usage (
    day TEXT PRIMARY KEY,
    calls INTEGER NOT NULL DEFAULT 0,
    completed INTEGER NOT NULL DEFAULT 0,
    tokens INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS series (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    slug TEXT NOT NULL UNIQUE COLLATE NOCASE,
    title TEXT NOT NULL,
    summary TEXT NOT NULL DEFAULT '',
    cover TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','ongoing','complete')),
    pinned INTEGER NOT NULL DEFAULT 0,
    updated_at INTEGER NOT NULL,
    deleted_at INTEGER,
    revision INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS series_posts (
    post_id INTEGER PRIMARY KEY REFERENCES posts(id) ON DELETE CASCADE,
    series_id INTEGER NOT NULL REFERENCES series(id) ON DELETE CASCADE,
    position INTEGER NOT NULL CHECK(position>0),
    UNIQUE(series_id,position)
);
CREATE TABLE IF NOT EXISTS series_aliases (
    slug TEXT PRIMARY KEY COLLATE NOCASE,
    series_id INTEGER NOT NULL REFERENCES series(id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS series_alias_target ON series_aliases(series_id);

-- The public directory, search, feeds and chapter links all obey the post publication clock.
CREATE VIEW IF NOT EXISTS public_series AS
    SELECT s.id,s.slug,s.title,s.summary,s.cover,s.status,s.pinned,
        count(*) AS total,max(p.published_at) AS published_at,
        max(s.updated_at,max(p.updated_at),max(p.published_at)) AS modified_at
    FROM series s JOIN series_posts c ON c.series_id=s.id
    JOIN published_posts p ON p.id=c.post_id
    WHERE s.status<>'draft' AND s.deleted_at IS NULL
    GROUP BY s.id;

-- A review key is shown once. Saving the post or changing the account invalidates prior grants.
CREATE TABLE IF NOT EXISTS post_reviews (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    post_id INTEGER NOT NULL UNIQUE REFERENCES posts(id) ON DELETE CASCADE,
    revision INTEGER NOT NULL,
    admin_version INTEGER NOT NULL,
    digest TEXT NOT NULL UNIQUE,
    expires_at INTEGER NOT NULL
);
CREATE VIEW IF NOT EXISTS active_reviews AS
    SELECT r.* FROM post_reviews r
    JOIN posts p ON p.id=r.post_id AND p.revision=r.revision
    JOIN admin a ON a.id=1 AND a.version=r.admin_version
    WHERE p.deleted_at IS NULL AND r.expires_at>CAST(strftime('%s','now') AS INTEGER)
        AND (p.status='draft' OR p.published_at>CAST(strftime('%s','now') AS INTEGER));

CREATE TABLE IF NOT EXISTS file_links (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    url TEXT NOT NULL,
    title TEXT NOT NULL DEFAULT '',
    note TEXT NOT NULL DEFAULT '',
    listed INTEGER NOT NULL DEFAULT 0 CHECK(listed IN (0,1)),
    pinned INTEGER NOT NULL DEFAULT 0 CHECK(pinned IN (0,1)),
    created_at INTEGER NOT NULL,
    updated_at INTEGER NOT NULL,
    revision INTEGER NOT NULL DEFAULT 1
);
CREATE UNIQUE INDEX IF NOT EXISTS file_links_token ON file_links(substr(url,-32));
CREATE INDEX IF NOT EXISTS file_links_public ON file_links(listed,pinned DESC,updated_at DESC,id DESC);
