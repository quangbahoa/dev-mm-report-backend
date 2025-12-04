<?php

namespace app\Service;

use think\Db;

class PopupService
{
    // 平台
    const PLATFORM_USER_MOBILE   = 'user_mobile';
    const PLATFORM_USER_WEB      = 'user_web';
    const PLATFORM_SELLER_MOBILE = 'seller_mobile';
    const PLATFORM_SELLER_WEB    = 'seller_web';

    const PLATFORMS = [
        self::PLATFORM_USER_MOBILE   => '买家移动端',
        self::PLATFORM_USER_WEB      => '买家WEB端',
        self::PLATFORM_SELLER_MOBILE => '商家移动端',
        self::PLATFORM_SELLER_WEB    => '商家WEB端',
    ];

    const FREQUENCIES_ONCE_PRE_ENTRY = 'once_pre_entry';
    const FREQUENCIES_ONLY_ONCE      = 'only_once';

    // 弹窗频率
    const FREQUENCIES = [
        self::FREQUENCIES_ONCE_PRE_ENTRY => '每次进入展示一次',
        self::FREQUENCIES_ONLY_ONCE      => '只弹一次',
        // 'once_per_day' => '每天一次',
//        'always'         => '每次都弹',
    ];

    const SHOW_PAGES = [
        'home' => '首页',
    ];

    public static function getPlatformText(string $key): string
    {
        return self::PLATFORMS[$key] ?? '未知';
    }

    public static function getFrequencyText(string $key): string
    {
        return self::FREQUENCIES[$key] ?? '未知';
    }

    public static function getShowPageText(string $key): string
    {
        return self::SHOW_PAGES[$key] ?? '未知';
    }

    // 时间重叠检查
    public static function hasTimeConflict($platform, $start, $end, $excludeId = null)
    {
        $start = strtotime($start);
        $end   = strtotime($end);
        $query = Db::name('popup_config')
            ->where('platform', $platform)
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start);
        if ($excludeId) {
            $query->where('id', '<>', $excludeId);
        }
        return $query->count() > 0;
    }

    public static function getActivePopupConfig(string $platform, $showPage = '')
    {
        $query = Db::name('popup_config')
            ->where('is_show', 1)
            ->where('platform', $platform)
            ->where('start_time', '<=', time())
            ->where('end_time', '>=', time());
        if ($showPage != '') {
            $query->where('show_page', $showPage);
        }

        return $query->order('id desc')->find();
    }

    public static function popupCondition($popup, $last_id = null)
    {
        if ($popup == null || $last_id == null) {
            return $popup;
        }
        switch ($popup['frequency']) {
            case PopupService::FREQUENCIES_ONCE_PRE_ENTRY:
                break;
            case PopupService::FREQUENCIES_ONLY_ONCE:
                if ($last_id == $popup['id']) {
                    $popup = null;
                }
                break;
        }
        return $popup;
    }

    public static function getValidPopup(string $platform, ?string $showPage = null, ?int $lastId = null)
    {
        // 获取基础配置
        $popup = self::getActivePopupConfig($platform, $showPage);

        // 应用过滤条件
        return self::popupCondition($popup, $lastId);
    }
}
