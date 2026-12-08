# API 契约

QSL Desk 是服务端渲染的应用，前端通过一个 JSON API 访问数据。没有公开的第三方 API 承诺；接口版本 0.1。

## 基础

- 入口：`/qsl/api.php?action=<action>`（部署在子目录时以实际路径为准）
- 所有接口都要求登录（PHP session，cookie 名 `QSLDESK`）。
- `POST` 还必须带 CSRF 头：`X-CSRF-Token: <session.csrf>`。
- 请求体：`Content-Type: application/json`。
- 响应：UTF-8 JSON。

### 成功

```json
{ "ok": true, "data": { } }
```

创建类接口通常返回 HTTP `201`，其余 `200`。

### 失败

```json
{
  "ok": false,
  "error": {
    "code": "qso_already_carded",
    "message": "该 QSO 已有活动发卡记录",
    "details": { "qso_ref": "90001", "card_out_id": 12 }
  }
}
```

| HTTP | code 示例 | 含义 |
|---|---|---|
| 400 | `validation_error`, `invalid_json`, `address_required` | 请求参数不合法 |
| 401 | `unauthorized` | 未登录或 session 过期 |
| 403 | `csrf_failed` | CSRF 头缺失/不匹配 |
| 404 | `not_found` | 资源不存在 |
| 409 | `qso_already_carded`, `already_received`, `address_invalid`, `invalid_transition` | 状态冲突 |
| 429 | `too_many_attempts` | 登录失败次数过多 |
| 502 | `wavelog_error`, `timeout`, `connection_error` | Wavelog API 失败 |
| 500 | `internal_error` | 服务器错误 |

## 认证与角色

所有 API 需要登录；POST 需要 CSRF。角色为管理员、操作员、只读。只读账户的所有 POST（改自己密码除外）统一返回 403，并记录 `security.denied`。所有用户共享业务数据。

## 认证

登录是普通 PHP 表单，不在此 API 中。登录成功后：

- session cookie `QSLDESK`（HttpOnly、SameSite=Lax、路径 `/qsl/`）；
- `GET api.php?action=session` 返回当前 `csrf` 和用户信息。

```bash
# 用 curl 时先登录拿 cookie，再从页面/ session 接口取 csrf
curl -c /tmp/qsl.cookie -X POST \
  -d '_csrf=...&action=login&password=...' \
  http://host/qsl/index.php
```

前端在 `index.php` 的 `<body data-csrf="...">` 中拿到 token，所有 POST 自动带上。

## 读接口

### `GET session`

```json
{
  "authenticated": true,
  "csrf": "…",
  "callsign": "BD3RER",
  "app": "QSL Desk",
  "version": "0.1.0",
  "demo": true,
  "public_base": "https://qsl.example.com",
  "today": "2026-11-20",
  "scan": null
}
```

### `POST qsl.template.save`

保存当前账号的 QSL 卡模板：可传 `id`（新建时为空）、`name`、`image`（`data/qsl/` 下的图片文件名）、`width_mm`、`height_mm`、`fields` 和 `widgets`。`fields` 使用 `x` / `y` 百分比、字号和对齐；QSL 模板字段包含 `time_utc`（UTC）和 `time_bjt`（BJT，UTC+8），旧 `time_on`（UTC） 字段在与 UTC/BJT 同时存在时自动移除；`widgets` 支持 `check`（对钩）、`line`（横线）、`strike`（删除线）、`block`（黑色方块）、`text`（自定义文字）、`field`（字段副本，`field` 指定字段 key）；`width`/`height` 为百分比，`size` 为字号或线粗；黑色方块使用 `size_mm` 绝对边长（默认 10 mm），打印为正方形；编辑器中不提供画布缩放/删除浮层，只能在右侧部件行修改边长。系统支持多版模板；模板按账号隔离，操作员可保存/删除自己的模板，只读账号只读。QSL/EyeBall 打印任务按卡片集合和模板去重；重复打印会复用原任务并重置为待打印，不再创建新任务；修改 QSL/EyeBall 模板会同步待打印任务。设置项 `print_offset_x_mm` / `print_offset_y_mm` 控制打印页水平/垂直微调（-20 到 20 mm）；QSL 每张一页，偏移只在固定页框内裁切；打印队列接口返回当前偏移，预览不应用偏移，实际打印应用。`print.reprint` 创建独立重打任务，`print.jobs.delete` 批量删除打印任务。

### `POST qsl.template.delete` `{ "id": "qsl1" }`

管理员删除一版 QSL 卡模板。

### `POST qsl.print` `{ "ids": [12], "template_id": "qsl1" }`

创建 QSL 卡打印任务，返回 `mode = "qsl_card"`；`template_id` 不传时使用默认模板。每张卡按模板尺寸输出，只打印文字，不打印模板图片。模板未配置时返回 409。

### EyeBall 卡接口

