#!/usr/bin/env bash
# QSL Desk 部署脚本（在目标服务器上以 root 运行）
# 只安装本应用；不会改 Wavelog 代码、数据库或升级流程。
set -euo pipefail

APP="${QSL_APP_DIR:-/var/www/html/qsl}"
DATA="${QSL_DATA_DIR:-/var/lib/qsl-manager}"
CONF_DIR="${QSL_CONF_DIR:-/etc/qsl-manager}"
CONF="${CONF_DIR}/config.php"
WWW_USER="${QSL_WWW_USER:-www-data}"
PHP_BIN="${PHP_BIN:-php}"
DB_DRIVER="${QSL_DB_DRIVER:-sqlite}"
MY_CALL=""

if [[ "$(id -u)" -ne 0 ]]; then
  echo "请用 root 运行：sudo ./deploy/install.sh" >&2
  exit 1
fi

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
echo "== QSL Desk 安装 =="
echo "源码:   ${SRC}"
echo "程序:   ${APP}"
if [[ "$DB_DRIVER" == "mysql" ]]; then
  echo "数据库: mysql://${QSL_DB_USER:-qsl}@${QSL_DB_HOST:-127.0.0.1}:${QSL_DB_PORT:-3306}/${QSL_DB_NAME:-qsl_desk}"
else
  echo "数据:   ${DATA}/qsl.sqlite"
fi
echo "配置:   ${CONF}"
echo

if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
  echo "找不到 PHP。请先安装 PHP 8.2+。" >&2
  exit 1
fi
if ! id "$WWW_USER" >/dev/null 2>&1; then
  echo "找不到 Web 用户 ${WWW_USER}。" >&2
  exit 1
fi

PHP_VERSION="$("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
echo "PHP: $("$PHP_BIN" -r 'echo PHP_VERSION;')"
MISSING=()
if [[ "$DB_DRIVER" == "mysql" ]]; then
  DB_EXT=pdo_mysql
else
  DB_EXT=pdo_sqlite
fi
for ext in "$DB_EXT" curl mbstring session json; do
  if ! "$PHP_BIN" -m | grep -qi "^${ext}$"; then
    MISSING+=("$ext")
  fi
