# QSL Desk 项目说明

> 面向后续维护者的项目级说明。用户操作手册见 [docs/GUIDE.md](docs/GUIDE.md)；API/DDL/部署分别见 [docs/API.md](docs/API.md)、[docs/DDL.md](docs/DDL.md)、[docs/DEPLOY.md](docs/DEPLOY.md)。

## 1. 这是什么

Wavelog 的**纸质 QSL 收发管理**独立应用。解决：

- 发卡：从 Wavelog 选 QSO → 取地址 → 生成 TO/FROM/RETURN 标签 → 登记物流编码 → 确认寄出；
- 收卡：扫回邮二维码定位发出的卡 → 登记收卡 → 一信多卡；
- 追踪：Direct 60 天 / BURO 180 天，超期实时计算；退信自动置地址无效；
- 同步：可选回写 Wavelog 的 `qsl_sent` / `qsl_rcvd`。

当前版本 `0.1.0`，面向单用户、低写入量场景。

## 2. 技术栈与边界

| 层 | 选择 |
|---|---|
| Web | PHP 8.2+ / Apache（也可 `php -S` 开发） |
| 数据 | SQLite（PDO/WAL）或 MySQL（PDO） |
| 前端 | 原生 HTML/CSS/JS，无构建步骤、无 CDN |
| Wavelog | API v2，HTTP + Bearer token |
| 打印 | 浏览器打印页 + 本机标签打印机驱动；服务器不接触打印机 |

明确不做：

- 不改 Wavelog 源码；Wavelog 没有插件系统，所以独立应用是正确边界；
- 不直连 Wavelog 数据库，不复用 `wavelog` 库/用户；
- 不引入 Composer、Node 构建、Redis、队列 worker、常驻打印服务；
- 不在服务端生成标签 PNG/PDF；标签由浏览器按毫米尺寸排版。

## 3. 架构

```
浏览器（桌面/手机）
   │  /qsl/
Apache 2.4（现有站点）
   │  PHP 8.2
QSL Desk（/var/www/html/qsl）
   ├── SQLite  /var/lib/qsl-manager/qsl.sqlite
   ├── Wavelog API v2  http://127.0.0.1/wavelog/index.php/api/v2
   └── print_job payload（标签数据）
          │
          └── print.php → 浏览器 → 本机标签打印机驱动
USB HID 扫码枪 → 收卡页输入框 → 短码/URL 解析 → card_out
手机相机 → /qsl/s.php?c=... → 登录后定位
```

前端不是纯服务端渲染：`index.php` 输出已登录的 SPA 外壳，`assets/src/*.js` 是前端源码，构建为 `assets/app.js` 后通过 `api.php?action=...` 取 JSON。`api.php` 是唯一的 JSON 入口，`inc/services.php` 组合 `inc/services/*.php` 领域 trait 作为业务层。

## 4. 目录

```
install.php             Web 安装向导（首个管理员 + SQLite/MySQL）
index.php              登录 + SPA 外壳 + 首屏配置（csrf/base/print 默认）
api.php                JSON API action 路由
print.php              标签打印页（毫米排版）
s.php                  二维码短链 → index.php?scan=...
logout.php             POST 退出
inc/bootstrap.php      配置、DB、session、安全头、demo 播种
inc/db.php             PDO 连接、schema、事务、event
inc/helpers.php        JSON 响应、CSRF、日期、呼号、扫码码等
inc/auth.php           多账户登录、角色（管理员/操作员/只读）、密码修改、session、登录限速
inc/settings.php       设置默认值与标签几何
inc/postage.php        邮资规则与计算（默认中国邮政，可扩展 provider）
inc/wavelog.php        Wavelog API v2 客户端
inc/demo.php           无 token 时的演示 QSO/地址
inc/services.php       业务组合层
inc/services/*.php     发卡/收卡/地址/打印/批次/账户领域 trait
batch.php              A4 交寄汇总单
assets/batch.js        汇总单打印
schema.sql             完整 SQLite DDL
schema.mysql.sql       MySQL/MariaDB DDL
assets/app.js          构建后的前端 bundle
assets/src/*.js        前端源码模块（core/out/print/in/settings/...）
assets/guide.js        页内使用指南 HTML（与 docs/GUIDE.md 同步）
assets/print.js        标签页二维码生成/打印/标记
assets/qrcode.js       本地 QR 生成（MIT）
assets/app.css         全部样式
docs/GUIDE.md          用户操作手册（Markdown）
docs/API.md            API 契约
docs/DDL.md            表结构/状态机/迁移说明
docs/DEPLOY.md         部署、备份、升级、排错
deploy/install.sh      需要 sudo 的部署脚本
bin/init.php           初始化数据库/演示地址
bin/backup.php         VACUUM INTO 一致性备份
bin/hash-password.php  生成 password_hash
bin/write-config.php   安装脚本写配置
tests/run.php          服务层集成测试（需要 PHP CLI + pdo_sqlite）
tests/syntax.php       PHP 语法检查
config.example.php     配置模板
.htaccess              子目录部署时的最小保护
```

