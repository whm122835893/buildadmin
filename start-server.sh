#!/usr/bin/env bash
# 启动 BuildAdmin 内置 PHP 服务（数字藏品后台）
cd /workspace/buildadmin
export PHP_CLI_SERVER_WORKERS=8
exec php -S 0.0.0.0:8000 -t /workspace/buildadmin/public /workspace/buildadmin/public/router.php