- `GET eb.list?q=&limit=&offset=`：EyeBall 卡列表。
- `GET eb.get?id=`：单张 EyeBall 卡。
- `POST eb.create`：`{ "callsign": "JA1ABC", "location": "Tokyo", "qso_date": "2026-10-12", "time_on": "12:34", "template_id": "eb1", "notes": "" }`；自动生成 `EYEBALL-YYYYMMDD-XXXX` 编号，不写入 Wavelog。
- `POST eb.delete`：`{ "id": 1 }`。
- `POST eb.print`：`{ "ids": [1], "template_id": "eb1" }`，生成 `mode = "eb_card"` 打印任务；不传时使用记录选择的模板。
- `POST eb.template.save`（可传 `id`/`name`）：保存独立 EyeBall 卡模板（支持多版），字段结构与 QSL 模板相同。
- `POST eb.template.delete`：`{ "id": "eb1" }`，删除一版 EyeBall 模板。

### `POST events.clear`

管理员清空全部操作动态，返回 `{ "cleared": 12 }`。非管理员返回 403。

### `GET dashboard`

```json
{
  "today": "2026-11-20",
  "counts": {
    "draft": 3, "printed": 1, "sent": 8, "replied": 12, "returned": 1,
    "cancelled": 0, "overdue": 2, "incoming_year": 14, "sent_year": 26
  },
  "overdue": [ { "id": 1, "qso_call": "DL1ABC", "days_left": -48, "...": "..." } ],
  "due_soon": [],
  "recent_out": [],
  "is_admin": true,
  "recent_in": [],
  "events": [ { "ts": "2026-11-18T09:21:00Z", "message": "登记收卡 W1AW" } ],
  "demo": true,
  "wavelog_configured": false,
  "public_base": "http://example/qsl"
}
```

`overdue` / `due_soon` 中的发卡对象带 `status_effective`、`status_text`、`is_overdue`、`days_out`、`days_left`。

### `GET qsos.list`

转发到 Wavelog `GET /api/v2/qso`。

| 参数 | 说明 |
|---|---|
| `callsign` | 精确呼号；大小写不敏感 |
| `band` | 例如 `20m` |
| `mode` | 例如 `FT8` |
| `since` / `until` | `YYYY-MM-DD` |
| `limit` | 最近 N 条（覆盖分页） |
| `page` / `per_page` | 分页，默认 1 / 25 |

```json
{
  "data": [
    { "id": "90001", "call": "JA1ABC", "band": "20m", "mode": "FT8",
      "qso_date": "2026-10-12", "time_on": "1203", "gridsquare": "PM95",
      "name": "Taro Yamada", "qth": "…", "raw": { } }
  ],
  "meta": { "page": 1, "per_page": 25, "total": 12, "has_more": false },
  "source": "demo"
}
```

`source` 为 `wavelog` 或 `demo`。`raw` 是 Wavelog 原始对象，前端不展示，发卡时作为快照保存。

### `GET qsos.get&id=<qso_id>`

单个 QSO，结构同上。

### `GET lookup&callsign=<call>`

发卡/收卡页的聚合查询：

```json
{
  "callsign": "JA1ABC",
  "addresses": [ { "id": 1, "name": "Taro Yamada", "...": "..." } ],
  "cards_out": [ { "id": 12, "status": "sent", "...": "..." } ],
  "cards_in": [],
  "qsos": [ { "id": "90001", "call": "JA1ABC" } ],
  "wavelog_error": "",
  "suggestion": { "name": "Taro Yamada", "addr1": "…", "addr3": "Tokyo", "country": "Japan" },
  "demo": true
}
```

`wavelog_error` 非空表示 Wavelog 暂时不可达，但本地地址/发卡仍可用。

### `GET addresses.list`

| 参数 | 说明 |
|---|---|
| `q` | 呼号/姓名/国家模糊匹配 |
| `include_invalid` | `1` 时包含无效地址 |

返回 `{ "items": [...] }`。每条带 `used_count`（被发卡引用次数）。

### `GET addresses.get&id=<id>`

单条地址。

### `GET cards.out.list`

| 参数 | 说明 |
|---|---|
| `q` | 呼号 / QSO / 物流编码模糊匹配 |
| `status` | `draft,printed,sent,replied,returned,cancelled`，逗号分隔 |
| `overdue` | `1` 只看超期 |
| `mail_scope` | `international` / `domestic` |
| `transport` | `air` / `surface`（仅国际） |
| `mail_type` | `ordinary` / `registered` |
| `limit` / `offset` | 默认 100 / 0 |

```json
{
  "items": [
    {
      "id": 12, "qso_ref": "90001", "qso_call": "JA1ABC",
      "qso_band": "20m", "qso_mode": "FT8", "qso_date": "2026-10-12",
      "status": "sent", "status_effective": "sent", "status_text": "已寄出",
      "method": "direct", "mail_scope": "international", "transport": "air", "mail_type": "ordinary",
      "mail_scope_text": "国际", "transport_text": "航空", "mail_type_text": "平信",
      "receipt": 0, "receipt_text": "", "weight_g": 20, "postage_cents": 0,
      "sent_at": "2026-10-14", "remind_at": "2026-12-13",
      "reply_at": null, "tracking_no": "RR123456789CN",
      "reply_scan_code": "QSL1-HKER-QZ04",
      "days_out": 37, "days_left": 23, "is_overdue": false, "has_reply": false,
      "address": { "name": "Taro Yamada", "addr1": "…", "country": "Japan" },
      "qso": { "id": "90001", "call": "JA1ABC" },
      "wavelog_synced_at": "2026-10-14T…Z", "wavelog_sync_error": ""
    }
  ],
  "total": 1, "limit": 100, "offset": 0, "today": "2026-11-20"
}
```

