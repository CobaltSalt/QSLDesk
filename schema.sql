-- QSL Desk schema (SQLite 3.35+)
-- 日期字段为本地日期 YYYY-MM-DD；created_at/updated_at 为 UTC ISO-8601。
-- 所有连接都必须启用 PRAGMA foreign_keys = ON。

PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS address (
    id            INTEGER PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    callsign      TEXT    NOT NULL COLLATE NOCASE,
    name          TEXT    NOT NULL DEFAULT '',
    addr1         TEXT    NOT NULL DEFAULT '',
    addr2         TEXT    NOT NULL DEFAULT '',
    addr3         TEXT    NOT NULL DEFAULT '',
    addr4         TEXT    NOT NULL DEFAULT '',
    country       TEXT    NOT NULL DEFAULT '',
    source        TEXT    NOT NULL DEFAULT 'manual'
                  CHECK (source IN ('manual', 'qso', 'import', 'demo', 'other')),
    verified_at   TEXT,
    qsl_via       TEXT    NOT NULL DEFAULT '',
    invalid       INTEGER NOT NULL DEFAULT 0 CHECK (invalid IN (0, 1)),
    phone         TEXT    NOT NULL DEFAULT '',
    notes         TEXT    NOT NULL DEFAULT '',
    created_at    TEXT    NOT NULL,
    updated_at    TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_address_callsign ON address (callsign);
CREATE INDEX IF NOT EXISTS ix_address_active ON address (callsign, invalid, verified_at DESC);

CREATE TABLE IF NOT EXISTS card_out (
    id                    INTEGER PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    qso_ref               TEXT    NOT NULL,
    qso_call              TEXT    NOT NULL,
    qso_band              TEXT    NOT NULL DEFAULT '',
    qso_mode              TEXT    NOT NULL DEFAULT '',
    qso_date              TEXT    NOT NULL DEFAULT '',
    qso_snapshot_json     TEXT    NOT NULL DEFAULT '{}',
    extra_qsos_json       TEXT    NOT NULL DEFAULT '[]',
    rmks_json             TEXT    NOT NULL DEFAULT '',
    callsign              TEXT    NOT NULL COLLATE NOCASE,
    address_id            INTEGER REFERENCES address (id) ON DELETE SET NULL,
    address_snapshot_json TEXT    NOT NULL DEFAULT '{}',
    reply_scan_code       TEXT    NOT NULL UNIQUE,
    batch_id              TEXT,
    sent_at               TEXT,
    reply_at              TEXT,
    remind_at             TEXT,
    method                TEXT    NOT NULL DEFAULT 'direct'
                          CHECK (method IN ('direct', 'bureau', 'manager', 'electronic', 'other')),
    mail_scope            TEXT    NOT NULL DEFAULT ''   -- international/domestic；国内时 transport 强制为空
                          CHECK (mail_scope IN ('', 'domestic', 'international')),
    mail_type             TEXT    NOT NULL DEFAULT ''
                          CHECK (mail_type IN ('', 'ordinary', 'registered')),
    transport             TEXT    NOT NULL DEFAULT ''
                          CHECK (transport IN ('', 'air', 'surface')),
    receipt               INTEGER NOT NULL DEFAULT 0
                          CHECK (receipt IN (0, 1)),
    weight_g              INTEGER NOT NULL DEFAULT 20,
    postage_cents         INTEGER NOT NULL DEFAULT 0,
    postage_group         TEXT    NOT NULL DEFAULT '',
    postage_provider      TEXT    NOT NULL DEFAULT '',
    same_envelope         INTEGER NOT NULL DEFAULT 0
                          CHECK (same_envelope IN (0, 1)),
    tracking_no           TEXT    NOT NULL DEFAULT '',   -- 国内物流编码/挂号/快递；国际平信可空
    cost_cents            INTEGER NOT NULL DEFAULT 0,
    status                TEXT    NOT NULL DEFAULT 'draft'
                          CHECK (status IN ('draft', 'printed', 'sent', 'replied', 'returned', 'cancelled')),
    notes                 TEXT    NOT NULL DEFAULT '',
    wavelog_synced_at     TEXT,
    wavelog_sync_error    TEXT    NOT NULL DEFAULT '',
    created_at            TEXT    NOT NULL,
    updated_at            TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_card_out_status ON card_out (status, remind_at);
CREATE INDEX IF NOT EXISTS ix_card_out_callsign ON card_out (callsign);
CREATE INDEX IF NOT EXISTS ix_card_out_batch ON card_out (batch_id);
CREATE UNIQUE INDEX IF NOT EXISTS ux_card_out_active_qso
    ON card_out (qso_ref) WHERE status NOT IN ('returned', 'cancelled');

CREATE TABLE IF NOT EXISTS card_in (
    id                 INTEGER PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    callsign           TEXT    NOT NULL COLLATE NOCASE,
    recv_date          TEXT    NOT NULL,
    method             TEXT    NOT NULL DEFAULT 'direct'
                       CHECK (method IN ('direct', 'bureau', 'manager', 'electronic', 'hand', 'other')),
    tracking_no        TEXT    NOT NULL DEFAULT '',      -- 来信物流编码，可空
    envelope_photo     TEXT    NOT NULL DEFAULT '',
    card_out_id        INTEGER REFERENCES card_out (id) ON DELETE SET NULL,
    matched_by         TEXT    NOT NULL DEFAULT 'manual'
                       CHECK (matched_by IN ('qr', 'manual', 'callsign', 'import')),
    raw_scan           TEXT    NOT NULL DEFAULT '',
    wavelog_synced     INTEGER NOT NULL DEFAULT 0 CHECK (wavelog_synced IN (0, 1)),
    wavelog_sync_error TEXT    NOT NULL DEFAULT '',
    notes              TEXT    NOT NULL DEFAULT '',
    created_at         TEXT    NOT NULL,
    updated_at         TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_card_in_callsign ON card_in (callsign);
CREATE INDEX IF NOT EXISTS ix_card_in_date ON card_in (recv_date DESC);
CREATE UNIQUE INDEX IF NOT EXISTS ux_card_in_card_out
    ON card_in (card_out_id) WHERE card_out_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS card_in_item (
    id          INTEGER PRIMARY KEY,
    card_in_id  INTEGER NOT NULL REFERENCES card_in (id) ON DELETE CASCADE,
    qso_ref     TEXT    NOT NULL DEFAULT '',
    callsign    TEXT    NOT NULL,
    band        TEXT    NOT NULL DEFAULT '',
    mode        TEXT    NOT NULL DEFAULT '',
    qso_date    TEXT    NOT NULL DEFAULT '',
    created_at  TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_card_in_item_in ON card_in_item (card_in_id);
CREATE UNIQUE INDEX IF NOT EXISTS ux_card_in_item_qso
    ON card_in_item (card_in_id, qso_ref) WHERE qso_ref <> '';

-- 一个收卡记录可以关联多张发出的卡（同批次/同物流编码一起寄回）
CREATE TABLE IF NOT EXISTS card_in_card_out (
    card_in_id  INTEGER NOT NULL REFERENCES card_in (id) ON DELETE CASCADE,
    card_out_id INTEGER NOT NULL REFERENCES card_out (id) ON DELETE CASCADE,
    created_at  TEXT    NOT NULL,
    PRIMARY KEY (card_in_id, card_out_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_card_in_card_out_out ON card_in_card_out (card_out_id);
CREATE INDEX IF NOT EXISTS ix_card_out_tracking ON card_out (tracking_no);
CREATE INDEX IF NOT EXISTS ix_card_in_tracking ON card_in (tracking_no);

-- 交寄批次：去邮局时打印一张汇总单
CREATE TABLE IF NOT EXISTS mailing_batch (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    code        TEXT    NOT NULL UNIQUE,
    title       TEXT    NOT NULL DEFAULT '',
    note        TEXT    NOT NULL DEFAULT '',
    status      TEXT    NOT NULL DEFAULT 'open'
                CHECK (status IN ('open', 'submitted')),
    created_at  TEXT    NOT NULL,
    updated_at  TEXT    NOT NULL
);
CREATE TABLE IF NOT EXISTS mailing_batch_card (
    batch_id    INTEGER NOT NULL REFERENCES mailing_batch (id) ON DELETE CASCADE,
    card_out_id INTEGER NOT NULL REFERENCES card_out (id) ON DELETE CASCADE,
    created_at  TEXT    NOT NULL,
    PRIMARY KEY (batch_id, card_out_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_mailing_batch_card ON mailing_batch_card (card_out_id);

CREATE TABLE IF NOT EXISTS eb_card (
    id            INTEGER PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    serial        TEXT    NOT NULL UNIQUE,
    callsign      TEXT    NOT NULL COLLATE NOCASE,
    location      TEXT    NOT NULL DEFAULT '',
    qso_date      TEXT    NOT NULL DEFAULT '',
    time_on       TEXT    NOT NULL DEFAULT '',
    time_utc      TEXT    NOT NULL DEFAULT '',
    mode          TEXT    NOT NULL DEFAULT '',
    band          TEXT    NOT NULL DEFAULT '',
    notes         TEXT    NOT NULL DEFAULT '',
    template_id   TEXT    NOT NULL DEFAULT '',
    created_at    TEXT    NOT NULL,
    updated_at    TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_eb_card_callsign ON eb_card (callsign);
CREATE INDEX IF NOT EXISTS ix_eb_card_serial ON eb_card (serial);

CREATE TABLE IF NOT EXISTS print_job (
    id           INTEGER PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    kind         TEXT    NOT NULL DEFAULT 'card_out'
                 CHECK (kind IN ('card_out', 'reprint', 'test')),
    payload_json TEXT    NOT NULL,
    printer      TEXT    NOT NULL DEFAULT '',
    status       TEXT    NOT NULL DEFAULT 'queued'
                 CHECK (status IN ('queued', 'printed', 'cancelled')),
    attempts     INTEGER NOT NULL DEFAULT 0,
    last_error   TEXT    NOT NULL DEFAULT '',
    created_at   TEXT    NOT NULL,
    printed_at   TEXT,
    updated_at   TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_print_job_queue ON print_job (status, id);

CREATE TABLE IF NOT EXISTS app_user (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    callsign      TEXT    NOT NULL UNIQUE,
    login_alias   TEXT    NOT NULL DEFAULT '',
    name          TEXT    NOT NULL DEFAULT '',
    password_hash TEXT    NOT NULL,
    is_admin      INTEGER NOT NULL DEFAULT 0 CHECK (is_admin IN (0, 1)),
    role          TEXT    NOT NULL DEFAULT 'operator' CHECK (role IN ('admin', 'operator', 'viewer')),
    created_at    TEXT    NOT NULL,
    updated_at    TEXT    NOT NULL,
    last_login_at TEXT,
    wavelog_url   TEXT    NOT NULL DEFAULT '',
    wavelog_token TEXT    NOT NULL DEFAULT '',
    station_callsign TEXT NOT NULL DEFAULT '',
    station_name  TEXT    NOT NULL DEFAULT '',
    station_addr1 TEXT    NOT NULL DEFAULT '',
    station_addr2 TEXT    NOT NULL DEFAULT '',
    station_addr3 TEXT    NOT NULL DEFAULT '',
    station_addr4 TEXT    NOT NULL DEFAULT '',
    station_country TEXT  NOT NULL DEFAULT '',
    station_postcode TEXT NOT NULL DEFAULT '',
    station_grid TEXT NOT NULL DEFAULT '',
    print_settings_json TEXT NOT NULL DEFAULT '',
    public_qsl_enabled INTEGER NOT NULL DEFAULT 1,
    public_eyeball_enabled INTEGER NOT NULL DEFAULT 0,
    public_faces_json TEXT NOT NULL DEFAULT '',
    public_qsl_notice TEXT NOT NULL DEFAULT '',
    public_eyeball_notice TEXT NOT NULL DEFAULT '',
    public_postcard_enabled INTEGER NOT NULL DEFAULT 0,
    public_postcard_notice TEXT NOT NULL DEFAULT '',
    group_id INTEGER NOT NULL DEFAULT 0,
    email TEXT NOT NULL DEFAULT '',
    notify_email TEXT NOT NULL DEFAULT '',
    smtp_enabled INTEGER NOT NULL DEFAULT 0,
    smtp_host TEXT NOT NULL DEFAULT '',
    smtp_port INTEGER NOT NULL DEFAULT 587,
    smtp_secure TEXT NOT NULL DEFAULT 'tls',
    smtp_user TEXT NOT NULL DEFAULT '',
    smtp_pass TEXT NOT NULL DEFAULT '',
    smtp_from TEXT NOT NULL DEFAULT '',
    smtp_from_name TEXT NOT NULL DEFAULT 'QSL Desk',
    invite_quota INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS setting (
    key        TEXT PRIMARY KEY,
    value      TEXT NOT NULL DEFAULT '',
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS event (
    id            INTEGER PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    ts            TEXT NOT NULL,
    kind       TEXT NOT NULL,
    entity     TEXT NOT NULL DEFAULT '',
    entity_id  TEXT NOT NULL DEFAULT '',
    message    TEXT NOT NULL DEFAULT '',
    data_json  TEXT NOT NULL DEFAULT '{}'
);
CREATE INDEX IF NOT EXISTS ix_event_ts ON event (ts DESC);

CREATE TABLE IF NOT EXISTS login_attempt (
    id  INTEGER PRIMARY KEY,
    ip  TEXT NOT NULL,
    ts  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_login_attempt_ip ON login_attempt (ip, ts);

CREATE TABLE IF NOT EXISTS qsl_request (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id   INTEGER NOT NULL,
    token           TEXT    NOT NULL UNIQUE,
    callsign        TEXT    NOT NULL,
    address_json    TEXT    NOT NULL DEFAULT '{}',
    qso_json        TEXT    NOT NULL DEFAULT '[]',
    kind            TEXT    NOT NULL DEFAULT 'qsl',
    template_id     TEXT    NOT NULL DEFAULT '',
    eyeball_json    TEXT    NOT NULL DEFAULT '{}',
    postcard_json   TEXT    NOT NULL DEFAULT '{}',
    status          TEXT    NOT NULL DEFAULT 'pending'
                    CHECK (status IN ('pending', 'approved', 'rejected')),
    note            TEXT    NOT NULL DEFAULT '',
    admin_note      TEXT    NOT NULL DEFAULT '',
    card_ids_json   TEXT    NOT NULL DEFAULT '[]',
    print_job_id    INTEGER,
    print_job_ids_json TEXT NOT NULL DEFAULT '[]',
    source_ip       TEXT    NOT NULL DEFAULT '',
    created_at      TEXT    NOT NULL,
    reviewed_at     TEXT,
    reviewed_by     INTEGER
);
CREATE INDEX IF NOT EXISTS ix_qsl_request_owner ON qsl_request (owner_user_id, status, id DESC);
CREATE INDEX IF NOT EXISTS ix_qsl_request_ip ON qsl_request (source_ip, created_at);


CREATE TABLE IF NOT EXISTS permission_group (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    name          TEXT    NOT NULL,
    owner_user_id INTEGER NOT NULL,
    wavelog_url   TEXT    NOT NULL DEFAULT '',
    wavelog_token TEXT    NOT NULL DEFAULT '',
    created_at    TEXT    NOT NULL,
    updated_at    TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_permission_group_owner ON permission_group (owner_user_id);

CREATE TABLE IF NOT EXISTS registration_code (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    email      TEXT NOT NULL DEFAULT '',
    code_hash  TEXT NOT NULL,
    kind       TEXT NOT NULL DEFAULT 'invite',
    role       TEXT NOT NULL DEFAULT 'operator',
    expires_at TEXT NOT NULL,
    used_at    TEXT,
    source_ip  TEXT NOT NULL DEFAULT '',
    created_by INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_registration_code_created ON registration_code (created_at);
CREATE TABLE IF NOT EXISTS inventory_log (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    face_id       TEXT    NOT NULL,
    face_name     TEXT    NOT NULL DEFAULT '',
    delta         INTEGER NOT NULL,
    stock_before  INTEGER NOT NULL,
    stock_after   INTEGER NOT NULL,
    reason        TEXT    NOT NULL DEFAULT '',
    note          TEXT    NOT NULL DEFAULT '',
    created_by    INTEGER NOT NULL DEFAULT 0,
    created_at    TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_inventory_log_owner ON inventory_log (owner_user_id, created_at);
CREATE TABLE IF NOT EXISTS rmks_entry (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    icon       TEXT    NOT NULL DEFAULT '★',
    text       TEXT    NOT NULL,
    kind       TEXT    NOT NULL DEFAULT 'normal',
    calendar   TEXT    NOT NULL DEFAULT 'solar',
    start_month INTEGER NOT NULL DEFAULT 0,
    start_day   INTEGER NOT NULL DEFAULT 0,
    end_month   INTEGER NOT NULL DEFAULT 0,
    end_day     INTEGER NOT NULL DEFAULT 0,
    start_at   TEXT    NOT NULL DEFAULT '',
    end_at     TEXT    NOT NULL DEFAULT '',
    enabled    INTEGER NOT NULL DEFAULT 1,
    created_at TEXT    NOT NULL,
    updated_at TEXT    NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_rmks_kind ON rmks_entry (kind, enabled);
CREATE INDEX IF NOT EXISTS ix_rmks_owner ON rmks_entry (owner_user_id, enabled);

-- 模板数据独立表（schema 23）
CREATE TABLE IF NOT EXISTS qsl_template (
    id            TEXT PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    kind          TEXT NOT NULL DEFAULT 'qsl',
    name          TEXT NOT NULL DEFAULT '',
    image         TEXT NOT NULL DEFAULT '',
    font          TEXT NOT NULL DEFAULT '',
    width_mm      REAL NOT NULL DEFAULT 140,
    height_mm     REAL NOT NULL DEFAULT 90,
    multi_qso     INTEGER NOT NULL DEFAULT 0,
    qso_count     INTEGER NOT NULL DEFAULT 1,
    auto_direction TEXT NOT NULL DEFAULT 'vertical',
    auto_gap      REAL NOT NULL DEFAULT 12,
    blank_width   REAL NOT NULL DEFAULT 84,
    is_default    INTEGER NOT NULL DEFAULT 0,
    sort_order    INTEGER NOT NULL DEFAULT 0,
    created_at    TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_qsl_template_owner ON qsl_template (owner_user_id, kind, sort_order);
CREATE TABLE IF NOT EXISTS qsl_template_field (
    template_id TEXT NOT NULL,
    field_key   TEXT NOT NULL,
    x           REAL NOT NULL DEFAULT 0,
    y           REAL NOT NULL DEFAULT 0,
    size        REAL NOT NULL DEFAULT 10,
    align       TEXT NOT NULL DEFAULT 'left',
    PRIMARY KEY (template_id, field_key)
);
CREATE TABLE IF NOT EXISTS qsl_template_widget (
    template_id TEXT NOT NULL,
    widget_id   TEXT NOT NULL,
    type        TEXT NOT NULL DEFAULT 'text',
    field_key   TEXT NOT NULL DEFAULT '',
    x           REAL NOT NULL DEFAULT 0,
    y           REAL NOT NULL DEFAULT 0,
    size        REAL NOT NULL DEFAULT 14,
    width       REAL NOT NULL DEFAULT 30,
    height      REAL NOT NULL DEFAULT 10,
    size_mm     REAL NOT NULL DEFAULT 10,
    text        TEXT NOT NULL DEFAULT '',
    qso_index   INTEGER NOT NULL DEFAULT 0,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (template_id, widget_id)
);
CREATE TABLE IF NOT EXISTS postcard_template (
    owner_user_id INTEGER PRIMARY KEY,
    name          TEXT NOT NULL DEFAULT '',
    orientation   TEXT NOT NULL DEFAULT 'landscape',
    width_mm      REAL NOT NULL DEFAULT 150,
    height_mm     REAL NOT NULL DEFAULT 100,
    created_at    TEXT NOT NULL,
    updated_at    TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS postcard_template_element (
    owner_user_id INTEGER NOT NULL,
    element_id   TEXT NOT NULL,
    type         TEXT NOT NULL DEFAULT 'field',
    field_key    TEXT NOT NULL DEFAULT '',
    x            REAL NOT NULL DEFAULT 0,
    y            REAL NOT NULL DEFAULT 0,
    size         REAL NOT NULL DEFAULT 9,
    width        REAL NOT NULL DEFAULT 20,
    height       REAL NOT NULL DEFAULT 8,
    align        TEXT NOT NULL DEFAULT 'left',
    spacing      REAL NOT NULL DEFAULT 0,
    text         TEXT NOT NULL DEFAULT '',
    sort_order   INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (owner_user_id, element_id)
);
