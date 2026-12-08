<?php
declare(strict_types=1);
// 从标准输入读密码，输出 password_hash；供 install.sh 使用。
$password = stream_get_contents(STDIN);
if ($password === false || trim($password) === '') {
    fwrite(STDERR, "empty password\n");
    exit(2);
}
echo password_hash(trim($password), PASSWORD_DEFAULT), PHP_EOL;