### 同物流编码多卡

`card_out.tracking_no` 和 `card_in.tracking_no` 都不是唯一字段：同一个挂号/快递物流编码可以覆盖多张卡。收卡时 `scan.resolve` 会返回 `related_cards`，前端可勾选其中多张；`cards.in.create` 传 `card_out_ids` 时按显式选择登记，传单个 `card_out_id` 时仍可按 `batch_id` + `tracking_no` 自动关联。关联写入 `card_in_card_out`。删除收卡时按关联恢复所有相关发卡。

### `GET cards.out.get&id=<id>`

发卡详情，额外带 `incoming`（关联收卡）和 `events`（最近 20 条）。

### `GET cards.in.list&q=&limit=`

```json
{
  "items": [
    { "id": 3, "callsign": "W1AW", "recv_date": "2026-11-18",
      "method": "direct", "card_out_id": 11, "matched_by": "qr",
      "item_count": 1, "card_count": 1, "wavelog_synced": 1, "wavelog_sync_error": "" }
  ],
  "total": 1
}
```

### `GET cards.in.get&id=<id>`

带 `items`（信内 QSO 明细）、`cards_out`（关联的多张发卡）和 `card_out`（主发卡，兼容字段）。

### `GET print.jobs&limit=50&offset=0&q=呼号或任务编号`

打印任务列表，按 id 倒序；每项带 `queue_no`（从 1 开始的当前队列序号）。

### `GET print.job&id=<id>`

任务详情，`payload` 形如（国际标签的 `mail_lines` / 国家 / 电话前缀会使用英文）。标签任务会保存 `label_profile`；信封任务是 `mode=envelope`，保存 `envelope`：

```json
{
  "version": 1,
  "geometry": { "width_mm": 75, "height_mm": 50, "dpi": 203, "width_px": 600, "height_px": 400 },
  "labels": [
    { "kind": "dest", "call": "JA1ABC", "name": "Taro Yamada",
      "address_lines": ["...", "TEL 138..."], "country": "JAPAN", "mail_lines": ["INTERNATIONAL", "AIR", "REGISTERED", "ACK"], "qso_lines": ["20m FT8 · 2026-10-12", "QSO #90001"],
      "method": "DIRECT", "via": "JARL bureau", "return_lines": ["BD3RER", "China"],
      "code": "QSL1-HKER-QZ04", "qr_payload": "" },
    { "kind": "reply", "call": "BD3RER", "qr_payload": "http://.../qsl/s.php?c=QSL1-HKER-QZ04", "...": "..." }
  ]
}
```

### 从 Wavelog 拉取 QSL 状态

- `POST cards.out.pullQsl`：`{ "id": 1 }`，读取该 QSO 的 `qsl_sent` / `qsl_rcvd`，必要时把本地卡改为 sent/replied；不反向写 Wavelog。
- `POST cards.out.pullAllQsl`：批量拉取所有未取消的卡，返回 updated/failed。

### 交寄批次

- `GET batches.list`：批次列表。
- `GET batches.get&id=<id>`：批次详情，含 `cards` 和 `summary`（`card_count` / `envelope_count` / 邮资合计 / 挂号回执件数 / 国家 / 物流编码）。
- `POST batches.create`：`{ "card_ids": [1,2,3], "title": "...", "note": "..." }`。**只有 `status=printed` 的卡可以加入**；同一张卡只能在一个未删除批次中。
- `POST batches.record`：`{ "id": 1, "sent_at": "2026-11-21", "groups": [{ "card_ids": [1,2], "tracking_no": "..." }] }`。同信封的卡放一个 group；登记后整批标记寄出并回写 Wavelog qsl_sent。
- `POST batches.delete`：`{ "id": 1 }` 删除批次（不会删除发卡）。

同信封的多张卡在 `summary` 里按 `envelope_count` 算 1 件，邮资/成本只计一次。

### `POST cards.out.recalcPostage`

重新按当前规则估算一张卡；`{ "id": 12, "update_cost": false }`。会更新 `postage_cents` / `postage_group` / `postage_provider`，并在 `cost_cents=0` 时填入估算值。

### `POST cards.out.recalcAllPostage`

批量重算所有未取消的卡，返回 `updated` 和 `failed`。用于新邮资规则上线后或旧卡 `postage_cents` 为 0 的情况。

### `POST postage.quote`

按当前邮资规则估算。请求：

```json
{
  "scope": "international",
  "transport": "air",
  "mail_type": "registered",
  "receipt": true,
  "weight_g": 20,
  "country": "Japan",
  "dxcc": "339"
}
```

- 地址国家/地区和州/省优先从 Wavelog API v2 Lookup 读取（`lookup:read`）；QSO 对象本身不保证包含 `country/state`。地址快照保存后以地址簿为准。
- `dxcc` 可以是名称或数字；数字需要在规则 provider 的 `dxcc_countries` 里映射，或直接配置分组 `dxcc` 数组。
- 返回 `amount_cents`、`breakdown`、`group`、`group_name`、`matched_by`、`provider` 等。
- 默认规则为中国邮政公开函件参考资费（2019 国际表 + 国内基本资费）；实际以邮局称重/当日资费为准。
- 国内自动忽略 `transport`；`receipt` 只在挂号时计费。

