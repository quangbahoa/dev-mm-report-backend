<?php

namespace app\api\controller;

use app\api\controller\Location as location;
use app\api\model\Country as CountryModel;
use app\api\model\Lang;
use app\internal\model\traits\fetcher\Fetcher;
use think\Db;

class Country extends Common
{
    /**
     * 获取默认国家列表信息及对应的语言和货币
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getCountryList()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $countryList = (array)\app\api\model\Country::newModelQuery()
            ->with([
                \app\api\model\Country::RELATION_CURRENCY
            ])
            ->select();

        if (empty($countryList)) {
            datamsg(400, '获取默认国家列表失败', ['status' => 400], false);
        }

        $resultData = array_reduce(
            $countryList,
            (function () use ($countryList) {
                /** @var Fetcher<Lang> $langsProvider */
                $langProvider = Lang::createIDFetcher(...array_map(
                    fn(\app\api\model\Country $country) => $country->getLangId(),
                    $countryList
                ));

                return function (array $carry, \app\api\model\Country $country) use ($langProvider) {
                    if (!isset($carry[$country->getInitials()])) {
                        $carry[$country->getInitials()]['letter'] = $country->getInitials();
                    }

                    $lang = $langProvider->fetch($country->getLangId());

                    $carry[$country->getInitials()]['list'][] = [
                        'id'                => $country->id,
                        'country_cname'     => lang($country->getChineseName()),
                        'country_ename'     => $country->getEnglishName(),
                        'country_bname'     => $country->getLocalName(),
                        'country_initials'  => $country->getInitials(),
                        'country_code'      => $country->getCountryCode(),
                        'country_img'       => $country->getCountryImg(),
                        'lang_id'           => $country->getLangId(),
                        'currency_id'       => $country->getCurrencyID(),
                        'currency_name'     => $country->getCurrencyName(),
                        'currency_symbol'   => $country->getCurrencySymbol(),
                        'currency_code'     => $country->getCurrencyCode(),
                        'currency_exchange' => $country->getCurrencyExchange(),
                        'lang_code'         => $lang ? $lang->lang_code : '',
                        'lang_code_front'   => $lang ? $lang->lang_code_front : '',
                    ];

                    return $carry;
                };
            })(),
            []
        );

        datamsg(200,'获取默认国家列表成功', $resultData, false);
    }

    /**
     * 获取国家列表
     * @return void
     */
    public function getCountries()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $countryLst = Db::name('country')->where(['checked' => 1])->order('id asc')->select();
        datamsg(200, '获取国家列表成功', $countryLst);
    }

    /**
     * 通过经纬度获取国家信息
     * @param $longitude，经度
     * @param $latitude，纬度
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getCountryDefault()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $plugins = db('plugin')->where('name', 'country')->find();
        if (!$plugins) {
            datamsg(400, '未安装插件', array('status' => 400));
        }

        $location         = new location();
        $webconfig        = $this->webconfig;
        $ak               = $webconfig['map_key'];
        $data             = input('post.');
        $longitude        = $data['longitude'];
        $latitude         = $data['latitude'];
        $country_code_iso = $location->getAddressComponent($ak, $longitude, $latitude);
        $country_code     = $country_code_iso['result']['addressComponent']['country_code_iso'];
        if (empty($country_code)) {
            $country_code = "CHN";
        }
        $countryModel = new CountryModel();
        $countryList  = $countryModel->getCountryDefault($country_code);
        if (empty($countryList)) {
            $countryList = $countryModel->getCountryStatus();
        }
        $countryRes['id']                            = $countryList['id'];
        $countryRes['country_cname']                 = $countryList['country_cname'];
        $countryRes['country_ename']                 = $countryList['country_ename'];
        $countryRes['country_bname']                 = $countryList['country_bname'];
        $countryRes['country_code']                  = $countryList['country_code'];
        $countryRes['country_img']                   = $countryList['country_img'];
        $countryRes['lang_id']                       = $countryList['lang_id'];
        $countryRes['currency']['currency_id']       = $countryList['currency_id'];
        $countryRes['currency']['currency_name']     = $countryList['currency_name'];
        $countryRes['currency']['currency_symbol']   = $countryList['currency_symbol'];
        $countryRes['currency']['currency_code']     = $countryList['currency_code'];
        $countryRes['currency']['currency_exchange'] = $countryList['currency_exchange'];
        if ($countryRes) {
            $countryRes['country_img'] = $webconfig['weburl'] . '/' . $countryRes['country_img'];
            datamsg(200, '获取默认国家列表成功', $countryRes);
        } else {
            datamsg(400, '未安装插件', array('status' => 400));
        }
    }

    //国家列表改写数组
    public function array_val_chunk($array)
    {
        $result = array();
        $ar2    = [];
        foreach ($array as $key => $value) {
            foreach ($array as $k => $val) {
                if ($value['country_initials'] == $val['country_initials']) {
                    $ar2['letter'] = $val['country_initials'];
                    $ar2['list'][] = $val;
                }
            }
            $result[$value['country_initials']] = $ar2;
            $ar2                                = [];
        }
        return $result;
    }
}
