-- QSL Desk — MySQL 8 / MariaDB 10.6+ schema
-- Dates remain YYYY-MM-DD; created_at/updated_at are UTC ISO-8601 strings.

CREATE TABLE IF NOT EXISTS address (
    id            BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    callsign      VARCHAR(32) NOT NULL,
    login_alias   VARCHAR(64) NOT NULL DEFAULT '',
    name          VARCHAR(255) NOT NULL DEFAULT '',
    addr1         VARCHAR(255) NOT NULL DEFAULT '',
    addr2         VARCHAR(255) NOT NULL DEFAULT '',
    addr3         VARCHAR(255) NOT NULL DEFAULT '',
    addr4         VARCHAR(255) NOT NULL DEFAULT '',
    country       VARCHAR(128) NOT NULL DEFAULT '',
    source        VARCHAR(16) NOT NULL DEFAULT 'manual',
    verified_at   VARCHAR(32) NULL,
    qsl_via       VARCHAR(255) NOT NULL DEFAULT '',
    invalid       TINYINT NOT NULL DEFAULT 0,
    phone         VARCHAR(60) NOT NULL DEFAULT '',
    notes         TEXT NOT NULL,
    created_at    VARCHAR(32) NOT NULL,
    updated_at    VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_address_callsign (callsign),
    KEY ix_address_active (callsign, invalid, verified_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS card_out (
    id                    BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    qso_ref               VARCHAR(64) NOT NULL,
    qso_call              VARCHAR(32) NOT NULL,
    qso_band              VARCHAR(16) NOT NULL DEFAULT '',
    qso_mode              VARCHAR(32) NOT NULL DEFAULT '',
    qso_date              VARCHAR(10) NOT NULL DEFAULT '',
    qso_snapshot_json     LONGTEXT NOT NULL,
    extra_qsos_json       LONGTEXT NULL,
    rmks_json             LONGTEXT NULL,
    callsign              VARCHAR(32) NOT NULL,
    address_id            BIGINT NULL,
    address_snapshot_json LONGTEXT NOT NULL,
    reply_scan_code       VARCHAR(64) NOT NULL,
    batch_id              VARCHAR(64) NULL,
    sent_at               VARCHAR(10) NULL,
    reply_at              VARCHAR(10) NULL,
    remind_at             VARCHAR(10) NULL,
    method                VARCHAR(16) NOT NULL DEFAULT 'direct',
    mail_scope            VARCHAR(20) NOT NULL DEFAULT '',
    mail_type             VARCHAR(20) NOT NULL DEFAULT '',
    transport             VARCHAR(20) NOT NULL DEFAULT '',
    receipt               TINYINT NOT NULL DEFAULT 0,
    weight_g              INT NOT NULL DEFAULT 20,
    postage_cents         INT NOT NULL DEFAULT 0,
    postage_group         VARCHAR(100) NOT NULL DEFAULT '',
    postage_provider      VARCHAR(32) NOT NULL DEFAULT '',
    same_envelope         TINYINT NOT NULL DEFAULT 0,
    tracking_no           VARCHAR(255) NOT NULL DEFAULT '',
    cost_cents            INT NOT NULL DEFAULT 0,
    status                VARCHAR(20) NOT NULL DEFAULT 'draft',
    notes                 TEXT NOT NULL,
    wavelog_synced_at     VARCHAR(32) NULL,
    wavelog_sync_error    VARCHAR(1000) NOT NULL DEFAULT '',
    created_at            VARCHAR(32) NOT NULL,
    updated_at            VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_card_out_reply_code (reply_scan_code),
    KEY ix_card_out_status (status, remind_at),
    KEY ix_card_out_callsign (callsign),
    KEY ix_card_out_batch (batch_id),
    KEY ix_card_out_qso (qso_ref),
    KEY ix_card_out_tracking (tracking_no),
    CONSTRAINT fk_card_out_address FOREIGN KEY (address_id) REFERENCES address (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS card_in (
    id                 BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    callsign           VARCHAR(32) NOT NULL,
    recv_date          VARCHAR(10) NOT NULL,
    method             VARCHAR(20) NOT NULL DEFAULT 'direct',
    tracking_no        VARCHAR(255) NOT NULL DEFAULT '',
    envelope_photo     VARCHAR(500) NOT NULL DEFAULT '',
    card_out_id        BIGINT NULL,
    matched_by         VARCHAR(16) NOT NULL DEFAULT 'manual',
    raw_scan           VARCHAR(1000) NOT NULL DEFAULT '',
    wavelog_synced     TINYINT NOT NULL DEFAULT 0,
    wavelog_sync_error VARCHAR(1000) NOT NULL DEFAULT '',
    notes              TEXT NOT NULL,
    created_at         VARCHAR(32) NOT NULL,
    updated_at         VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_card_in_callsign (callsign),
    KEY ix_card_in_date (recv_date),
    KEY ix_card_in_tracking (tracking_no),
    UNIQUE KEY ux_card_in_card_out (card_out_id),
    CONSTRAINT fk_card_in_card_out FOREIGN KEY (card_out_id) REFERENCES card_out (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS card_in_item (
    id          BIGINT NOT NULL AUTO_INCREMENT,
    card_in_id  BIGINT NOT NULL,
    qso_ref     VARCHAR(64) NOT NULL DEFAULT '',
    callsign    VARCHAR(32) NOT NULL,
    band        VARCHAR(16) NOT NULL DEFAULT '',
    mode        VARCHAR(32) NOT NULL DEFAULT '',
    qso_date    VARCHAR(10) NOT NULL DEFAULT '',
    created_at  VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_card_in_item_in (card_in_id),
    CONSTRAINT fk_card_in_item_in FOREIGN KEY (card_in_id) REFERENCES card_in (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS card_in_card_out (
    card_in_id  BIGINT NOT NULL,
    card_out_id BIGINT NOT NULL,
    created_at  VARCHAR(32) NOT NULL,
    PRIMARY KEY (card_in_id, card_out_id),
    UNIQUE KEY ux_card_in_card_out_out (card_out_id),
    CONSTRAINT fk_cico_in FOREIGN KEY (card_in_id) REFERENCES card_in (id) ON DELETE CASCADE,
    CONSTRAINT fk_cico_out FOREIGN KEY (card_out_id) REFERENCES card_out (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mailing_batch (
    id          BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    code        VARCHAR(64) NOT NULL,
    title       VARCHAR(255) NOT NULL DEFAULT '',
    note        TEXT NOT NULL,
    status      VARCHAR(16) NOT NULL DEFAULT 'open',
    created_at  VARCHAR(32) NOT NULL,
    updated_at  VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_mailing_batch_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mailing_batch_card (
    batch_id    BIGINT NOT NULL,
    card_out_id BIGINT NOT NULL,
    created_at  VARCHAR(32) NOT NULL,
    PRIMARY KEY (batch_id, card_out_id),
    UNIQUE KEY ux_mailing_batch_card (card_out_id),
    CONSTRAINT fk_mbc_batch FOREIGN KEY (batch_id) REFERENCES mailing_batch (id) ON DELETE CASCADE,
    CONSTRAINT fk_mbc_card FOREIGN KEY (card_out_id) REFERENCES card_out (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eb_card (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    serial        VARCHAR(40) NOT NULL UNIQUE,
    callsign      VARCHAR(40) NOT NULL,
    location      VARCHAR(255) NOT NULL DEFAULT '',
    qso_date      VARCHAR(20) NOT NULL DEFAULT '',
    time_on       VARCHAR(20) NOT NULL DEFAULT '',
    time_utc      VARCHAR(20) NOT NULL DEFAULT '',
    mode          VARCHAR(40) NOT NULL DEFAULT '',
    band          VARCHAR(40) NOT NULL DEFAULT '',
    notes         TEXT NOT NULL,
    template_id   VARCHAR(64) NOT NULL DEFAULT '',
    created_at    VARCHAR(40) NOT NULL,
    updated_at    VARCHAR(40) NOT NULL,
    INDEX ix_eb_card_callsign (callsign),
    INDEX ix_eb_card_serial (serial)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS print_job (
    id           BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    kind         VARCHAR(16) NOT NULL DEFAULT 'card_out',
    payload_json LONGTEXT NOT NULL,
    printer      VARCHAR(255) NOT NULL DEFAULT '',
    status       VARCHAR(16) NOT NULL DEFAULT 'queued',
    attempts     INT NOT NULL DEFAULT 0,
    last_error   VARCHAR(1000) NOT NULL DEFAULT '',
    created_at   VARCHAR(32) NOT NULL,
    printed_at   VARCHAR(32) NULL,
    updated_at   VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_print_job_queue (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_user (
    id            BIGINT NOT NULL AUTO_INCREMENT,
    callsign      VARCHAR(32) NOT NULL,
    name          VARCHAR(255) NOT NULL DEFAULT '',
    password_hash VARCHAR(255) NOT NULL,
    is_admin      TINYINT NOT NULL DEFAULT 0,
    role          VARCHAR(16) NOT NULL DEFAULT 'operator',
    created_at    VARCHAR(32) NOT NULL,
    updated_at    VARCHAR(32) NOT NULL,
    last_login_at VARCHAR(32) NULL,
    wavelog_url   VARCHAR(255) NOT NULL DEFAULT '',
    wavelog_token VARCHAR(255) NOT NULL DEFAULT '',
    station_callsign VARCHAR(64) NOT NULL DEFAULT '',
    station_name  VARCHAR(255) NOT NULL DEFAULT '',
    station_addr1 VARCHAR(255) NOT NULL DEFAULT '',
    station_addr2 VARCHAR(255) NOT NULL DEFAULT '',
    station_addr3 VARCHAR(255) NOT NULL DEFAULT '',
    station_addr4 VARCHAR(255) NOT NULL DEFAULT '',
    station_country VARCHAR(100) NOT NULL DEFAULT '',
    station_postcode VARCHAR(40) NOT NULL DEFAULT '',
    station_grid VARCHAR(20) NOT NULL DEFAULT '',
    print_settings_json TEXT NULL,
    public_qsl_enabled TINYINT NOT NULL DEFAULT 1,
    public_eyeball_enabled TINYINT NOT NULL DEFAULT 0,
    public_faces_json LONGTEXT NULL,
    public_qsl_notice LONGTEXT NULL,
    public_eyeball_notice LONGTEXT NULL,
    public_postcard_enabled TINYINT NOT NULL DEFAULT 0,
    public_postcard_notice LONGTEXT NULL,
    group_id BIGINT NOT NULL DEFAULT 0,
    email VARCHAR(255) NOT NULL DEFAULT '',
    notify_email VARCHAR(255) NOT NULL DEFAULT '',
    smtp_enabled TINYINT NOT NULL DEFAULT 0,
    smtp_host VARCHAR(255) NOT NULL DEFAULT '',
    smtp_port INT NOT NULL DEFAULT 587,
    smtp_secure VARCHAR(16) NOT NULL DEFAULT 'tls',
    smtp_user VARCHAR(255) NOT NULL DEFAULT '',
    smtp_pass VARCHAR(255) NOT NULL DEFAULT '',
    smtp_from VARCHAR(255) NOT NULL DEFAULT '',
    smtp_from_name VARCHAR(255) NOT NULL DEFAULT 'QSL Desk',
    invite_quota INT NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY ux_app_user_callsign (callsign)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `setting` (
    `key`      VARCHAR(64) NOT NULL,
    `value`    TEXT NOT NULL,
    updated_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `event` (
    id            BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    ts            VARCHAR(32) NOT NULL,
    kind       VARCHAR(64) NOT NULL,
    entity     VARCHAR(32) NOT NULL DEFAULT '',
    entity_id  VARCHAR(64) NOT NULL DEFAULT '',
    message    VARCHAR(1000) NOT NULL DEFAULT '',
    data_json  LONGTEXT NOT NULL,
    PRIMARY KEY (id),
    KEY ix_event_ts (ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempt (
    id BIGINT NOT NULL AUTO_INCREMENT,
    ip VARCHAR(64) NOT NULL,
    ts VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_login_attempt_ip (ip, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS qsl_request (
    id              BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id   BIGINT NOT NULL,
    token           VARCHAR(64) NOT NULL,
    callsign        VARCHAR(64) NOT NULL,
    address_json    LONGTEXT NOT NULL,
    qso_json        LONGTEXT NOT NULL,
    kind            VARCHAR(16) NOT NULL DEFAULT 'qsl',
    template_id     VARCHAR(64) NOT NULL DEFAULT '',
    eyeball_json    LONGTEXT NULL,
    postcard_json   LONGTEXT NULL,
    status          VARCHAR(16) NOT NULL DEFAULT 'pending',
    note            VARCHAR(1000) NOT NULL DEFAULT '',
    admin_note      VARCHAR(1000) NOT NULL DEFAULT '',
    card_ids_json   TEXT NOT NULL,
    print_job_id    BIGINT NULL,
    print_job_ids_json TEXT NULL,
    source_ip       VARCHAR(64) NOT NULL DEFAULT '',
    created_at      VARCHAR(32) NOT NULL,
    reviewed_at     VARCHAR(32) NULL,
    reviewed_by     BIGINT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_qsl_request_token (token),
    KEY ix_qsl_request_owner (owner_user_id, status, id),
    KEY ix_qsl_request_ip (source_ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permission_group (
    id BIGINT NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    owner_user_id BIGINT NOT NULL,
    wavelog_url VARCHAR(255) NOT NULL DEFAULT '',
    wavelog_token VARCHAR(255) NOT NULL DEFAULT '',
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_permission_group_owner (owner_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registration_code (
    id BIGINT NOT NULL AUTO_INCREMENT,
    email VARCHAR(255) NOT NULL DEFAULT '',
    code_hash VARCHAR(255) NOT NULL,
    kind VARCHAR(16) NOT NULL DEFAULT 'invite',
    role VARCHAR(16) NOT NULL DEFAULT 'operator',
    expires_at VARCHAR(32) NOT NULL,
    used_at VARCHAR(32) NULL,
    source_ip VARCHAR(64) NOT NULL DEFAULT '',
    created_by BIGINT NOT NULL DEFAULT 0,
    created_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_registration_code_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS inventory_log (
    id BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    face_id VARCHAR(64) NOT NULL,
    face_name VARCHAR(80) NOT NULL DEFAULT '',
    delta INT NOT NULL,
    stock_before INT NOT NULL,
    stock_after INT NOT NULL,
    reason VARCHAR(32) NOT NULL DEFAULT '',
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_by BIGINT NOT NULL DEFAULT 0,
    created_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_inventory_log_owner (owner_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS rmks_entry (
    id BIGINT NOT NULL AUTO_INCREMENT,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    icon VARCHAR(32) NOT NULL DEFAULT '★',
    text VARCHAR(200) NOT NULL,
    kind VARCHAR(16) NOT NULL DEFAULT 'normal',
    calendar VARCHAR(16) NOT NULL DEFAULT 'solar',
    start_month INT NOT NULL DEFAULT 0,
    start_day INT NOT NULL DEFAULT 0,
    end_month INT NOT NULL DEFAULT 0,
    end_day INT NOT NULL DEFAULT 0,
    start_at VARCHAR(32) NOT NULL DEFAULT '',
    end_at VARCHAR(32) NOT NULL DEFAULT '',
    enabled TINYINT NOT NULL DEFAULT 1,
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_rmks_kind (kind, enabled),
    KEY ix_rmks_owner (owner_user_id, enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 模板数据独立表（schema 23）
CREATE TABLE IF NOT EXISTS qsl_template (
    id VARCHAR(64) NOT NULL,
    owner_user_id BIGINT NOT NULL DEFAULT 0,
    kind VARCHAR(8) NOT NULL DEFAULT 'qsl',
    name VARCHAR(120) NOT NULL DEFAULT '',
    image VARCHAR(255) NOT NULL DEFAULT '',
    font VARCHAR(255) NOT NULL DEFAULT '',
    width_mm DECIMAL(7,1) NOT NULL DEFAULT 140,
    height_mm DECIMAL(7,1) NOT NULL DEFAULT 90,
    multi_qso TINYINT NOT NULL DEFAULT 0,
    qso_count INT NOT NULL DEFAULT 1,
    auto_direction VARCHAR(10) NOT NULL DEFAULT 'vertical',
    auto_gap DECIMAL(5,1) NOT NULL DEFAULT 12,
    blank_width DECIMAL(5,1) NOT NULL DEFAULT 84,
    is_default TINYINT NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (id),
    KEY ix_qsl_template_owner (owner_user_id, kind, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qsl_template_field (
    template_id VARCHAR(64) NOT NULL,
    field_key VARCHAR(32) NOT NULL,
    x DECIMAL(6,2) NOT NULL DEFAULT 0,
    y DECIMAL(6,2) NOT NULL DEFAULT 0,
    size DECIMAL(6,2) NOT NULL DEFAULT 10,
    align VARCHAR(10) NOT NULL DEFAULT 'left',
    PRIMARY KEY (template_id, field_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS qsl_template_widget (
    template_id VARCHAR(64) NOT NULL,
    widget_id VARCHAR(64) NOT NULL,
    type VARCHAR(16) NOT NULL DEFAULT 'text',
    field_key VARCHAR(32) NOT NULL DEFAULT '',
    x DECIMAL(6,2) NOT NULL DEFAULT 0,
    y DECIMAL(6,2) NOT NULL DEFAULT 0,
    size DECIMAL(6,2) NOT NULL DEFAULT 14,
    width DECIMAL(6,2) NOT NULL DEFAULT 30,
    height DECIMAL(6,2) NOT NULL DEFAULT 10,
    size_mm DECIMAL(6,2) NOT NULL DEFAULT 10,
    text VARCHAR(255) NOT NULL DEFAULT '',
    qso_index INT NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (template_id, widget_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS postcard_template (
    owner_user_id BIGINT NOT NULL,
    name VARCHAR(120) NOT NULL DEFAULT '',
    orientation VARCHAR(10) NOT NULL DEFAULT 'landscape',
    width_mm DECIMAL(7,1) NOT NULL DEFAULT 150,
    height_mm DECIMAL(7,1) NOT NULL DEFAULT 100,
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (owner_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS postcard_template_element (
    owner_user_id BIGINT NOT NULL,
    element_id VARCHAR(64) NOT NULL,
    type VARCHAR(16) NOT NULL DEFAULT 'field',
    field_key VARCHAR(32) NOT NULL DEFAULT '',
    x DECIMAL(6,2) NOT NULL DEFAULT 0,
    y DECIMAL(6,2) NOT NULL DEFAULT 0,
    size DECIMAL(6,2) NOT NULL DEFAULT 9,
    width DECIMAL(6,2) NOT NULL DEFAULT 20,
    height DECIMAL(6,2) NOT NULL DEFAULT 8,
    align VARCHAR(10) NOT NULL DEFAULT 'left',
    spacing DECIMAL(5,2) NOT NULL DEFAULT 0,
    text VARCHAR(255) NOT NULL DEFAULT '',
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (owner_user_id, element_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
