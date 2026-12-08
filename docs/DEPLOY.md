# 部署、备份与升级

目标环境示例：Ubuntu 24.04，Apache 2.4，PHP 8.2。应用和 Wavelog 并列在同一个 Apache 站点下：

```
/var/www/html/wavelog     ← 不动
/var/www/html/qsl         ← 本应用
/var/lib/qsl-manager      ← SQLite 数据（Web 根目录之外）
/etc/qsl-manager/config.php
```

## 1. 依赖

PHP 8.2+ 扩展：

```bash
php -m | grep -E 'pdo_sqlite|curl|mbstring|session|json'
```

缺的话（版本号按实际 PHP 改）：

```bash
sudo apt install php8.2-sqlite3 php8.2-curl php8.2-mbstring
sudo systemctl reload apache2
```

不需要 Composer、Node、Python、Redis、CUPS 或额外的 systemd 服务。

## 2. Web 安装（像 WordPress）

把目录放到 Web 根目录后，确保 PHP 能写项目根目录和 `data/`，打开：

```text
http://你的域名/qsl/install.php
```

填写站点信息、第一个管理员（呼号 + 密码）、本地 SQLite 路径或远程 MySQL 连接，以及可选 Wavelog 连接即可。第一个账户自动是管理员；安装完会跳登录。其他用户在个人设置里配置自己的 Wavelog 地址和 Key。`install.php` 检测到已安装会自动跳转。

支持本地 SQLite 和远程 MySQL 8 / MariaDB 10.6+；MySQL 需要 `pdo_mysql`，数据库已存在。

## 3. CLI 安装

把项目目录放到服务器任意位置（例如 `/root/qsl-manager` 或 `/opt/qsl-manager-src`），然后：

```bash
cd qsl-manager
sudo ./deploy/install.sh
```

脚本会交互询问：

| 提示 | 示例 |
|---|---|
| 外部访问地址 | `https://qsl.example.com` |
| Wavelog 根地址（服务器内部） | `http://127.0.0.1/wavelog` |
| Wavelog API v2 token | 首个管理员初始值（每个用户可在个人设置中覆盖；留空 = 演示模式） |
| 本台呼号 | `BD3RER` |
| 登录密码 | 至少 8 位，输入不回显 |

随后自动：

1. 复制到 `/var/www/html/qsl`（保留 `config.php` 和 `data/`，如果存在）；
2. 建 `/var/lib/qsl-manager`，属主 `www-data`；
3. 写 `/etc/qsl-manager/config.php`，`root:www-data 0640`，密码只存 `password_hash`；呼号写入设置表和首个管理员账户；
4. 以 `www-data` 运行 `bin/init.php` 建表/播种演示地址；
5. 写 Apache 配置并 `configtest`、reload。

> 脚本不会执行 `git checkout`、不会跑 Wavelog migrate、不会改 `/var/www/html/wavelog`，也不会连接 Wavelog 的数据库。

完成后打开：

<https://qsl.example.com/>

### 如果 Apache 站点不是 `/var/www/html`

用环境变量覆盖：

```bash
sudo QSL_APP_DIR=/srv/www/qsl QSL_DATA_DIR=/var/lib/qsl-manager ./deploy/install.sh
```

如果 Apache 配置目录不是 `/etc/apache2/conf-available`，脚本会跳过 Apache 配置，需要手动加：

```apache
Alias /qsl /var/www/html/qsl
<Directory /var/www/html/qsl>
    Options -Indexes +FollowSymLinks
    AllowOverride None
    Require all granted
    DirectoryIndex index.php
</Directory>
<DirectoryMatch "^/var/www/html/qsl/(bin|inc|tests|deploy|docs|data)(/|$)">
    Require all denied
</DirectoryMatch>
<FilesMatch "\.(sqlite|sqlite-wal|sqlite-shm|sql)$">
    Require all denied
</FilesMatch>
<FilesMatch "^(README|PROJECT)\.md$">
    Require all denied
</FilesMatch>
```

然后：

```bash
sudo apache2ctl configtest
sudo systemctl reload apache2
```

## 4. 手动安装（不想跑脚本时）

