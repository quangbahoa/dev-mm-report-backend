<?php

namespace app\api\model;

use app\internal\model\traits\fetcher\IDFetcher;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\exception\DbException;

class Country extends \app\internal\model\Country
{
    use IDFetcher;

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $model = new self();
        $model->scopeByChecked($query, true);
        $model->scopeOrderByInitials($query);
    }

    /**
     * 根据国家代码获取国家
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function FetchByCountryCode(string $countryCode): ?self
    {
        return (new Country)->where('country_code', $countryCode)->find();
    }


    // 旧
    /*
     * 获取国家
     * @param $num int 记录条数
     * */

    public function getCoutryLst()
    {
        $countryRes = db('country')->alias('a')
            ->field('a.id,a.country_cname,a.country_ename,a.country_initials,a.country_bname,a.country_code,a.country_img,
            a.lang_id,a.currency_id,b.currency_name,b.currency_symbol,b.currency_code,
            b.currency_exchange,c.lang_code,c.lang_code_front')
            ->join('currency b', 'a.currency_id = b.id', 'LEFT')
            ->join('lang c', 'a.lang_id = c.id', 'LEFT')
            ->where('a.checked', '1')
            ->order('a.country_initials')
            ->select();
        return $countryRes;
    }


    public function getCountryDefault($country_code)
    {
        $countrys = db('country')->alias('a')->field('a.id,a.country_cname,a.country_ename,a.country_bname,a.country_code,a.country_img,a.lang_id,a.currency_id,b.currency_name,b.currency_symbol,b.currency_code,b.currency_exchange')->join('currency b', 'a.currency_id = b.id', 'LEFT')->where('a.country_code', $country_code)->where('a.checked', '1')->find();
        return $countrys;
    }

    public function getCountryStatus()
    {
        $countrys = db('country')->alias('a')->field('a.id,a.country_cname,a.country_ename,a.country_bname,a.country_code,a.country_img,a.lang_id,a.currency_id,b.currency_name,b.currency_symbol,b.currency_code,b.currency_exchange')->join('currency b', 'a.currency_id = b.id', 'LEFT')->where('a.status', '1')->find();
        return $countrys;
    }

    public function getValues($langId)
    {
        $values = db('lang_value')->where('lang_id', $langId)->select();
        return $values;
    }

    public function getKeyName($langKeyId)
    {
        $keyName = db('lang_key')->where('id', $langKeyId)->value('key_name');
        return $keyName;
    }

    public function getTabbarKeyName($where)
    {
        $tabbarKeyId = db('lang_key')->where('key_name', 'in', $where)->select();
        return $tabbarKeyId;
    }

    public function getValueName($id, $lang_id)
    {
        $tabbarValueName = db('lang_value')->where(['lang_key_id' => $id, 'lang_id' => $lang_id])->value('value_name');
        return $tabbarValueName;
    }
}