done
if (( ${#MISSING[@]} > 0 )); then
  echo "缺少 PHP 扩展: ${MISSING[*]}" >&2
  echo "Ubuntu 可安装：" >&2
  if [[ "$DB_DRIVER" == "mysql" ]]; then
    echo "  sudo apt install php${PHP_VERSION}-mysql php${PHP_VERSION}-curl php${PHP_VERSION}-mbstring" >&2
  else
    echo "  sudo apt install php${PHP_VERSION}-sqlite3 php${PHP_VERSION}-curl php${PHP_VERSION}-mbstring" >&2
  fi
  exit 1
fi

if [[ -d "$APP" && -n "$(find "$APP" -mindepth 1 -maxdepth 1 -print -quit 2>/dev/null || true)" ]]; then
  read -r -p "目标目录 ${APP} 非空，覆盖程序文件（保留配置与数据库）？[y/N] " ANSWER
  if [[ ! "$ANSWER" =~ ^[Yy]$ ]]; then
    echo "已取消。"
    exit 0
  fi
fi

install -d -m 0755 -o root -g "$WWW_USER" "$APP"
if [[ "$DB_DRIVER" != "mysql" ]]; then
  install -d -m 0750 -o "$WWW_USER" -g "$WWW_USER" "$DATA"
fi

if command -v rsync >/dev/null 2>&1; then
  rsync -a --delete \
    --exclude '.git' --exclude '.venv' --exclude 'data' --exclude 'tests' \
    --exclude 'config.php' --exclude 'preview-*.html' \
    --exclude 'seed*.php' --exclude 'server.*' \
    "${SRC}/" "${APP}/"
else
  # 没有 rsync 时覆盖复制，不删除未知文件
  tar -C "$SRC" \
    --exclude='./.git' --exclude='./.venv' --exclude='./data' --exclude='./tests' \
    --exclude='./config.php' --exclude='./preview-*.html' \
    --exclude='./seed*.php' --exclude='./server.*' \
    -cf - . | tar -C "$APP" -xf -
fi

chown -R root:"$WWW_USER" "$APP"
find "$APP" -type d -exec chmod 0755 {} +
find "$APP" -type f -exec chmod 0644 {} +
# 配置可能在开发模式下放在项目根目录；不能被 find 改成全局可读。
if [[ -f "$APP/config.php" ]]; then
  chown root:"$WWW_USER" "$APP/config.php"
  chmod 0640 "$APP/config.php"
fi
chmod 0755 "$APP/bin/init.php" "$APP/bin/backup.php" "$APP/bin/hash-password.php" 2>/dev/null || true

if [[ ! -f "$CONF" ]]; then
  echo
  echo "-- 首次配置 --"
  read -r -p "外部访问地址 [https://qsl.example.com]: " PUBLIC_URL
  PUBLIC_URL="${PUBLIC_URL:-https://qsl.example.com}"
  read -r -p "Wavelog 根地址（服务器内部）[http://127.0.0.1/wavelog]: " WL_URL
  WL_URL="${WL_URL:-http://127.0.0.1/wavelog}"
  read -r -s -p "Wavelog API v2 token（留空=演示模式，输入不回显）: " WL_TOKEN
  echo
  read -r -p "本台呼号（登录账号，例如 BD3RER）: " MY_CALL
  MY_CALL="$(printf '%s' "$MY_CALL" | tr '[:lower:]' '[:upper:]')"
  if [[ ! "$MY_CALL" =~ ^[A-Z0-9/]{3,}$ ]]; then
    echo "呼号格式不正确。" >&2
    exit 1
  fi
  read -r -s -p "设置 QSL Desk 登录密码（至少 8 位）: " PW
  echo
  read -r -s -p "再输一次: " PW2
  echo
  if [[ "$PW" != "$PW2" ]]; then
    echo "两次密码不一致。" >&2
    exit 1
  fi
  if (( ${#PW} < 8 )); then
    echo "密码至少 8 位。" >&2
    exit 1
  fi
  PW_HASH="$(printf '%s' "$PW" | "$PHP_BIN" "${SRC}/bin/hash-password.php")"
  install -d -m 0750 -o root -g "$WWW_USER" "$CONF_DIR"
  QSL_CONF_PATH="$CONF" \
  QSL_DB_DRIVER="$DB_DRIVER" \
  QSL_DB_PATH="${DATA}/qsl.sqlite" \
  QSL_DB_HOST="${QSL_DB_HOST:-127.0.0.1}" \
  QSL_DB_PORT="${QSL_DB_PORT:-3306}" \
  QSL_DB_NAME="${QSL_DB_NAME:-qsl_desk}" \
  QSL_DB_USER="${QSL_DB_USER:-qsl}" \
  QSL_DB_PASS="${QSL_DB_PASS:-}" \
  QSL_PW_HASH="$PW_HASH" \
  QSL_PUBLIC_URL="$PUBLIC_URL" \
  QSL_WL_URL="$WL_URL" \
  QSL_WL_TOKEN="$WL_TOKEN" \
  QSL_MY_CALL="$MY_CALL" \
    "$PHP_BIN" "${SRC}/bin/write-config.php"
  chown root:"$WWW_USER" "$CONF"
  chmod 0640 "$CONF"
  unset PW PW2 PW_HASH WL_TOKEN
else
  echo "保留现有配置：${CONF}（如需修改请直接编辑）"
fi

echo
echo "初始化数据库…"
if command -v runuser >/dev/null 2>&1; then
  if [[ -n "$MY_CALL" ]]; then
    runuser -u "$WWW_USER" -- "$PHP_BIN" "${APP}/bin/init.php" --config "$CONF" --callsign "$MY_CALL"
  else
    runuser -u "$WWW_USER" -- "$PHP_BIN" "${APP}/bin/init.php" --config "$CONF"
  fi
else
  if [[ -n "$MY_CALL" ]]; then
    su -s /bin/sh "$WWW_USER" -c "$(printf '%q ' "$PHP_BIN" "${APP}/bin/init.php" --config "$CONF" --callsign "$MY_CALL")"
  else
    su -s /bin/sh "$WWW_USER" -c "$(printf '%q ' "$PHP_BIN" "${APP}/bin/init.php" --config "$CONF")"
  fi
fi

if command -v apache2ctl >/dev/null 2>&1 && [[ -d /etc/apache2/conf-available ]]; then
  cat > /etc/apache2/conf-available/qsl-manager.conf <<EOF
# QSL Desk（独立 PHP 应用，位于 ${APP}）
Alias /qsl ${APP}
<Directory ${APP}>
    Options -Indexes +FollowSymLinks
    AllowOverride None
    Require all granted
    DirectoryIndex index.php
</Directory>
<DirectoryMatch "^${APP}/(bin|inc|tests|deploy|docs|data)(/|\$)">
    Require all denied
</DirectoryMatch>
<FilesMatch "\\.(sqlite|sqlite-wal|sqlite-shm|sql)\$">
    Require all denied
</FilesMatch>
<FilesMatch "^(README|PROJECT)\\.md\$">
    Require all denied
</FilesMatch>
EOF
  a2enconf qsl-manager >/dev/null
  apache2ctl configtest
  systemctl reload apache2 2>/dev/null || apache2ctl graceful
  echo "Apache 配置已启用：/etc/apache2/conf-available/qsl-manager.conf"
else
  echo "未检测到 Apache conf-available；请手动把 /qsl 指向 ${APP}，并禁止访问 inc/ 与数据目录。"
fi

echo
echo "完成。"
echo "访问: ${PUBLIC_URL:-http://<host>/qsl/}"
echo "日志: /var/log/apache2/error.log"
echo "备份: sudo -u ${WWW_USER} ${PHP_BIN} ${APP}/bin/backup.php --config ${CONF}"