```bash
sudo install -d -o root -g www-data -m 755 /var/www/html/qsl
sudo rsync -a --exclude data --exclude config.php --exclude tests ./ /var/www/html/qsl/
sudo install -d -o www-data -g www-data -m 750 /var/lib/qsl-manager
sudo install -d -o root -g www-data -m 750 /etc/qsl-manager

# 生成密码哈希
printf '%s' '你的密码' | php bin/hash-password.php

# 写配置（建议手改 config.example.php 后复制）
sudo install -o root -g www-data -m 640 config.example.php /etc/qsl-manager/config.php
sudo editor /etc/qsl-manager/config.php

# 初始化
sudo -u www-data php /var/www/html/qsl/bin/init.php --config /etc/qsl-manager/config.php
```

`/etc/qsl-manager/config.php` 至少要有：

```php
<?php
return [
    'db_path' => '/var/lib/qsl-manager/qsl.sqlite',
    'password_hash' => '$2y$...',
    'password' => '',
    'timezone' => 'UTC',
    'public_url' => 'https://qsl.example.com',
    'wavelog_url' => 'http://127.0.0.1/wavelog',
    'wavelog_token' => 'wl2_...',
    'wavelog_timeout' => 15,
    'wavelog_verify_tls' => true,
    'auto_sync_wavelog' => true,
];
```

不要让 `config.php` 位于 Web 根目录；如果放进去，`.htaccess` 和 Apache 配置都会拒绝访问，但放到 `/etc` 更稳。

### MySQL 安装

Web 安装器直接选「远程 MySQL / MariaDB 服务器」即可。CLI 部署可用环境变量：

```bash
QSL_DB_DRIVER=mysql \
QSL_DB_HOST=127.0.0.1 QSL_DB_PORT=3306 \
QSL_DB_NAME=qsl_desk QSL_DB_USER=qsl QSL_DB_PASS='...' \
sudo -E ./deploy/install.sh
```

需要 `pdo_mysql`，并先创建数据库和用户：

```sql
CREATE DATABASE qsl_desk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'qsl'@'%' IDENTIFIED BY '...';
GRANT ALL PRIVILEGES ON qsl_desk.* TO 'qsl'@'%';
```

## 5. 权限模型

| 路径 | 属主 | 权限 |
|---|---|---|
| `/var/www/html/qsl` | `root:www-data` | 目录 755，文件 644 |
| `/var/lib/qsl-manager` | `www-data:www-data` | 750 |
| `/var/lib/qsl-manager/qsl.sqlite` | `www-data:www-data` | 640（首次请求创建） |
| `/etc/qsl-manager` | `root:www-data` | 750 |
| `/etc/qsl-manager/config.php` | `root:www-data` | 640 |

Apache 用户需要能读 `config.php`、写数据目录；不需要写代码目录。

## 5.1 账户角色

首次安装账户为管理员。设置 → 账户与安全可分配：

- `admin`：全局设置、账户、模板、所有业务写操作；
- `operator`：发卡、收卡、地址、EB、打印等日常写操作；
- `viewer`：只读。

升级旧库时会自动补 `app_user.role`、`app_user.wavelog_url/token`、`app_user.station_*、app_user.print_settings_json` 本台信息、业务表 `owner_user_id` 和 `eb_card.time_utc`：原有数据归属管理员，DEMO 标记数据归属 `DEMO1`，旧 EyeBall BJT 时间一次性换算为 UTC。

## 5.2 Apache 模块与前端构建

生产环境建议启用：

```bash
sudo a2enmod deflate expires headers rewrite
sudo systemctl reload apache2
```

- `deflate`：压缩 CSS/JS/JSON；
- `expires`：静态资源缓存；
- `rewrite`：拒绝 `assets/src/`、`inc/`、`data/` 等路径；
- `headers`：预留安全/缓存头。

如果主机不允许这些模块，`assets/src/.htaccess` 仍会用 `Require all denied` 作为兜底；静态缓存和 gzip 会失效，但不影响功能。

## 5.3 前端构建

生产环境首屏加载核心 `assets/app.js`；发卡、收卡、设置和管理页面按路由加载 `app-out.js`、`app-in.js`、`app-print.js`、`app-settings.js`、`app-admin.js`。修改 `assets/src/*.js` 后执行：

```bash
./bin/build-assets.sh
node --check assets/app.js
node --check assets/app-out.js
node --check assets/app-in.js
node --check assets/app-print.js
node --check assets/app-settings.js
node --check assets/app-admin.js
```

`assets/src/` 已被 Web 服务器拒绝访问；不要直接编辑构建产物。页面模块使用 `?v=app.js mtime` 作为缓存版本，部署时无需单独清理。

