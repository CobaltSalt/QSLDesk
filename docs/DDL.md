# 数据模型与 DDL

权威文件是 SQLite 的 [`schema.sql`](../schema.sql) 和 MySQL 的 [`schema.mysql.sql`](../schema.mysql.sql)。应用启动时执行 `CREATE TABLE IF NOT EXISTS`，并对 `setting` 补默认值；SQLite 建议开启 WAL，MySQL 使用 InnoDB / utf8mb4。

## 设计要点

- **`card_out` = 一个 QSO = 一张卡 = 一个回邮二维码**。一个批次 `batch_id` 可以包含多个 QSO（同一次操作创建），但RETURN 标签按卡各带自己的码，避免扫码歧义。
- **地址复制**：同地址不同呼号用地址簿复制生成独立行；当前不是联动地址组。
- **地址快照**：`address_snapshot_json` 保存发卡时的地址，后续改地址簿不会影响已寄出的标签。
- **QSO 快照**：`qso_snapshot_json` 保存 Wavelog 返回的原始对象；即使 Wavelog 里 QSO 被改/删，发卡记录仍然可读。
- **`overdue` 不落库**：`status='sent' AND remind_at < today` 时 UI 显示超期。这样不需要定时任务，也不会状态漂移。
- **退信置无效**：`markReturned` 会把 `card_out.status` 设为 `returned`，并把 `address.invalid=1`。同一 QSO 可以换新地址重发；`ux_card_out_active_qso` 只约束非 `returned/cancelled` 的记录。
- **收卡唯一**：一个 `card_out` 最多对应一条 `card_in`（`card_in.card_out_id` 部分唯一索引 + `card_in_card_out.card_out_id` 唯一索引），重复扫码会被拒绝。
- **同批次/同物流编码多卡**：`card_in_card_out` 允许一条收卡关联多张发出的卡；`tracking_no` 不是唯一字段，一个物流编码可覆盖多张卡。
- **同呼号多地址**：`address.callsign` 没有唯一约束，同一呼号可存多条地址；退信只置被退那条为无效。
- **一信多卡**：`card_in_item` 记录信封里的每张卡；`qso_ref` 可空，允许登记 Wavelog 里没有的卡。
- **打印任务**：只存标签数据 JSON，不存 PNG。浏览器打印页按 `payload.geometry` 的毫米尺寸排版。

## 状态机

### 发卡 `card_out.status`

```
draft ──打印任务确认──> printed ──标记寄出──> sent ──收到回卡──> replied
  │                        │                    │
  └──────取消──────────────┴──> cancelled        └──退信──> returned
```

- `overdue` 是 `sent` 的展示态，不是数据库状态。
- `sent_at` 后按方式计算 `remind_at`：Direct 60 天、BURO 180 天（设置可改）。
- `mail_scope`（国际/国内）、`transport`（航空/水陆路，仅国际）、`mail_type`（平信/挂号）旧数据可为空（界面显示 —）；新建表单默认平信、运输方式默认航空；国内时 `transport` 必须为空，应用层会强制清空。界面/标签用 BURO 表示卡片局，API 内部值仍为 `bureau`。
- `address.phone` 是可选的收件人手机号；国内挂号建卡时要求已填写，并会印在TO标签地址里。
- `app_user` 存登录账户；第一个自动成为管理员，密码用 `password_hash`。
- `same_envelope=1` 表示该卡与同 `batch_id` 的卡共用一套标签/邮资；交寄批次汇总时按信封去重。
- `receipt=1` 仅允许在 `mail_type='registered'` 时使用；`weight_g` 默认 20；`postage_cents` 为估算邮资，`cost_cents` 为实际成本，`postage_group`/`postage_provider` 记录使用的规则/分组。
- `returned` 后可重新创建同一 `qso_ref` 的卡（新地址）。

### 收卡 `card_in`

没有独立状态；创建即“已登记”。`matched_by` 记录来源：

- `qr`：扫自印回邮码；
- `manual`：手动按呼号/QSO 匹配；
- `callsign`：只按呼号登记；
- `import`：预留。

### 打印 `print_job.status`

```
queued ──打印页“标记已打印”──> printed
   └────────取消────────────> cancelled
```

## 表说明