## 5. 核心数据流

### 发卡

1. 前端 `qsos.list` → `WavelogClient::listQsos` → Wavelog `GET /qso`；
2. `cards.out.create`：
   - 取/建地址；
   - 检查同一 QSO 是否已有活动卡（部分唯一索引）；
   - 生成 `reply_scan_code`；
   - 保存 QSO/地址快照；
   - 生成 `print_job`（可选 dest/reply 标签）；
3. 打印页读取 payload，浏览器打印；
4. `markSent` 写 `sent_at/remind_at`；
5. 可选 `syncCardOut` → Wavelog PATCH `qsl_sent`。

### 收卡

1. 扫二维码 → `s.php?c=` → `index.php?scan=` → `scan.resolve`；
2. 命中 `card_out.reply_scan_code`；
3. `cards.in.create`：建 `card_in` + `card_in_item`，`card_out` 置 `replied`；
4. 可选 `syncCardIn` → Wavelog PATCH `qsl_rcvd`。

### 打印

- 服务器只入队 `print_job`，payload 里有标签数组和毫米几何；
- `print.php` 输出精确 mm 的 HTML，`print.js` 生成 QR SVG；
- 用户按 100% / 无页边距打印；
- `print.markPrinted` 把任务置 `printed`，draft 发卡置 `printed`。

## 6. 数据模型要点

完整 DDL 在 [schema.sql](schema.sql) / [docs/DDL.md](docs/DDL.md)。

- `address`：同呼号允许多条历史地址，`invalid=0` 且 `verified_at` 最新优先；
- `card_out`：一个 QSO 一张卡；`status`：draft/printed/sent/replied/returned/cancelled；`mail_scope` 国际/国内、`transport` 航空/水陆路（仅国际）、`mail_type` 平信/挂号、`receipt` 回执、`weight_g` 重量、`postage_cents` 估算；
- `card_in`：收到的一封信；一个 `card_out` 最多一条收卡（部分唯一索引）；
- `card_in_item`：信内多张卡；
- `card_in_card_out`：一条收卡关联多张发出的卡（同批次/同物流编码一起寄回）；
- `mailing_batch` / `mailing_batch_card`：交寄批次及卡片，用于邮局汇总单；
- `print_job`：标签数据 JSON，不存 PNG；
- `setting`：可编辑设置；
- `event`：操作时间线；
- `login_attempt`：登录限速。

时间约定：

- `created_at/updated_at/wavelog_synced_at`：UTC ISO-8601；
- `qso_date/sent_at/reply_at/remind_at/recv_date`：本地日期 `YYYY-MM-DD`；
- 超期不落库：`status=sent AND remind_at < today`。

## 7. 关键设计决策

### 7.1 为什么 PHP + SQLite

- 用户明确要求 PHP，能在现有 Apache 网页里直接操作；
- 单用户、年几百到几千张卡，SQLite WAL 足够；
- 一个文件备份，不增加数据库服务/网络故障点；
- 不复用 192.168.100.55 的 `wavelog` 库；需要多端并发时可接独立 MySQL 库。

### 7.2 回邮二维码

- 内容：`<public_base>/s.php?c=QSL1-XXXX-XXXX`；
- 短码是随机 Crockford base32，不是自增 QSO id；
- 二维码只用于**对方用你的 SAE 寄回时定位 card_out**；
- 不是邮政物流编码，不能查物流；没有二维码时走手动匹配。

### 7.3 物流编码

- `tracking_no` 是通用字符串：国内物流编码、挂号、快递都可；
- 国际平信没有可查物流编码时可留空；
- 支持寄出时扫入，也支持寄出后在详情登记（`cards.out.update`）；
- 不调用邮政 API，仅保存/搜索。

### 7.4 同信封与交寄批次

- 新建发卡可多选同一呼号 QSO，`same_envelope=1`，共用 `batch_id`，只生成一套标签；
- 交寄批次独立于发卡 `batch_id`，用 `mailing_batch`/`mailing_batch_card` 把**已打印**、已贴好/封好的卡组成一批；草稿/已寄出不可加入；
- `batchRecord` 从邮局回来后按信封登记物流编码，再统一确认寄出并同步 Wavelog；
- `batchSummary` 按信封去重：同信封多卡在汇总单里只算 1 件、邮资只计一次；
- 汇总单 `batch.php` 打印 A4，含件数/卡片、挂号/回执、邮资、物流编码、明细和签字栏。

