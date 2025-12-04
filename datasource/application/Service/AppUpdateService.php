<?php

namespace app\Service;

use think\Db;

class AppUpdateService
{
    const IS_OPEN = [
        1 => '开放',
        0 => '内测',
    ];

    const SHOW_POPUP = [
        1 => '开启',
        0 => '关闭',
    ];

    const FORCE_UPDATE = [
        1 => '强制',
        0 => '非强制',
    ];

    const UPDATE_METHOD = [
        'store' => '应用商店',
        'wgt'   => '补丁包',
    ];

    const CLIENT_USER   = 'user';
    const CLIENT_SELLER = 'seller';
    const CLIENT        = [
        self::CLIENT_USER   => '用户端',
        self::CLIENT_SELLER => '商家端',
    ];

    public static function getIsOpenText($value)
    {
        return self::IS_OPEN[$value] ?? '未知';
    }

    public static function getShowPopupText($value)
    {
        return self::SHOW_POPUP[$value] ?? '未知';
    }

    public static function getForceUpdateText($value)
    {
        return self::FORCE_UPDATE[$value] ?? '未知';
    }

    public static function getUpdateMethodText($value)
    {
        return self::UPDATE_METHOD[$value] ?? '未知';
    }

    public static function getClientText($value)
    {
        return self::CLIENT[$value] ?? '未知';
    }
}
