<?php

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

/**
 * 语言模型
 */
final class Lang extends \app\internal\model\Lang
{
    /** @use IDFetcher */
    use IDFetcher;

    /**
     * 获取默认语言
     *
     * @throws ModelNotFoundException
     * @throws DbException
     * @throws DataNotFoundException
     */
    public static function fetchDefaultLang(): ?self
    {
        return (new Lang)->where('is_default', self::IS_DEFAULT_TRUE)->find();
    }

    // 旧

    // public function getLangList()
    // {
    //     $langData = db('lang')->select();
    //     $langList = [];
    //     foreach ($langData as $k => $v) {
    //         $langList[$k]['code']     = $v['lang_code_front'];
    //         $langList[$k]['language'] = $v['remark'];
    //     }
    //     return $langList;
    // }
    //
    // public function getValues($langId)
    // {
    //     $values = db('lang_value')->where('lang_id', $langId)->select();
    //     return $values;
    // }
    //
    // public function getKeyName($langKeyId)
    // {
    //     $keyName = db('lang_key')->where('id', $langKeyId)->value('key_name');
    //     return $keyName;
    // }
    //
    // public function getTabbarKeyName($where)
    // {
    //     $tabbarKeyId = db('lang_key')->where('key_name', 'in', $where)->select();
    //     return $tabbarKeyId;
    // }
    //
    // public function getValueName($id, $lang_id)
    // {
    //     $tabbarValueName = db('lang_value')->where(['lang_key_id' => $id, 'lang_id' => $lang_id])->value('value_name');
    //     return $tabbarValueName;
    // }
}