| 表 | 用途 |
|---|---|
| `address` | 地址簿；同呼号允许多条历史地址，`invalid=0` 且 `verified_at` 最新优先 |
| `card_out` | 发出的卡 / QSO / 回邮二维码 / 物流编码或物流编码 / 期限 / Wavelog 同步结果 |
| `card_in` | 收到的一封信；可关联 `card_out_id` |
| `card_in_item` | 信内卡片明细 |
| `card_in_card_out` | 一条收卡关联多张发出的卡（同批次/同物流编码） |
| `mailing_batch` | 交寄批次（去邮局的汇总单） |
| `mailing_batch_card` | 批次包含的卡 |
| `app_user` | 登录账户、角色，以及每个用户独立的 Wavelog URL/token（第一个为管理员） |
| `owner_user_id` | 地址/发卡/收卡/EB/打印/批次/事件的数据归属账户；QSL/EB 模板 JSON 也带该字段 |
| `station_*` | 每个账户独立的本台呼号、姓名、回邮地址、国家和邮编 |
| `print_settings_json` | 每个账户独立的打印方式、偏移、标签/信封规格 |
| `print_job` | 标签打印队列；payload 为标签数据 |
| `setting` | 可编辑的运行设置 |
| `event` | 操作时间线（总览/详情） |
| `login_attempt` | 登录限速（15 分钟窗口，8 次失败） |

## 完整 SQLite DDL

```sql
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS address (
    id            INTEGER PRIMARY KEY,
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
    qso_ref               TEXT    NOT NULL,
    qso_call              TEXT    NOT NULL,
    qso_band              TEXT    NOT NULL DEFAULT '',
    qso_mode              TEXT    NOT NULL DEFAULT '',
    qso_date              TEXT    NOT NULL DEFAULT '',
    qso_snapshot_json     TEXT    NOT NULL DEFAULT '{}',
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
    mail_scope            TEXT    NOT NULL DEFAULT ''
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
CREATE INDEX IF NOT EXISTS ix_card_out_mail ON card_out (mail_scope, mail_type, transport);
CREATE INDEX IF NOT EXISTS ix_card_out_batch ON card_out (batch_id);
CREATE UNIQUE INDEX IF NOT EXISTS ux_card_out_active_qso
    ON card_out (qso_ref) WHERE status NOT IN ('returned', 'cancelled');

CREATE TABLE IF NOT EXISTS card_in (
    id                 INTEGER PRIMARY KEY,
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

-- 交寄批次：去邮局时打印一张汇总单
CREATE TABLE IF NOT EXISTS mailing_batch (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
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

-- 一条收卡可以关联多张发出的卡：同批次/同物流编码一起寄回
CREATE TABLE IF NOT EXISTS card_in_card_out (
    card_in_id  INTEGER NOT NULL REFERENCES card_in (id) ON DELETE CASCADE,
    card_out_id INTEGER NOT NULL REFERENCES card_out (id) ON DELETE CASCADE,
    created_at  TEXT    NOT NULL,
    PRIMARY KEY (card_in_id, card_out_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_card_in_card_out_out
    ON card_in_card_out (card_out_id);
CREATE INDEX IF NOT EXISTS ix_card_out_tracking ON card_out (tracking_no);
CREATE INDEX IF NOT EXISTS ix_card_in_tracking ON card_in (tracking_no);

CREATE TABLE IF NOT EXISTS print_job (
    id           INTEGER PRIMARY KEY,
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
    name          TEXT    NOT NULL DEFAULT '',
    password_hash TEXT    NOT NULL,
    is_admin      INTEGER NOT NULL DEFAULT 0 CHECK (is_admin IN (0, 1)),
    role          TEXT    NOT NULL DEFAULT 'operator'
                  CHECK (role IN ('admin', 'operator', 'viewer')),
    created_at    TEXT    NOT NULL,
    updated_at    TEXT    NOT NULL,
    last_login_at TEXT,
    wavelog_url   TEXT    NOT NULL DEFAULT '',
    wavelog_token TEXT    NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS setting (
    key        TEXT PRIMARY KEY,
    value      TEXT NOT NULL DEFAULT '',
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS event (
    id         INTEGER PRIMARY KEY,
    ts         TEXT NOT NULL,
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

PRAGMA user_version = 9;
```

## 时间与日期