### 账户

- `GET accounts.list`：管理员账户列表（不含密码哈希）。
- `POST accounts.create`：`{ "callsign": "BD3RER", "name": "...", "password": "...", "is_admin": false }`。
- `POST accounts.update`：`{ "id": 2, "callsign": "...", "name": "...", "is_admin": true, "password": "" }`；密码留空不改。
- `POST accounts.delete`：`{ "id": 2 }`；不能删除自己或最后一个管理员。
- `POST account.changePassword`：`{ "current_password": "...", "new_password": "...", "confirm_password": "..." }`。
- `GET account.print`：当前账户的打印方式、偏移、标签/信封规格。
- `POST account.print.save`：保存当前账户的个人打印设置。
- `GET account.station`：当前账户的本台信息。
- `POST account.station.save`：保存当前账户本台信息（呼号、姓名、回邮地址、国家、邮编）。
- `GET account.wavelog`：当前账户的个人 Wavelog 配置（URL、脱敏 Key、是否演示）。
- `GET system.overview`：管理员系统概览（账户、数据量、审计、权限）。
- `POST system.impersonate`：管理员 `{ "id": 2 }` 一键登录普通账户。
- `POST system.stopImpersonate`：恢复管理员会话。
- `POST account.wavelog.save`：`{ "url": "https://...", "token": "wl2_..." }`；token 留空保持原值，`clear_token=true` 清空。每个账户独立。
- 第一个账户在安装时自动设为管理员；之后只有管理员能管理账户。

### `GET settings.get`

返回 `settings`、`postage`、`geometry`、`wavelog`（当前账户个人配置，只给脱敏 token 和 URL）、`app`、`can_write`。不返回密码哈希或完整 token。所有登录角色可读；个人 Wavelog 通过 `account.wavelog.save` 修改。

## 写接口

### `POST addresses.save`

```json
{
  "id": 1,
  "callsign": "JA1ABC",
  "name": "Taro Yamada",
  "addr1": "2-1-1 Nishishinjuku",
  "addr2": "Shinjuku-ku",
  "addr3": "Tokyo 160-0023",
  "addr4": "",
  "country": "Japan",
  "phone": "13800000000",
  "qsl_via": "JARL bureau",
  "verified": true,
  "invalid": false,
  "notes": ""
}
```

`id` 省略则新增。返回地址对象，HTTP `201`。

### `POST addresses.delete` `{ "id": 1 }`

被发卡引用时返回 `409 address_in_use`；可改为标记 `invalid`。

### `POST addresses.import` `{ "csv": "..." }`

CSV 表头：`callsign,name,addr1,addr2,addr3,addr4,country,qsl_via,notes`。同呼号已有有效地址则更新，否则新增。

```json
{ "created": 3, "updated": 1, "skipped": 0 }
```

> `method` 的内部值仍是 `bureau`（兼容已有数据），界面、标签和徽章统一显示 **BURO**（卡片局）。API 也接受 `buro` 作为 `bureau` 的别名。

### `POST cards.out.create`

```json
{
  "qsos": [
    {
      "id": "90001",
      "call": "JA1ABC",
      "band": "20m",
      "mode": "FT8",
      "qso_date": "2026-10-12"
    }
  ],
  "address_id": 1,
  "method": "direct",
  "mail_scope": "international",
  "mail_type": "registered",
  "transport": "air",
  "receipt": true,
  "weight_g": 20,
  "postage_cents": 2600,
  "postage_group": "第一组",
  "postage_provider": "CN",
  "cost_cents": 2600,
  "same_envelope": false,
  "tracking_no": "1234567890123",
  "notes": "",
  "print_kinds": ["dest", "from", "reply"],
  "create_print": true,
  "create_envelope": false
}
```

- `method` 内部值 `bureau` 在界面/标签显示为 **BURO**。
- 标记顺序：`mail_scope`（国际/国内）→ `transport`（航空/水陆路，仅国际）→ `mail_type`（平信/挂号）。
- `mail_scope`：`international` / `domestic` / 空；`transport`：`air` / `surface` / 空；`mail_type`：`ordinary` / `registered` / 空。
- 新建界面要求选择 `mail_scope`；`mail_type` 默认 `ordinary`（平信），不再提供空值选项。
- 如果 `mail_scope=domestic`，后端会强制把 `transport` 置空（国内只有平信/挂号）；`receipt=true` 仅在 `mail_type=registered` 时有效。
- `create_envelope=true`（仅信封模式）会在建卡后生成一个信封任务，`envelope_note` 为条码框备注；同一 `batch_id` 的多 QSO 只生成 1 封。
- `same_envelope=true`：`qsos` 必须是同一呼号，创建多张卡共用 `batch_id`；标签只生成一套，信封按 `batch_id` 只生成 1 封；收卡按批次一并回卡。用户显式传 `card_out_ids` 时可只选其中多张。
- `weight_g` 默认 20；不传 `postage_cents` 时后端会按当前邮资规则自动估算。`cost_cents` 是实际成本，留空/0 时默认使用估算邮资。
- `tracking_no` 可以是国内物流编码、挂号/快递物流编码；国际平信没有可查物流编码时留空，之后再补。
- `print_kinds` 可为 `[]`（只建记录，不建打印任务），也可选 `dest`（TO 收件）、`from`（FROM 发信）、`reply`（RETURN 回邮）任意组合。
- `qsos` 至少 1 个；一批必须同一个呼号。
- 地址二选一：`address_id`，或 `address` 对象（会保存/更新地址簿）。
- 没有地址返回 `400 address_required`。
- `print_kinds`：`dest` / `from` / `reply` 的任意组合，或空数组（不建打印任务）。
- 返回：

