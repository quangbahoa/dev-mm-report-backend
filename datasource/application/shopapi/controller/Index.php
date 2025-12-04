<?php

namespace app\shopapi\controller;

use app\Service\AppUpdateService;
use app\Service\PopupService;
use app\shopapi\controller\Common;
use think\Db;

class Index extends Common
{
    public function index()
    {
        $webconfig = $this->webconfig;
        $this->assign('webconfig', $webconfig);
        return $this->fetch();
    }

    public function index_v3()
    {

        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $shopId  = $tokenRes['shop_id'];
        }

        $wallets    = Db::name('shop_wallet')->where('shop_id', $shopId)->find();
        $ordercount = Db::name('order')->where('shop_id', $shopId)->count();

        $nowtime = time();
        $year    = date('Y', time());
        $year2   = $year + 1;
        $month   = date('m', time());
        $month2  = $month + 1;

        $day       = date('d', time());
        $nowmonth  = strtotime($year . '-' . $month . '-01 00:00:00');
        $lastmonth = strtotime($year . '-' . $month2 . '-01 00:00:00');
        $nowyear   = strtotime($year . '-01-01 00:00:00');
        $lastyear  = strtotime($year2 . '-01-01 00:00:00');

        // 全部已支付订单
        $order_num = Db::name('order')->where('shop_id', $shopId)->where('state', 1)->count();
        // 本月所有订单
        $month_order_num_all = Db::name('order')->where('shop_id', $shopId)->whereTime('addtime', 'm')->count();
        // 本月已支付订单
        $month_order_num = Db::name('order')->where('shop_id', $shopId)->where('state', 1)->whereTime('addtime', 'm')->count();
        // 本月已成交订单
        $deal_num = Db::name('order')->where('shop_id', $shopId)->whereTime('addtime', 'm')->where('order_status', 1)->count();
        // 本月待支付订单
        $dai_num = Db::name('order')->where('shop_id', $shopId)->whereTime('addtime', 'm')->where('state', 0)->count();
        // 本月售后订单
        $shou_num = Db::name('order')->where('shop_id', $shopId)->whereTime('addtime', 'm')->where('shouhou', 1)->count();

        if ($month_order_num_all > 0) {
            $deal_lv = sprintf("%.2f", $deal_num / $month_order_num_all) * 100;
            $dai_lv  = sprintf("%.2f", $dai_num / $month_order_num_all) * 100;
            $shou_lv = sprintf("%.2f", $shou_num / $month_order_num_all) * 100;
        } else {
            $deal_lv = 0;
            $dai_lv  = 0;
            $shou_lv = 0;
        }

        $month_salenum = Db::name('order_goods')->alias('a')->join('sp_order b', 'a.order_id=b.id', 'INNER')->where('b.shop_id', $shopId)->where('b.state', 1)->where('b.addtime', 'egt', $nowmonth)->where('b.addtime', 'lt', $lastyear)->count();
        $month_tuinum  = Db::name('order_goods')->alias('a')->join('sp_order b', 'a.order_id = b.id', 'INNER')->where('b.shop_id', $shopId)->where('a.th_status', 'in', '1,2,3,4')->where('b.state', 1)->where('b.addtime', 'egt', $nowmonth)->where('b.addtime', 'lt', $lastyear)->count();
        $month_huannum = Db::name('order_goods')->alias('a')->join('sp_order b', 'a.order_id = b.id', 'INNER')->where('b.shop_id', $shopId)->where('a.th_status', 'in', '5,6,7,8')->where('b.state', 1)->where('b.addtime', 'egt', $nowmonth)->where('b.addtime', 'lt', $lastyear)->count();

        $monthSalenumStr = '';
        $monthTuinumStr  = '';
        $monthHuannumStr = '';
        // 全年各月销售量、退款量、换货量
        for ($i = 1; $i <= 12; $i++) {
            $monthSalenum = Db::name('order_goods')->alias('a')->join('sp_order b', 'a.order_id=b.id', 'INNER')->where('b.shop_id', $shopId)->where('b.state', 1)->where("FROM_UNIXTIME(b.addtime,'%m') = " . $i)->where('b.addtime', '>', $nowyear)->count();
            $monthTuinum  = Db::name('order_goods')->alias('a')->join('sp_order b', 'a.order_id = b.id', 'INNER')->where('b.shop_id', $shopId)->where('a.th_status', 'in', '1,2,3,4')->where('b.state', 1)->where("FROM_UNIXTIME(b.addtime,'%m') = " . $i)->where('b.addtime', '>', $nowyear)->count();
            $monthHuannum = Db::name('order_goods')->alias('a')->join('sp_order b', 'a.order_id = b.id', 'INNER')->where('b.shop_id', $shopId)->where('a.th_status', 'in', '5,6,7,8')->where('b.state', 1)->where("FROM_UNIXTIME(b.addtime,'%m') = " . $i)->where('b.addtime', '>', $nowyear)->count();
            $i < 12 ? $separator = ',' : $separator = '';
            $monthSalenumStr .= $monthSalenum . $separator;
            $monthTuinumStr  .= $monthTuinum . $separator;
            $monthHuannumStr .= $monthHuannum . $separator;
        }

