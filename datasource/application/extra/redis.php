<?php

use think\Env;

return [
    // 数据库类型
    'host' => Env::get('REDIS_HOST', 'localhost'),
    // 服务器地址
    'port' => Env::get('REDIS_PORT', '6379'),
];