- `created_at` / `updated_at` / `wavelog_synced_at`：UTC ISO-8601，例如 `2026-11-20T12:34:56Z`。
- `qso_date` / `sent_at` / `reply_at` / `remind_at` / `recv_date`：日期 `YYYY-MM-DD`；默认按 UTC 生成，`config.php` 的 `timezone` 仅影响 PHP 本地显示。
- `eb_card.time_utc` 保存 EyeBall UTC 时间；旧记录的 `time_on` 原为 BJT，迁移时一次性换算为 UTC。
- 日期比较直接用字符串，SQLite 的 `YYYY-MM-DD` 字典序即日期序。

## 迁移到 PostgreSQL

数据库层同时支持 SQLite 和 MySQL 8 / MariaDB 10.6+。MySQL 场景下需要：

1. 在 192.168.100.55 建**独立**数据库 `qslmgr` 和独立用户，不复用 `wavelog`。
2. 把 `INTEGER PRIMARY KEY` 改成 `GENERATED ALWAYS AS IDENTITY` 或 `BIGSERIAL`；`TEXT` 保留。
3. 把 `CHECK` 保留；部分唯一索引语法一致。
4. 把 `Db::connect` 的 DSN 换成 `pgsql:`；`PRAGMA` 改成 `SET`。
5. `created_at` 用 `timestamptz`，`qso_date` 等仍用 `date`。
6. 重新审视 `login_attempt` 的并发限速（可用 Redis/数据库行锁）。

不建议把 QSL 表放进 Wavelog 的库：备份、升级、权限和故障域都会耦合。

## qsl_request

公开自助 QSL 申请表。

| 字段 | 说明 |
|---|---|
| `owner_user_id` | 接收申请的账号 |
| `token` | 公开申请令牌 |
| `callsign` | 申请者呼号 |
| `address_json` | 申请者填写的地址 |
| `qso_json` | 服务器核实的 QSO 快照 |
| `template_id` | 选择的 QSL 卡面 |
| `status` | pending / approved / rejected |
| `card_ids_json` | 通过后创建的发卡 ID |
| `print_job_id` | 通过后创建的第一个 QSL 打印任务 |
| `print_job_ids_json` | 按不同卡面创建的多个 QSL 打印任务 |
| `source_ip` | 提交 IP，用于限流 |

## 自助申请扩展字段

`app_user`：

| 字段 | 说明 |
|---|---|
| `public_qsl_enabled` | 是否开放 QSL 自助申请，默认 1 |
| `public_eyeball_enabled` | 是否开放 EyeBall 自助申请，默认 0 |
| `public_faces_json` | 独立公开卡面库（名称、类型、图片、绑定打印模板、仅卫星条件） |
| `public_qsl_notice` | QSL 公开申请公告 |
| `public_eyeball_notice` | EyeBall 公开申请公告 |
| `notify_email` / `email` | 通知邮箱与账户邮箱 |
| `smtp_enabled` / `smtp_*` | 个人 SMTP 覆盖项，空值回退到全局 SMTP |
| `invite_quota` | 每账户每月邀请码额度 |

公开卡面 JSON 中每条记录包含 `id`、`kind`、`name`、`template_id`、`image`、`satellite_only`。

`qsl_request`：

| 字段 | 说明 |
|---|---|
| `kind` | `qsl` / `eyeball` |
| `eyeball_json` | EyeBall 地点、日期、时间、备注 |
| `print_job_ids_json` | 按卡面创建的打印任务 |

打印任务删除采用物理删除，不保留 `cancelled` 历史记录。

## 权限组与注册

- `permission_group`：组名、组主账户、集体台 Wavelog URL/Token。
- `app_user.group_id`：账户所属权限组；`app_user.email`：注册邮箱。
- `registration_code`：邮箱验证码或一次性授权码，含角色、过期时间、使用时间、来源 IP。
- `qsl_request.postcard_json`：明信片申请留言、卡面和模板快照。

## 多 QSO 卡

- `card_out.extra_qsos_json` 保存同一张实体卡附带的额外 QSO 快照；主 QSO 仍使用原 `qso_ref`、`qso_call` 等字段，单 QSO 卡保持原行为。

## 库存记录

- `inventory_log` 保存公开卡面的库存变动：卡面 ID、变动前后数量、原因、备注和操作者。

## RMKS 寄语

- `rmks_entry` 保存寄语：`owner_user_id`（0 为系统默认）、`text`、`kind`、`calendar`、`start_month/start_day/end_month/end_day`、`enabled`。旧 `icon` 列保留用于兼容，不再使用。
- `card_out.rmks_json` 保存该卡生成时选中的寄语快照。