        // 总营业额
        $totalTurnover = Db::name('order')->where('state', '1')->where('shop_id', $shopId)->sum('goods_price');

        $data                    = [];
        $data['order_num']       = $order_num;
        $data['month_order_num'] = $month_order_num;
        $data['wallet_price']    = $wallets['price'];
        $data['ordercount']      = $ordercount;
        $data['deal_lv']         = $deal_lv;
        $data['dai_lv']          = $dai_lv;
        $data['shou_lv']         = $shou_lv;
        $data['month_salenum']   = $month_salenum;
        $data['month_tuinum']    = $month_tuinum;
        $data['month_huannum']   = $month_huannum;
        $data['totalTurnover']   = $totalTurnover;
        $data['month']           = date('n', time());
        $data['year']            = $year;
        $data['monthSalenumStr'] = $monthSalenumStr;
        $data['monthTuinumStr']  = $monthTuinumStr;
        $data['monthHuannumStr'] = $monthHuannumStr;
        datamsg(200, '获取店铺主页信息成功', $data);
    }

    public function getLatestLanguage()
    {
        $lang     = input('lang');
        $version  = input('version');
        $filePath = APP_PATH . "lang/seller/$lang.json";
        // 检查文件是否存在
        if (!file_exists($filePath)) {
            api_throw('Language file not found');
        }
        $fileContent = file_get_contents($filePath);
        $langData    = json_decode($fileContent, true);
        if ($version == $langData['version']) {
            api_return();
        }
        api_return($langData);
    }

    public function getSettingMenu()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess']);
        }

        api_return([
            [
                'type' => 'page',
                'name' => lang('公司信息'),
                'link' => '/pagesB/article/detail?type=2&id=65',
            ],
        ]);
    }

    public function storeFcmToken()
    {
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }
        $device = input('device');
        if ($device == ''){
            return api_return();
        }

        $token = input('fcm_token');
        if ($token == ''){
            return api_return();
        }
        $token_hash = md5($token);
        $fcm_token = Db::name('fcm_token')->where('token_hash', $token_hash)->find();
        if ($fcm_token == null) {
            Db::name('fcm_token')->insert([
                'token_hash' => $token_hash,
                'token' => $token,
                'created_at' => date('Y-m-d H:i:s'),
                'device' => $device,
                'client' => 'seller'
            ]);
        }
        return api_return();
    }

    public function storeFcmTokenWithUser()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id  = $tokenRes['shop_id'];
        $user_id = Db::name('member')->where('shop_id', $shop_id)->value('id');

        $token = input('fcm_token');
        if ($token == ''){
            return api_return();
        }
        $device = input('device');
        if ($device == ''){
            return api_return();
        }
        $token_hash = md5($token);

        $user_record  = Db::name('fcm_token')->where('user_id', $user_id)->find();
        $token_record  = Db::name('fcm_token')->where('token_hash', $token_hash)->find();
        if ($user_record != null && $token_record != null){
            if ($token_record['user_id'] != $user_id){
                Db::name('fcm_token')->where('token_hash', $user_record['token_hash'])->delete();
            }
            Db::name('fcm_token')->where('token_hash', $token_hash)->update(['user_id' => $user_id, 'device' => $device]);
        }else if ($user_record == null && $token_record == null){
            Db::name('fcm_token')->where('user_id', $user_id)->insert([
                'token_hash' => $token_hash,
                'token' => $token,
                'user_id' => $user_id,
                'created_at' => date('Y-m-d H:i:s'),
                'device' => $device,
                'client' => 'seller'
            ]);
        }else if ($token_record != null){
            Db::name('fcm_token')->where('token_hash', $token_hash)->update(['user_id' => $user_id, 'device' => $device]);
        }else if ($user_record != null){
            Db::name('fcm_token')->where('user_id', $user_id)->update(['token_hash' => $token_hash, 'token' => $token, 'device' => $device]);
        }

        return api_return();
    }

    public function getPopup()
    {
        $platform = input('platform');
        $showPage = input('show_page');
        $lastId = input('last_id');
        $popup = PopupService::getValidPopup($platform, $showPage, $lastId);

        datamsg(200, 'success', $popup);
    }

    public function getAppLatestVersion()
    {
        $platform = input('platform');
        $version_code = input('version_code', 0);
        $version = Db::name('app_update_config')->where('client', AppUpdateService::CLIENT_SELLER)->where('platform', $platform)->where('version_code', '>', $version_code)->order('id', 'desc')->find();
        if ($version != null){
            $update_content = json_decode($version['update_content'], true);
            foreach ($update_content as $lang => $item){
                $version['update_content_'.$lang] = $item;
            }
        }

        datamsg(200, 'success', $version);
    }
}