```json
{
  "batch_id": "B20261120-5CBE58",
  "cards": [ { "id": 12, "reply_scan_code": "QSL1-HKER-QZ04", "status": "draft", "...": "..." } ],
  "print_job": { "id": 8, "status": "queued", "label_count": 2, "...": "..." }
}
```

重复 QSO 返回 `409 qso_already_carded`，`details` 带已有 `card_out_id`。

### `POST cards.out.markSent`

```json
{ "id": 12, "sent_at": "2026-11-20", "method": "direct", "tracking_no": "1234567890123", "cost_cents": 1200 }
```

`tracking_no` 可填国内物流编码、挂号/快递物流编码，国际平信可空；也可以同时传 `mail_scope`/`mail_type`/`transport` 修正标记。计算 `remind_at`（Direct 60 / BURO 180），状态置 `sent`，并始终回写 Wavelog `qsl_sent=Y`。回写失败只在 `sync_warning` 中提示，不改变本地状态。

### `POST cards.out.batchSent`

```json
{ "batch_id": "B20261120-5CBE58", "sent_at": "2026-11-20" }
```

对批次内所有卡执行 `markSent`。

### `POST cards.out.markReplied`

```json
{ "id": 12, "reply_at": "2026-12-01", "sync": true }
```

不创建 `card_in`，只改状态；适合“只记回卡，不登记信封”。

### `POST cards.out.markReturned`

```json
{ "id": 12, "reason": "地址不详" }
```

状态 `returned`，关联 `address.invalid=1`。

### `POST cards.out.cancel` `{ "id": 12 }`

只能取消 `draft` / `printed`。

### `POST cards.out.sync` `{ "id": 12 }`

手动重试 Wavelog 回写。失败返回 `502`，错误详情在 `error.details` 或消息中。

### `POST cards.out.reprint`

```json
{ "id": 12, "print_kinds": ["reply"], "profile": "L75x50" }
```

补打指定内容（`dest` / `from` / `reply`，不传则按设置页默认）。`profile` 指定标签规格 key（如 `L75x50`），不传使用默认规格。创建 `kind=reprint` 的新打印任务并返回 `{ "card": {...}, "print_job": {...} }`。

### `POST cards.out.update`

登记/修改寄出后的信息：

```json
{
  "id": 12,
  "tracking_no": "1234567890123",
  "method": "direct",
  "mail_scope": "domestic",
  "mail_type": "ordinary",
  "transport": "",
  "receipt": false,
  "weight_g": 20,
  "cost_cents": 1200,
  "notes": "国内平信，物流编码在回执上"
}
```

只改提交的字段（包括 `mail_scope` / `mail_type` / `transport` / `receipt` / `weight_g`）。修改这些邮件标记或重量后会自动重算邮资；若已寄出且改了 `method`，会按新方式重算 `remind_at`。这是给“寄出后才拿到物流编码”用的，不改变 `status`。

### `POST scan.resolve`

```json
{ "code": "http://example/qsl/s.php?c=QSL1-HKER-QZ04" }
```

接受完整 URL、`QSL:CODE`、纯短码。命中：

```json
{
  "matched": true,
  "code": "QSL1-HKER-QZ04",
  "already_received": false,
  "card": { "id": 12, "qso_call": "JA1ABC", "status": "sent", "...": "..." },
  "incoming": null,
  "related_cards": [
    { "id": 13, "qso_ref": "90003", "qso_call": "W1AW", "tracking_no": "SHIP-ONE", "status": "sent" }
  ],
  "related_count": 2
}
```

`related_cards` 包含主卡在内；`related_count > 1` 时 UI 显示“同批次/同物流编码一并回卡”勾选框。未命中：`{ "matched": false, "code": "...", "raw": "..." }`。

### `POST cards.in.create`

扫码路径：

```json
{
  "card_out_id": 12,
  "recv_date": "2026-11-20",
  "method": "direct",
  "tracking_no": "",
  "matched_by": "qr",
  "raw_scan": "QSL1-HKER-QZ04",
  "card_out_ids": [12, 13],
  "group_batch": false,
  "group_tracking": false,
  "notes": ""
}
```

`card_out_ids` 用于同一信封多张卡的显式多选；也可继续传单个 `card_out_id`。`tracking_no` 可选，用于记录来信的物流编码/挂号物流编码。

`group_batch` / `group_tracking` 默认 `true`：若同一 `batch_id` 或同一 `tracking_no` 还有在途卡，会一起登记为已回卡，并写入 `card_in_card_out`。显式多选时传 `card_out_ids` 并将两者设为 `false`，只登记所选卡片。手动路径：