## 6. 登录与 Wavelog

1. 打开 `/qsl/`，账号填首个管理员呼号（安装时设置），再填密码登录；登录后可在设置页「账户与安全」改密码、增加账户。
2. 设置 → **个人 Wavelog** 填写自己的地址/Key，保存后点「测试连接」。每个账户独立。
3. 在 Wavelog 创建 API v2 token：
   - `qso:read`、`lookup:read` 必须；
   - 要回写寄出/收卡状态，加 `qso:write`；
   - 不需要 `qso:delete`。
> 应用和 Wavelog 同机，URL 用 `http://127.0.0.1/wavelog`；外网端口通常是路由器映射，服务器内部访问会拒绝。

4. 如果 token 只有读权限，发卡/收卡仍可用，只是详情里会显示“同步失败”；可在「设置 → 个人 Wavelog」重新保存 token。

个人 Wavelog 配置修改后立即生效，不需要重启 Apache/PHP；安装时的全局配置只在 CLI 回退时使用。

## 7. 打印

1. 设置页填本台呼号、回邮地址、国家。
2. 发卡时按需勾选 TO 收件标签、FROM 发信标签和 RETURN 回邮标签。
3. 打印队列 → 打开打印页。
4. 浏览器打印对话框：选择标签打印机，纸张与当前任务规格一致，缩放 `100%`，页边距无。
5. 打印完点“标记已打印”，发卡状态变为 `printed`。

如果标签内容被裁切：

- 确认驱动纸张尺寸和设置页一致；
- 确认打印缩放是 100%（不要“适合页面”）；
- 不同批次标签可以先打印一张校准页（新建一张测试卡），确认边距。

服务器不连接打印机；打印机接在哪台电脑由浏览器所在机器决定。

## 8. 备份

SQLite 在 WAL 模式下不能直接 `cp` 正在写的库；MySQL 用 `mysqldump --single-transaction`。SQLite 用：

```bash
sudo -u www-data php /var/www/html/qsl/bin/backup.php --config /etc/qsl-manager/config.php
```

SQLite 输出到 `data/backups/qsl-YYYYmmdd-HHMMSS.sqlite`，MySQL 输出 `.sql`；可用 `QSL_BACKUP_DIR` 指定目录，默认保留 30 份。

cron 示例：

```cron
15 3 * * * www-data php /var/www/html/qsl/bin/backup.php --config /etc/qsl-manager/config.php >/dev/null 2>&1
```

把备份目录同步到另一台机器/NAS 更稳。

### 恢复

1. 停 Apache 或确认没有写入；
2. 删除 `qsl.sqlite-wal`、`qsl.sqlite-shm`；
3. 用备份覆盖 `qsl.sqlite`；
4. `chown www-data:www-data`；
5. 重载/启动 Apache。

## 9. 升级

当前是 0.1，没有数据库迁移框架；`schema.sql` 使用 `CREATE TABLE IF NOT EXISTS`，新增表/索引会自动建。升级步骤：

```bash
sudo -u www-data php /var/www/html/qsl/bin/backup.php --config /etc/qsl-manager/config.php
# 用新代码覆盖源目录，再执行：
sudo ./deploy/install.sh
```

安装脚本保留 `/etc/qsl-manager/config.php` 和 `/var/lib/qsl-manager`。如果未来字段变更需要迁移，会在 `docs/` 单独给出 SQL。

## 10. 排错

| 现象 | 检查 |
|---|---|
| 502/500，页面提示数据库不可用 | `/var/lib/qsl-manager` 是否 `www-data` 可写；`config.php` 的 `db_path` |
| 登录后立刻回登录页 | Cookie 路径；是否从 `/qsl/` 访问；HTTPS 下 `cookie_path` |
| 403 CSRF | 页面是否过期；刷新后重试；不要禁用 cookie |
| `Wavelog 请求超时` | 服务器到 your-wavelog-host 是否通；token scope |
| 二维码扫不开 | 设置页“二维码外部地址”是否是手机能访问的地址；短码可手输 |
| 标签地址被裁切 | 地址行数/长度；标签尺寸；浏览器缩放 |
| 上传/打印页 404 | `AllowOverride`/Apache conf 是否正确；直接访问 `/qsl/print.php?job=1` |

日志：

```bash
sudo tail -f /var/log/apache2/error.log
```

## 11. 卸载

