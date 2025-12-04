<?php
declare(strict_types=1);

namespace app\shop\behavior;

use think\Config;
use think\Cookie;
use think\Lang;
use think\Request;

class SetLang
{
    const LANG_COOKIE_VAR = 'think_var';
    const DEFAULT_LANG = 'vnm';
    public function run(&$params)
    {
        if (IS_CLI === true) {
            return;
        }

        // 默认语言
        Lang::range(self::DEFAULT_LANG);

        if (!Cookie::has(self::LANG_COOKIE_VAR) || Cookie::get(self::LANG_COOKIE_VAR) === '') {
            Cookie::set(self::LANG_COOKIE_VAR, self::DEFAULT_LANG);
        }

        // 开启多语言机制 检测当前语言
        Config::get('lang_switch_on') && Lang::detect();
        $langRange = Lang::range();
        Request::instance()->langset($langRange);

        // 加载系统语言包
        Lang::load([
            THINK_PATH . 'lang' . DS . $langRange . EXT,
            APP_PATH . 'lang' . DS . $langRange . EXT,
        ]);
    }
}