```json
{
  "callsign": "DL1ABC",
  "recv_date": "2026-11-20",
  "method": "bureau",
  "tracking_no": "",
  "matched_by": "manual",
  "items": [
    { "qso_ref": "90002", "call": "DL1ABC", "band": "40m", "mode": "SSB", "qso_date": "2026-09-02" }
  ]
}
```

- `card_out_id` 存在时自动带出该 QSO 作为一条 item，并把发卡置为 `replied`、写 `reply_at`。
- 同一 `card_out` 重复登记返回 `409 already_received`。
- 返回收卡对象（带 `items`），HTTP `201`。

### `POST cards.in.delete` `{ "id": 3 }`

删除收卡；按 `card_in_card_out` 把所有关联发卡恢复为 `sent` 并清空 `reply_at`（若没有其他收卡关联）。

### `POST cards.in.sync` `{ "id": 3 }`

对收卡明细里的每个数字 QSO id 调 Wavelog `PATCH qsl_rcvd=Y`。

### `POST cards.in.addItems`

一封信里有多张卡时，给已登记的收卡追加 QSO：

```json
{
  "id": 3,
  "items": [
    { "qso_ref": "90002", "call": "DL1ABC", "band": "40m", "mode": "SSB", "qso_date": "2026-09-02" }
  ]
}
```

返回收卡对象，`items` 为追加后的完整列表。重复的 `qso_ref` 会被忽略（唯一索引）。如果追加的 QSO 对应一张在途发卡，会同时建立 `card_in_card_out` 关联并把那张发卡置为已回卡。

### `POST print.markPrinted` `{ "id": 8 }`

打印页“标记已打印”。任务置 `printed`，payload 中 `draft` 的发卡置 `printed`。

### `POST print.batch`（信封模式可带 `note`）

```json
{ "ids": [12, 13], "profile": "L75x50", "kinds": ["dest", "reply"] }
```

批量打印。标签模式下 `kinds` 与 `profile` 必填，生成一个包含多张标签的任务；信封模式下忽略 `kinds`，可传 `profile` 和 `sase`，生成一个包含多封信封的任务。批量数量为 1 到 200 张，已取消的卡会被拒绝。

### `POST print.envelope` `{ "id": 12, "profile": "DL", "sase": false, "note": "请勿折弯" }`

为一张发卡创建信封打印任务。`profile` 可选 `DL` / `ZL` / `C5` / `C4`；不传使用设置里的默认规格。`sase=true` 时同时生成寄出信封和回邮信封；回邮信封以本台地址为收件人，寄件人栏留空，且仅当设置 `print_mode=envelope` 时允许。返回打印任务，`payload.mode = "envelope"`，`payload.envelope` 包含规格、收件人、寄件人、邮编和打印开关。国内信封会从收件人地址行中提取独立的 6 位邮编到 `to.postcode`，打印页按左上收件人邮编（无框大号数字）、中间地址、右下寄件人（无框邮编）、左下 45 × 18 mm 虚线条码框排版；`note` 和邮件类型收在条码框内，收件人姓名后打印「（收）」。国内收件人格式为地址/收件人/电话，`to.recipient` 优先姓名、姓名为空时用呼号，收件人电话从地址行拆到 `to.phone`；寄件人地址行中与 `my_postcode` 重复的邮编行会被去掉。国际信封寄件人左上、收件人中间；条码框同样收邮件类型和备注。打印页是 `print_envelope.php?job=<id>`。

### `POST print.cancel` `{ "id": 8 }`

取消打印任务；仅 `queued` 可取消，取消后从打印队列列表隐藏，不改变发卡状态。已确认打印的任务返回 409。

### `POST settings.save`

仅管理员可调用。支持 `theme`（light/dark）、`print_mode`（`labels` / `envelope`）、`reset_label_profiles` / `reset_envelope_profiles`（可同时提交以清空两类自定义规格）、`label_profile_keys` / `label_default` / `lp_<key>_*`（标签规格）、`envelope_default` / `env_<key>_*`（信封规格）、`postage_provider`、`postage_rules`（完整 JSON，保存前校验 providers）等字段。`postage_rules` 可包含多个 provider，用于扩展其他国家/地区资费。

可以提交以下字段（未提交的保持不变）：

```json
{
  "my_callsign": "BD3RER",
  "my_name": "…",
  "return_addr1": "…",
  "return_addr2": "…",
  "return_addr3": "",
  "return_addr4": "",
  "my_country": "China",
  "default_method": "direct",
  "direct_days": 60,
  "bureau_days": 180,
  "print_mode": "labels",
  "label_profile_keys": "L75x50,CUSTOM",
  "label_default": "L75x50",
  "lp_L75x50_name": "75 × 50 mm",
  "lp_L75x50_width_mm": 75,
  "lp_L75x50_height_mm": 50,
  "lp_L75x50_dpi": 203,
  "label_dpi": 203,
  "printer_name": "标签打印机",
  "print_labels": "both",
  "public_base_url": "https://qsl.example.com",
  "auto_sync_wavelog": true
}
```

返回与 `settings.get` 相同。

### `POST settings.testWavelog`

```json
{ "ok": true, "result": { "connected": true, "source": "wavelog", "api": "Wavelog API", "token": {} }, "demo": false }
```