### 7.5 同批次/同物流编码多卡

- 发卡侧 `batch_id` 表示同一次创建的一组卡；`tracking_no` 非唯一，一个挂号/快递物流编码可覆盖多张卡；
- 收卡 `createCardIn` 默认按 `batch_id` + `tracking_no` 找出其他在途卡，确认时一起置为 `replied`；
- `card_in_card_out` 记录精确关联，删除收卡时按关联恢复多张卡为在途；
- UI 扫码确认页显示“还有 N 张卡”，可取消勾选，只登记当前卡。

### 7.6 同呼号多地址与同地址复制

- 同一呼号可有多条地址（无唯一约束），发卡时选择；退信只置被退那条无效；
- 同地址不同呼号用地址簿「复制」生成独立行；当前不是联动地址组，改一条不会同步另一条；
- 如果以后需要地址组/Manager 共享，单独加 `address_group` 或 `address_callsign` 关联表，不在 0.1 强行做。

### 7.7 邮件标记

- 顺序：`mail_scope`（international/domestic）→ `transport`（air/surface，仅国际）→ `mail_type`（ordinary/registered）；旧数据可空；新建表单默认平信、运输方式默认航空；
- `mail_scope=domestic` 时应用层强制 `transport=''`（国内只有平信/挂号）；
- 新建发卡时选择，列表显示标签并支持单选维度筛选；详情/物流编码备注弹窗可改；
- 卡局内部值仍是 `bureau`，界面、徽章和标签统一显示 **BURO**；
- 这些标记不会改变 Wavelog 字段，只用于本地管理/筛选。

### 7.8 打印可选

- `print_kinds`：`dest` / `reply`，可只选一个或都不选；
- 创建时默认从设置页 `print_labels` 取；
- 详情可补打任意组合；
- `reply` 标签把“我的地址 + 二维码 + 短码”合在一张；如果以后要拆成两张，需要新增标签模板。

### 7.9 地址/QSO 快照

- `address_snapshot_json`：改地址簿不影响已寄出的标签；打印任务 payload 也保存生成时回邮地址，改设置后需重新补打；
- `qso_snapshot_json`：Wavelog 里 QSO 后续变化/删除，发卡仍可读。

### 7.10 邮资规则

- 默认 provider `CN` 是中国邮政参考资费（2019 国际表 + 国内基本资费），金额用分；
- `postage_rules` JSON 存多个 provider，`postage_provider` 选当前规则；设置页可编辑/恢复默认；
- 国家优先按地址 `country`，其次 Wavelog QSO 的 `country`/`dxcc_name`/`dxcc`；数字 DXCC 可用 `dxcc_countries` 映射；
- 国内忽略运输方式，挂号加挂号费，回执只对挂号计费；
- 估价写入 `postage_cents`，实际成本仍用 `cost_cents`；修改标记/重量保存时自动重算；旧卡可在详情重算，设置页支持批量重算。

### 7.11 回执与颜色

- `receipt` 默认 0；只有 `mail_type=registered` 时允许，切换平信自动清空；
- 挂号用琥珀色 chip/行边框，回执用紫色 chip/行边框；列表可按回执筛选。

### 7.12 主题

- `theme` 存 `light`/`dark`，`index.php` 输出 `data-theme`，CSS 变量覆盖；右上角快捷切换并保存。

### 7.13 安装与账户

- `install.php` 拖目录后打开即可安装：环境检查、站点、首个管理员、本地 SQLite 路径、可选 Wavelog；
- 支持本地 SQLite 和远程 MySQL 8 / MariaDB 10.6+；MySQL 需先建库并启用 pdo_mysql；
- 首个账户管理员，设置页可改自己密码、图形化增删改其他账户；
- 不能删除自己或最后一个管理员；
- 地址手机号可选，国内挂号建卡必须填写。

- 拉取：发卡详情或设置页可读取 Wavelog qsl_sent/qsl_rcvd 并更新本地状态，不反写。

### 7.14 Wavelog 同步不阻塞

- 本地状态先落库；
- PATCH 失败写 `wavelog_sync_error`，不抛给用户操作；
- 详情里可重试；
- 不会自动把退信的 `qsl_sent` 改回 N。

## 8. 安全

