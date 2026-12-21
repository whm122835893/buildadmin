#!/usr/bin/env bash
# BuildAdmin 数字藏品后台 - 发布启动脚本（监听 $PORT，自动拉起 MariaDB）
PORT="${PORT:-8000}"

# 1. 确保数据库在运行（沙箱休眠恢复后 mysqld 不会自启）
if ! mysqladmin ping --silent 2>/dev/null; then
    mkdir -p /var/run/mysqld
    chown mysql:mysql /var/run/mysqld 2>/dev/null
    (mysqld_safe --user=mysql >/tmp/mysqld.log 2>&1 &)
    for i in $(seq 1 30); do
        mysqladmin ping --silent 2>/dev/null && break
        sleep 1
    done
fi

# 2. 启动 BuildAdmin
cd /workspace/buildadmin
export PHP_CLI_SERVER_WORKERS=8
exec php -S 0.0.0.0:"$PORT" -t /workspace/buildadmin/public /workspace/buildadmin/public/router.php