失败时 HTTP 仍为 200，`ok=false` 并带 `error`，方便前端展示。

## 状态与二维码约定

- `card_out.status`：`draft → printed → sent → replied`；`sent → returned`；`draft/printed → cancelled`。
- `overdue` 是展示态：`status='sent' && remind_at < today`。
- 二维码短码：`QSL1-XXXX-XXXX`（Crockford base32，去掉 I/L/O/U）。
- 二维码内容：`<public_base>/s.php?c=<code>`；`s.php` 302 到 `index.php?scan=<code>`。
- USB 扫码枪读到 URL 后直接回车，前端 POST 给 `scan.resolve`；后端从 URL/`QSL:`/纯码中提取短码。

## Wavelog 侧

| 本地动作 | Wavelog API |
|---|---|
| 查 QSO | `GET /index.php/api/v2/qso?callsign=...` |
| 标记寄出 | `PATCH /qso/{id}` `{qsl_sent:"Y", qsl_sent_via:"D|B|M|E", qslsdate:"YYYY-MM-DD"}` |
| 标记收卡 | `PATCH /qso/{id}` `{qsl_rcvd:"Y", qsl_rcvd_via:"D|B|M|E", qslrdate:"YYYY-MM-DD"}` |

使用 `qso:read`、`lookup:read` 和（可选）`qso:write` scope；国家/地区预填依赖 `lookup:read`。不直连数据库。

## QSL 返回码

- 格式 `QSL1-XXXX-XXXX`，Crockford Base32（去掉 I/L/O/U），32^8 ≈ 1.1 万亿组合。
- `reply_scan_code` 全局唯一；生成时最多重试 10 次。
- 扫码登录后按当前账号数据范围解析，不会跨账号读取。

## 卫星频率

QSL 卡 values 中的 `freq` 在卫星 QSO 时自动为两行 `↑上行\n↓下行` 格式；`sat_freq` 保留给旧模板兼容。

## QSL 状态字段

- `station_grid`：台址网格。
- `pse`：未收到 QSL 时为 `PSE`，否则为空。
- `tnx`：已收到 QSL 时为 `TNX`，否则为空。

## 自助申请设置（登录）

- `GET account.public`：读取当前账号 QSL/EyeBall 公开申请开关与公开卡面库。
- `POST account.public.save`：`{ "qsl_enabled": true, "eyeball_enabled": false, "qsl_notice": "...", "eyeball_notice": "...", "faces": [{ "id": "pf_xxx", "kind": "qsl", "name": "公开卡面 A", "template_id": "qslxxx", "image": "", "satellite_only": false }] }`。`faces` 会整体替换公开卡面库。

## 自助 QSL 申请（公开）

### `GET request_api.php?action=lookup&u=<呼号>&callsign=<申请者呼号>`

返回 `owner`、`qsos`（只含编号/日期/波段/模式/卫星，最多 100 个，前端分页）、`total`、`existing`（已有申请进度）和 `faces`（公开卡面的 id/name/image_url/satellite_only）。

### `POST request_api.php?action=submit&u=<呼号>`

需要公开页面的 CSRF Token。请求体：

```json
{
  "callsign": "JA1ABC",
  "qso_ids": ["123", "124"],
  "face_id": "pf_public1",
  "selections": [
    {"qso_id": "123", "face_id": "pf_public1"},
    {"qso_id": "124", "face_id": "pf_public2"}
  ],
  "name": "Taro",
  "addr1": "1-2-3",
  "addr2": "Shinjuku",
  "addr3": "",
  "addr4": "",
  "country": "Japan",
  "postcode": "160-0023",
  "phone": "",
  "email": "",
  "note": ""
}
```

`selections` 可为每张 QSO 指定不同公开卡面；不传时使用 `face_id`。只创建待审核申请，不创建发卡或打印任务。

## 审核接口（登录）

- `GET requests.list&status=pending|approved|rejected&q=呼号或编号&limit=20&offset=0`：返回 `items`、`total`、`limit`、`offset`、`counts`。审核列表默认每页 20 条。
- `GET requests.get&id=1`
- `POST requests.approve`：`{ "id": 1 }`，通过后创建发卡和 QSL 打印任务
- `POST requests.reject`：`{ "id": 1, "note": "原因" }`

## EyeBall 自助申请（公开）

### `GET eyeball_api.php?action=info&u=<呼号>`

返回当前账号的 EyeBall 公开卡面列表 `faces`。

### `GET eyeball_api.php?action=status&u=<呼号>&callsign=<呼号>`

返回该呼号已有的 EyeBall 申请进度。

### `POST eyeball_api.php?action=submit&u=<呼号>`

```json
{
  "callsign": "JA1ABC",
  "location": "Tokyo Hamfest",
  "qso_date": "2026-12-01",
  "time_on": "19:40",
  "face_id": "pf_eb1",
  "name": "Taro",
  "addr1": "1-2-3",
  "country": "Japan",
  "postcode": "100-0001"
}
```

只创建待审核 EyeBall 申请；审核通过后创建 EyeBall 卡和打印任务。

## QSL 申请预览（登录）

- `GET request_preview.php?id=<申请ID>`：按申请中保存的 Wavelog QSO 数据渲染已填写的 QSL 卡预览，用于审核详情 iframe。

