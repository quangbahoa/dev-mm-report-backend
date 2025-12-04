<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------

// [ 应用入口文件 ]
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Session-Token");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Max-Age: " . (30 * 24 * 60 * 60));
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    // 直接响应 200 OK
    http_response_code(204);
    exit;
}
// 定义应用目录
define('APP_PATH', __DIR__ . '/../application/');
$module = '';
$default_module = 'admin';
$default_lang_switch = true;
//var_dump($_SERVER['HTTP_HOST']);
//exit;
switch($_SERVER['HTTP_HOST']){                        // 判断访问域名
    case 'kjdsshop.hqcases.com':
        $default_module = 'shop';
        $default_lang_switch = false;
        break;
    case 'kjdssupply.hqcases.com':
        $default_module = 'supplieradmin';
        break;
}
define('DEFAULT_MODULE', $default_module);
define('DEFAULT_LANG_SWITCH', $default_lang_switch);
// 加载框架引导文件
require __DIR__ . '/../thinkphp/start.php';