- 登录账户存 `app_user`；第一个安装账户自动管理员；角色为 admin/operator/viewer；密码 `password_hash`，不存明文；本台呼号与登录账户独立；
- 只读账户的写操作由 API 统一拒绝并写 `security.denied` 审计；管理员设置/账户操作仍由服务层二次校验；
- PHP session cookie `QSLDESK`，HttpOnly/SameSite=Lax，路径限定 `/qsl/`；
- 所有写接口校验 CSRF `X-CSRF-Token`；
- 登录失败限速：15 分钟 8 次/IP；
- 所有 SQL 使用 PDO 预处理；LIMIT 等使用整数；
- 前端输出统一 `esc()`，PHP 输出统一 `h()`；
- CSP、X-Frame-Options、nosniff、Referrer-Policy；
- 配置在 `/etc/qsl-manager/config.php`，Web 根目录外；
- Apache 拒绝访问 `bin/inc/tests/deploy/docs/data` 与 `*.sqlite`；
- 不把 Wavelog token 暴露给浏览器；设置页只显示脱敏值。

## 9. 部署与测试

- 部署见 [docs/DEPLOY.md](docs/DEPLOY.md)；
- 生产要求：PHP 8.2+、`pdo_sqlite`、`curl`、`mbstring`、`session`、`json`；
- 典型路径：`/var/www/html/qsl`、`/var/lib/qsl-manager/qsl.sqlite`、`/etc/qsl-manager/config.php`；
- 初始化：`sudo -u www-data php bin/init.php --config /etc/qsl-manager/config.php`；
- 测试：

```bash
php tests/run.php
php tests/syntax.php
```

- 当前服务层测试覆盖：演示 QSO/地址/手机号、多账户、发卡、同信封多卡、交寄批次、邮件标记、邮资估算、多 provider、主题、回执/重量、打印、寄出、物流编码登记、选择性补打、扫码、收卡、同物流编码多卡一并回卡、删除回退、退信、CSV、设置、token 脱敏。

## 10. 已知边界 / 下一步

- 生产部署仍依赖 `php8.2-sqlite3`；没有该扩展时不能用 Apache 正常跑（预览可以用 `php -d extension=...` 临时绕过）；
- 不直接实现打印机厂商协议；标签通过浏览器 + 打印机驱动输出，需按当前任务规格 / 100% / 无页边距校准；
- 国际平信暂不区分邮件类型；`method` 表示路由，物流编码可空，备注写线路；
- 地址复制不是地址组：同一地址的不同呼号行不会自动同步；
- 如果以后要区分国内平信/国际平信/挂号/快递，建议新增 `mail_class` 字段，并配默认期限/默认打印策略；
- 地址不自动从 QRZ/网络查询，避免外部账号依赖；CSV 导入已支持；
- 信封照片字段 `card_in.envelope_photo` 已预留，暂无上传 UI；
- 发卡侧一张卡一个信封；一信多卡在收卡侧 `card_in_item` 支持追加；
- 没有批量 QSO 发卡 UI；API 支持一次创建多张（同呼号）；
- 数据库迁移目前靠 `CREATE TABLE IF NOT EXISTS`，字段变更需单独写迁移 SQL。

## 11. 改代码时看哪里

| 想改什么 | 文件 |
|---|---|
| 发卡/收卡/地址/统计规则 | `inc/services.php` |
| Wavelog API 字段/错误处理 | `inc/wavelog.php` |
| 标签字段/打印 payload | `inc/services.php` 的 `buildLabels` + `print.php` |
| 页内指南 | `assets/guide.js`（同步 `docs/GUIDE.md`） |
| 页面/交互 | `assets/app.js` + `assets/app.css` |
| 表结构 | `schema.sql` + `docs/DDL.md` |
| API 契约 | `api.php` + `docs/API.md` |
| 部署/权限 | `deploy/install.sh` + `docs/DEPLOY.md` |
| 认证/CSRF | `inc/auth.php` + `inc/helpers.php` |
| 演示数据 | `inc/demo.php` |

## 12. 文档索引

- [README](README.md) — 项目总览、快速开始
- [使用指南](docs/GUIDE.md) — 发卡/打印/收卡/退信/FAQ
- [API 契约](docs/API.md)
- [DDL 与状态机](docs/DDL.md)
- [部署、备份、升级](docs/DEPLOY.md)

## 多用户与 Wavelog

- 每个账户在「设置 → 个人 Wavelog」配置自己的 Wavelog 地址和 API Key。
- 角色：管理员（全局设置/模板/账户/写）、操作员（日常写 + 个人 Wavelog）、只读（查看 + 个人密码/Wavelog）。
- UTC 为默认时间基准，EyeBall 卡日期/时间默认 UTC。