```bash
sudo rm -rf /var/www/html/qsl
sudo rm -f /etc/apache2/conf-available/qsl-manager.conf
sudo a2disconf qsl-manager
sudo apache2ctl configtest && sudo systemctl reload apache2
# 数据自己决定是否保留
# sudo rm -rf /var/lib/qsl-manager /etc/qsl-manager
```

不会影响 Wavelog。


## 演示账号（可选）

```bash
cd /var/www/html/qsl
sudo -u www-data php bin/demo-seed.php
```

默认生成操作员账户 `DEMO1` / `Demo12345!`（只能操作自己的演示数据），并写入带 `DEMO` 标记的示例地址、待打印/已打印/已寄出/已回卡/退信等状态发卡、收卡、EyeBall（需要模板）、交寄批次和标签/QSL/EyeBall、信封和 SASE 打印任务。演示数据归属 `DEMO1`，不会出现在管理员或其他账号；正式使用前可删除 `DEMO1` 和带 `DEMO` 标记的数据。

## 系统管理与一键登录

- 管理员可从左侧「系统管理」查看账户、数据量和审计。
- 「一键登录」只允许普通账户；顶部可返回管理员。
- 地址簿管理员全局可见，普通用户只看自己的地址。

## 个人模板

- QSL/EyeBall 模板按账号隔离，保存在 `setting` 的 JSON 中并带 `owner_user_id`。
- 升级时旧模板自动归属管理员；普通账号模板为空。
- 演示账号会自动复制管理员模板作为自己的模板副本。

## 自助 QSL 申请

- 新库会创建 `qsl_request` 表；旧库启动时会自动执行 `CREATE TABLE IF NOT EXISTS`。
- QSL 公开入口：`https://你的站点/qsl/request.php?u=呼号`。
- EyeBall 公开入口：`https://你的站点/qsl/eyeball_request.php?u=呼号`。
- 在「设置 → 自助表单」分别开启；默认 QSL 开、EyeBall 关。
- 同一页配置公开 QSL / EyeBall 卡面库与申请公告，可上传独立图片并勾选「仅卫星」。
- 邮件通知在「系统设置 → 全局设置」配置 SMTP；未配置时不发送。
- 打印队列默认只显示待打印；勾选「显示已打印」查看历史。
- 提交只进入待审核，审核通过后才创建发卡和打印任务。
- 同一 IP 10 分钟最多提交 5 次。

## 性能说明

- `Db::init` 使用 schema 版本快速返回；首次升级后不再逐请求执行完整 schema。
- `Settings`、`PrintSettings`、申请模板映射在单次请求内缓存。
- 如修改 schema，必须同步提高 `Db::SCHEMA_VERSION`；SQLite 的 `PRAGMA user_version` 由 `Db::init` 完成后写入。

## 指南资源

- `assets/guide.js` 是独立的 JavaScript 指南资源，不是 Markdown 文档；禁止用 `docs/DEPLOY.md` 或其他文档覆盖。
- `bin/build-assets.sh` 会校验 `assets/guide.js` 包含 `QSL_GUIDE_HTML`；校验失败时构建会中止。

## 明信片、权限组与注册

- schema 版本 16 会创建 `permission_group`、`registration_code` 及 `qsl_request.postcard_json`。
- 明信片公开入口：`postcard_request.php?u=呼号`。
- 自助注册入口：`register.php`；需在系统设置开启并生成授权码或配置 SMTP。

## 个人 SMTP 与邀请额度

- schema 版本 17 增加每账户 SMTP、通知邮箱和 `invite_quota` 字段。
- 个人 SMTP 未配置时自动回退到全局 SMTP。
- 管理员在账户编辑中设置每账户每月邀请码额度，默认 1。

## 多 QSO、字体、一言

- schema 版本 18 增加 `card_out.extra_qsos_json`；版本 19 增加 `inventory_log`。
- 确保 `data/fonts` 可由 www-data 写入；字体文件通过 `font.php` 读取。
- 系统设置 → 全局设置可上传字体并启用一言接口。

## 库存管理

- schema 版本 19 增加 `inventory_log` 表；版本 20 增加 `rmks_entry` 和 `card_out.rmks_json`；版本 21 增加个人寄语归属和每年阳历/农历月日；版本 22 增加账户登录别名；版本 23 将 QSL/EyeBall/明信片模板迁移到独立模板表，并删除 setting 中的模板 JSON。
- 个人设置新增「库存管理」标签，库存与补货记录按账户隔离。