## 打印队列

- `GET print.jobs&include_printed=1`：显示已打印任务；不传时只返回待打印任务。
- `q` 可按任务编号、QSO 呼号或 payload 内的呼号搜索；与 `limit` / `offset` 组合分页。

## 邮件通知（预留）

系统设置中保存 SMTP 配置与通知开关。公开申请提交成功后尝试 SMTP 通知；未配置或发送失败仅写入 PHP 错误日志，不影响申请写入。

## 系统审计删除

- `POST system.event.delete`：`{ "id": 123 }`，仅管理员可执行，物理删除审计记录。
- `POST print.cancel`：物理删除待打印任务；已打印任务不可删除。

## 邮件设置（系统）

全局设置字段包括 `email_enabled`、`smtp_host`、`smtp_port`、`smtp_secure`、`smtp_user`、`smtp_pass`、`smtp_from`、`smtp_from_name`、`notify_to`、`notify_owner`、`notify_requester`。

## 明信片自助申请

- `GET postcard_api.php?action=info&u=<呼号>`
- `GET postcard_api.php?action=status&u=<呼号>&callsign=<呼号>`
- `POST postcard_api.php?action=submit&u=<呼号>`：`{ "applicant": "姓名或ID", "message": "...", "face_id": "...", "name": "...", "addr1": "...", "country": "..." }`；明信片不要求呼号。

## 权限组与注册（管理员）

- `GET system.groups` / `POST system.group.save` / `POST system.group.delete`
- `GET system.registration` / `POST system.registration.generate` / `POST system.registration.delete`
- `POST register_api.php?action=send_code`：发送邮箱验证码。
- `POST register_api.php?action=register`：使用邮箱验证码或授权码注册。

## 个人邮件与邀请

- `GET account.email` / `POST account.email.save`：个人邮箱、通知邮箱和个人 SMTP 配置；个人 SMTP 为空时使用服务器配置。
- `GET account.invite`：读取本月邀请码额度与已用数量。
- `POST account.invite.generate`：操作用户按额度生成一次性邀请码。

## 公开申请入口

- `apply.php?u=<呼号>`：统一类别选择页，按账号开关展示 QSL、EyeBall、明信片。

## 申请进度查询

- `GET status.php?u=<呼号>&id=<申请编号，可选>&contact=<呼号、姓名/ID或邮箱>`：按联系信息返回最近匹配申请；填写申请编号可缩小范围。只返回状态、审核时间和拒绝原因。

## QSO 详情

- `GET requests.qso?id=<申请编号>&qso=<QSO编号>`：仅允许该申请所属账户/权限组访问，返回 Wavelog 实时 QSO 字段；查询失败时返回申请快照。

## 删除申请

- `POST requests.delete`：请求体 `{ "id": 申请编号 }`。仅允许删除当前账户/权限组所属、且没有关联发卡或打印记录的申请；已产生业务记录的申请需先处理关联记录。

## 多 QSO、字体与一言

- `POST font_upload.php`：管理员上传字体（multipart `font`）。
- `POST font.delete`：管理员删除字体，请求体 `{ "file": "font_..." }`。
- `GET font.php?file=...`：登录用户读取字体文件。
- `GET postcard_api.php?action=hitokoto&u=<呼号>`：启用一言后返回 `{ text, from, from_who, url, cached }`；`url` 为一言完整信息页。接口会追加 `encode=json`、`charset=utf-8`、`max_length=80` 和可选分类参数，优先使用国际站并缓存 5 分钟。
- `GET postcard_preview.php?request=<申请编号>`：登录后预览实际明信片正反面。
- 多 QSO 卡通过发卡创建参数 `multi_qso: true` 启用；`same_envelope: true` 表示多卡同信封，不能与多 QSO 同卡同时使用。
- QSL 模板使用 `multi_qso`、`qso_count` 和字段部件的 `qso_index` 精确排版，不再使用 QSO 列表组件。

## 库存

- `GET inventory.list`：公开卡面库存、阈值和最近变动。
- `POST inventory.adjust`：`{ "face_id": "...", "delta": 10, "reason": "restock", "note": "" }`；`delta` 可为负。
- `POST inventory.threshold`：`{ "face_id": "...", "low_stock": 2 }`。
- `POST inventory.log.delete`：`{ "id": 123 }`，删除一条库存变动记录，不回滚库存。

## RMKS 寄语库

- `POST rmks.save` / `rmks.delete`：管理员维护系统默认寄语。
- `POST rmks.personal.save` / `rmks.personal.delete`：当前用户维护个人寄语。
- 字段：`id, text, kind, calendar, start_month, start_day, end_month, end_day, enabled`。
- `kind` 为 `normal` 或 `scheduled`；`calendar` 为 `solar` 或 `lunar`；定时只匹配每年月日。

## 发卡打印选项

- `cards.out.create` 支持 `print_kinds`、`print_qsl`、`qsl_template`、`qsl_manual`、`create_envelope`、`envelope_profile`、`envelope_sase`、`envelope_note`。
- `create_envelope` 与 `print_qsl` 可以同时为真；二者分别生成信封任务和 QSL 卡任务。
- `envelope_sase` 会在同一个信封任务中同时生成寄出信封和回邮信封。
