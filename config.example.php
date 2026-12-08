<?php
/**
 * 复制为 /etc/qsl-manager/config.php（生产）或项目根目录 config.php（开发）。
 * 生产环境该文件不要放在 Web 可读路径里；install.sh 会写到 /etc。
 */

return [
    // 数据库：sqlite（默认）或 mysql
    'db_driver' => 'sqlite',
    // SQLite：目录必须可被 www-data 写入
    'db_path' => '/var/lib/qsl-manager/qsl.sqlite',
    // MySQL / MariaDB（db_driver=mysql 时使用；数据库必须先创建）
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'qsl_desk',
    'db_user' => 'qsl',
    'db_pass' => '',

    // 应用登录密码。生产请只保留 password_hash。
    // 生成：php -r 'echo password_hash("你的密码", PASSWORD_DEFAULT), PHP_EOL;'
    'password_hash' => '',
    // 仅开发调试可用的明文密码；生产留空
    'password' => 'changeme',

    // 登录账号默认使用设置里的本台呼号；只有数据库尚无设置时才用这里的后备值
    'login_callsign' => '',
    'timezone' => 'Asia/Shanghai',
    'app_name' => 'QSL Desk',
    'session_days' => 7,

    // 对外访问地址，用于二维码（手机扫码直接打开）。留空则按当前请求自动推导。
    // 生产可填：https://qsl.example.com
    'public_url' => '',

    // Wavelog API v2。URL 填 Wavelog 根地址；token 形如 wl2_xxx。
    // 应用与 Wavelog 同机时用 http://127.0.0.1/wavelog；
    // 不要用外网映射端口（服务器内部访问会拒绝）。
    // 两者都为空时自动进入演示模式。
    'wavelog_url' => '',
    'wavelog_token' => '',
    'wavelog_timeout' => 15,
    'wavelog_verify_tls' => true,

    // 标记寄出 / 收卡时自动回写 Wavelog 的 qsl_sent / qsl_rcvd
    // 需要 token 带 qso:write scope
    'auto_sync_wavelog' => true,

    // 可选：反向代理或子目录部署时手动指定 Cookie 路径
    // 'cookie_path' => '/qsl/',
];
