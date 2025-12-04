<?php

namespace app\shop\model;

final class GoodsLang extends \app\internal\model\GoodsLang
{
    const DEFAULT_LANG_CODE = \app\internal\model\Lang::LANG_CODE_VI;

    // 多语言
    const LANG_CODES = [
        \app\internal\model\Lang::LANG_CODE_VI,
        \app\internal\model\Lang::LANG_CODE_EN
    ];

    /**
     * 是否为默认语言
     *
     * @param string $langCode
     * @return bool
     */
    public static function isDefaultLang(string $langCode): bool
    {
        return $langCode === self::DEFAULT_LANG_CODE;
    }
}