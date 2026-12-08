# 安装与升级

## 环境要求

- PHP 8.2 或更高版本
- PHP 扩展：`pdo_sqlite` 或 `pdo_mysql`、`curl`、`mbstring`、`session`、`json`
- SQLite 模式需要可写的数据目录
- MySQL / MariaDB 模式需要提前创建数据库和用户
- Web 服务器建议 Apache；其他服务器需自行配置目录访问限制

## 方式一：网页安装

适合本地、测试环境或目录权限可控的部署。

1. 把程序放到 Web 目录，例如：

   ```text
   /var/www/html/qsl
   ```

2. 让 Web 用户能写配置目录：

   ```bash
   sudo chown -R www-data:www-data /var/www/html/qsl
   ```

   如果 `config.php` 使用 `/etc/qsl-manager/config.php`，则配置目录也必须可写：

   ```bash
   sudo install -d -m 0750 -o root -g www-data /etc/qsl-manager
   ```

3. 打开：

   ```text
   https://你的域名/qsl/install.php
   ```

4. 填写应用名称、管理员呼号、密码、SQLite 或 MySQL 连接信息。

5. 安装成功后访问：

   ```text
   https://你的域名/qsl/
   ```

### 网页安装注意事项

- 安装器会先写临时配置，数据库初始化成功后才替换为正式 `config.php`。
- 如果数据库初始化失败，不会留下指向半初始化数据库的配置。
- `config.php` 默认权限为 `0640`。
- 生产环境建议把 `config.php` 放到 Web 根目录之外，例如 `/etc/qsl-manager/config.php`。
- 安装完成后建议删除或禁止访问 `install.php`，避免安装入口暴露。

## 方式二：命令行部署

适合正式服务器。

```bash
cd /path/to/qsl-manager
sudo ./deploy/install.sh
```

脚本会：

- 检查 PHP 和扩展
- 复制程序到 `/var/www/html/qsl`，保留 `data/` 和 `config.php`
- 写入 `/etc/qsl-manager/config.php`
- 初始化数据库
- 生成 Apache 配置
- 禁止 Web 访问 `bin/`、`inc/`、`tests/`、`deploy/`、`docs/`、`data/`

MySQL 示例：

```bash
sudo QSL_DB_DRIVER=mysql \
  QSL_DB_HOST=127.0.0.1 \
  QSL_DB_PORT=3306 \
  QSL_DB_NAME=qsl_desk \
  QSL_DB_USER=qsl \
  QSL_DB_PASS='数据库密码' \
  ./deploy/install.sh
```

### 已有配置时重新部署

脚本会保留已有 `config.php`，不会覆盖数据库密码和 Wavelog token。

安装脚本会：

- 初始化时不再依赖未定义的 `MY_CALL`
- 如果项目根目录存在 `config.php`，保持 `0640`，不会改成全局可读
- 不会把 `tests/`、`data/`、`config.php` 部署到 Web 目录

## 演示账号

安装完成后可手动生成演示账号：

```bash
sudo -u www-data php bin/demo-seed.php --config /etc/qsl-manager/config.php
```

默认演示账号：

```text
账号：DEMO1
密码：Demo12345!
```

演示账号是操作员，只能操作自己的 DEMO 数据。演示地址、电话和 QSO 都是示例数据。

> `Demo12345!` 是公开演示密码。如果站点包含真实数据，或不允许任何人登录演示账号，请修改密码或删除 `DEMO1`。

修改密码：

```bash
sudo -u www-data php bin/demo-seed.php \
  --config /etc/qsl-manager/config.php \
  --password '新的至少 8 位密码'
```

## 安装后的检查

```bash
# PHP 语法
php -l install.php
php -l bin/demo-seed.php
php -l bin/init.php

# 完整测试
php tests/run.php
```

浏览器检查：

- 登录管理员账号
- 打开「个人设置 → 本台与回邮」
- 打开「个人设置 → 卡片模板」
- 打开「打印队列」
- 上传一次卡面图片
- 生成一张 QSL 打印任务

## 升级

升级前先备份数据库和 `data/`：

```bash
sudo -u www-data php bin/backup.php --config /etc/qsl-manager/config.php
```

然后部署新代码，执行：

```bash
sudo -u www-data php bin/init.php --config /etc/qsl-manager/config.php
```

数据库 schema 会自动升级。

## 常见问题

### 安装器提示配置目录不可写

检查 `dirname($configPath)` 是否可写，而不是项目根目录。

如果使用 `/etc/qsl-manager/config.php`：

```bash
sudo chown root:www-data /etc/qsl-manager
sudo chmod 0750 /etc/qsl-manager
```

### 数据库连接失败

先确认 PHP 扩展已启用：

```bash
php -m | grep -E 'pdo_mysql|pdo_sqlite'
```

再确认数据库主机、端口、库名、用户和密码。

### 模板列表为空

schema 23 起模板存放在：

```text
qsl_template
qsl_template_field
qsl_template_widget
postcard_template
postcard_template_element
```

检查模板表是否创建：

```bash
php bin/init.php --config /etc/qsl-manager/config.php
```

### config.php 被 Web 访问

必须保证 Web 服务器禁止访问：

```text
config.php
data/
inc/
```

Apache 部署脚本会自动生成这些限制；Nginx 需要手动配置。

## 目录权限建议

```text
程序目录       root:www-data 0755
config.php     root:www-data 0640
data/          www-data:www-data 0770
```

不要把 `config.php` 提交到 Git，也不要用网页拖拽方式上传整个项目目录。
