<?php

namespace app\api\controller;

use app\api\model\ApplyConfig;
use app\api\model\GoodsIcon;
use app\api\model\GoodsShop;
use app\api\model\HomeGoodsRecommend;
use app\Service\AppUpdateService;
use app\Service\GoodsService;
use app\Service\ImageUrlHandlerService;
use app\Service\PopupService;
use think\Db;
use app\api\model\Seckill;
use app\api\model\Assemble;
use app\api\model\Goods as GoodsModel;
use app\api\model\Live as LiveModel;
use function app\internal\moneyCalculator;
use function app\internal\moneyCurrency;
use function app\internal\moneyFormatAmounts;

/**
 * @title 首页
 * @description 首页相关接口
 */
class Index extends Common
{

    public function index()
    {
        abort(404);
    }

    /**
     * @首页信息
     */
    public function indexInfo()
    {
        // 验证api_token
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        //ICON
        $data['icon'] = Db::name('icon')->field('id,title,img,url,type')
            ->where(['status' => 1])->order(['sort' => 'DESC', 'id' => 'DESC'])->select();

        //直播
        $data['live'] = [];

        //热门搜索
//        $data['hot_search'] = Db::name('search_hot')
//            ->where('not_display', 0)
//            ->order(['sort' => 'DESC', 'id' => 'DESC'])
//            ->value('keyword');
        $hot_search_arr = [];
        $langId = Db::name('lang')->where('lang_code', $this->langCode)->value('id');
        $search_hot = Db::name('search_hot')
            ->where('not_display', 0)
            ->order(['sort' => 'DESC', 'id' => 'DESC'])->select();
        foreach ($search_hot as $key => $item) {
            if (!empty($langId)) {
                $item['keyword'] = Db::name('search_hot_lang')
                    ->where('search_hot_id', $item['id'])
                    ->where('lang_id', $langId)->value("keyword_name");
            }
            $search_hot[$key] = $item;
            $hot_search_arr[] = $item['keyword'];
        }
        $data['hot_search'] = $hot_search_arr;

        //优选好物
        $data['like_goods'] = Db::name('like_goods')->field('id,start,end')
            ->where(['end' => ['>', time()], 'status' => ['=', 1]])
            ->find();
        $data['like_goods']['time_out'] = getFormDate($data['like_goods']['end']-time(),false);
        $data['like_goods']['goods_arr'] = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id = b.id')
//            ->join('goods_icon c', 'a.icon = c.id', 'LEFT')
            ->field('a.id,b.goods_name,b.thumb_url,a.price,a.sale,a.shop_id,a.goods_id,b.icon_id')
            ->where(['a.status' => ['=', 1], 'a.like_id' => ['=', $data['like_goods']['id']]])
            ->select();
        foreach ($data['like_goods']['goods_arr'] as $k=>&$goods){
            if($goods['icon_id']){
                foreach (explode(',',$goods['icon_id']) as $item){
                    $goods_icon = Db::name('goods_icon')->where(['id'=>$item,'status'=>1])->find();
                    $goods['goods_icon'][$goods_icon['type']] = $goods_icon['img'];
                }
            }
            $goods['goods_name'] = $this->getGoodsLangName($goods['goods_id'],$this->langCode);
        }

        datamsg(200, '获取信息成功', $data);
    }

    //推荐商品信息
    public function getGoodsList()
    {
        // 验证api_token
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $page     = max((int)input('post.page'), 1);
        $pageSize = input('?post.page_size') ? min((int)input('post.page_size'), 100) : 10;

        $goodsList = (function () {
            $alias = GoodsShop::modelName();
            $query = GoodsShop::newModelQuery()
                ->alias($alias)
                ->whereByOnSale()
                ->whereByShopOpened();

            // 自营保证金
            if (ApplyConfig::selfDepositRequired()) {
                $query->whereBySelfDepositPaid();
            }

            $query->whereByRecommend();

            return $query;
        })()
            ->limit($pageSize)
            ->orderRaw('RAND()')
            ->select();
        $resultData = (function () use ($goodsList) {
            $goodsList = load_relation($goodsList, [
                GoodsShop::RELATION_GOODS => [\app\internal\model\Goods::RELATION_GOODS_LANG_NAMES],
                GoodsShop::RELATION_GOODS_OPTION_SHOPS,
            ]);

            $avgStars         = \app\api\model\Comment::fetchAvgGoodsStarsByGoodsIDS(...array_column($goodsList, 'goods_id'));
            $goodsIconFetcher = GoodsIcon::createIDFetcher(...array_reduce((array)$goodsList, fn(array $carry, GoodsShop $goodsShop) => array_merge($carry, $goodsShop->goods->getIconIDs()), []));

            return array_map(function (GoodsShop $shopGoods) use ($avgStars, $goodsIconFetcher) {
                $data = array_merge(
                    array_merge(
                        $shopGoods->visible(['id', 'shop_id', 'goods_id'])->toArray(),
                        [
                            'price'     => $shopGoods->getDisplayPrice(),
                            'hasoption' => $shopGoods->isMultipleOption() ? \app\internal\model\Goods::HAS_OPTION_TRUE : \app\internal\model\Goods::HAS_OPTION_FALSE,
                        ]
                    ),
                    array_merge(
                        $shopGoods->goods->visible(['leixing', 'sale_num', 'icon_id', 'market_price', 'shop_price'])->toArray(),
                        [
                            'goods_name' => $shopGoods->goods->getGoodsLangName($this->langID()),
                            'thumb_url'  => url_format($shopGoods->goods->thumb_url),
                        ]
                    ),
                    [
                        'coupon'    => 0,
                        'goodsType' => 1,
                        'star'      => \app\api\model\Comment::avgStarFormat((float)$avgStars[$shopGoods->goods_id]),
                        'currency'  => moneyCurrency()->symbol(),
                    ]
                );

                $data['discount_ratio'] = moneyCalculator()->percentageDifference($data['price'], $data['market_price']);

                if (!empty($shopGoods->goods->getIconIDs())) {
                    $data['goods_icon'] = array_reduce($shopGoods->goods->getIconIDs(), function (array $carry, int $iconID) use ($goodsIconFetcher) {
                        $icon = $goodsIconFetcher->fetch($iconID);
                        return $icon ? array_merge($carry, [$icon['type'] => $icon['img']]) : $carry;
                    }, []);
                }

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price', 'market_price', 'shop_price']))
                ));
            }, $goodsList);
        })();

        datamsg(200, '获取商品信息成功', $resultData, false);
    }

    /**
     * 首页推荐
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getHomeGoodsList()
    {
        // 验证api_token
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $page = max((int)input('post.page'), 1);
        $size = min(max((int)input('post.size', 10), 1), 100);

        $goodsList = (function () {
            $alias = GoodsShop::modelName();
            $query = GoodsShop::newModelQuery()
                ->alias($alias)
                ->whereByOnSale()
                ->whereByShopOpened();

            // 自营保证金
            if (ApplyConfig::selfDepositRequired()) {
                $query->whereBySelfDepositPaid();
            }

            // 首页推荐
            $query->where(function ($query) use($alias) {
                $query->whereExists(
                    (new HomeGoodsRecommend())->fetchSql()->whereExp('goods_shop_id', "= `{$alias}`.`id`")->column('1')
                );
            });

            // 排序 按 HomeGoodsRecommend 的sort desc
            $homeGoodsRecommendTable = (new HomeGoodsRecommend())->getTable();
            $query->join($homeGoodsRecommendTable, "{$homeGoodsRecommendTable}.goods_shop_id = `{$alias}`.id")
                ->field("{$alias}.*")
                ->orderRaw("{$homeGoodsRecommendTable}.sort desc, RAND()");
            return $query;
        })()
            ->page($page, $size)
            // ->limit($size)
            // ->orderRaw('RAND()')
            ->select();

        $resultData = (function () use ($goodsList) {
            $goodsList = load_relation($goodsList, [
                GoodsShop::RELATION_GOODS => [\app\internal\model\Goods::RELATION_GOODS_LANG_NAMES],
                GoodsShop::RELATION_GOODS_OPTION_SHOPS,
            ]);

            $avgStars         = \app\api\model\Comment::fetchAvgGoodsStarsByGoodsIDS(...array_column($goodsList, 'goods_id'));
            $goodsIconFetcher = GoodsIcon::createIDFetcher(...array_reduce((array)$goodsList, fn(array $carry, GoodsShop $goodsShop) => array_merge($carry, $goodsShop->goods->getIconIDs()), []));

            return array_map(function (GoodsShop $shopGoods) use ($avgStars, $goodsIconFetcher) {
                $data = array_merge(
                    array_merge(
                        $shopGoods->visible(['id', 'shop_id', 'goods_id', 'price'])->toArray(),
                        [
                            'price' => $shopGoods->getDisplayPrice(),
                            'hasoption'  => $shopGoods->isMultipleOption() ? \app\internal\model\Goods::HAS_OPTION_TRUE : \app\internal\model\Goods::HAS_OPTION_FALSE,
                        ]
                    ),
                    array_merge(
                        $shopGoods->goods->visible(['leixing', 'sale_num', 'icon_id', 'market_price', 'shop_price'])->toArray(),
                        [
                            'goods_name' => $shopGoods->goods->getGoodsLangName($this->langID()),
                            // 'thumb_url'  => url_format($shopGoods->goods->thumb_url),
                            'thumb_url' => ImageUrlHandlerService::getAdjustedImageUrl($shopGoods->goods->thumb_url, 'getHomeGoodsList'),
                        ]
                    ),
                    [
                        'coupon'    => 0,
                        'goodsType' => 1,
                        'star'      => \app\api\model\Comment::avgStarFormat((float)$avgStars[$shopGoods->goods_id]),
                        'currency'  => moneyCurrency()->symbol(),
                    ]
                );

                $data['discount_ratio'] = moneyCalculator()->percentageDifference($data['price'], $data['market_price']);

                if (!empty($shopGoods->goods->getIconIDs())) {
                    $data['goods_icon'] = array_reduce($shopGoods->goods->getIconIDs(), function (array $carry, int $iconID) use ($goodsIconFetcher) {
                        $icon = $goodsIconFetcher->fetch($iconID);
                        return $icon ? array_merge($carry, [$icon['type'] => $icon['img']]) : $carry;
                    }, []);
                }

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price', 'market_price', 'shop_price']))
                ));
            }, $goodsList);
        })();


        datamsg(200, '获取商品信息成功', $resultData, false);
    }

    // 平台客服热线
    public function getServiceHotline()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $serviceHotline = $this->webconfig['web_telephone'];
        datamsg(200, '获取成功', array('serviceHotline' => $serviceHotline));
    }

    // 平台客服热线
    public function getServiceUserToken()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $serviceUser = Db::name('member')->where('shop_id', 1)->field('id,user_name,headimgurl')->find();
        $serviceUserToken = Db::name('member_token')->where('user_id', $serviceUser['id'])->value('token');
        datamsg(200, '获取成功', array('service_user_token' => $serviceUserToken, 'user_name' => $serviceUser['user_name'], 'headimgurl' => head_img_url($serviceUser['headimgurl'])));
    }

    // 获取首页橱窗信息
    public function getIndexShowcase()
    {
        // 验证api_token
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }

        $goodsModel = new GoodsModel();
        $webconfig = $this->webconfig;

        // 秒杀
        $data['seckill']['title'] = '限时秒杀';
        $data['seckill']['slogan'] = '享惊喜折扣';
        $data['seckill']['tag'] = '秒杀Tag';
        $data['seckill']['tag_bg_color'] = '#ff4444';
        $data['seckill']['list'] = Seckill::getRecommendSeckill(4);
        foreach ($data['seckill']['list'] as $k => $v) {
            $data['seckill']['list'][$k]['thumb_url'] = url_format($v['thumb_url'], $webconfig['weburl']);
            $sekillPrice = $goodsModel->getGoodsShowPrice($v['goods_id'], 'seckill', 'list');
            $data['seckill']['list'][$k]['price'] = $sekillPrice['seckill_price'];
            $data['seckill']['list'][$k]['shop_price'] = $sekillPrice['shop_price'];
        }

        // 拼团
        $data['assemble']['title'] = '人人拼团';
        $data['assemble']['slogan'] = '省钱省心';
        $data['assemble']['tag'] = '拼团Tag';
        $data['assemble']['tag_bg_color'] = '#ff5d7b';
        $data['assemble']['list'] = Assemble::getRecommendAssemble(10);
        foreach ($data['assemble']['list'] as $k => $v) {
            $data['assemble']['list'][$k]['thumb_url'] = url_format($v['thumb_url'], $webconfig['weburl']);
        }

        // 新品首发
        $data['new_goods']['title'] = '新品首发';
        $data['new_goods']['slogan'] = '美好新生活';
        $data['new_goods']['tag'] = '新品Tag';
        $data['new_goods']['tag_bg_color'] = '#ff703a';
        $data['new_goods']['list'] = $goodsModel->getTagGoods('is_new', 10);
        foreach ($data['new_goods']['list'] as $k => $v) {
            $data['new_goods']['list'][$k]['thumb_url'] = url_format($v['thumb_url'], $webconfig['weburl']);
        }

        $data['live']['title'] = '热门直播';
        $data['live']['slogan'] = '享优惠福利';
        $data['live']['tag'] = '热门直播Tag';
        $data['live']['tag_bg_color'] = '#ff4444';
        $data['live']['is_open'] = (int)$webconfig['open_or_not'];
        $liveModel = new LiveModel();
        $data['live']['list'] = $liveModel->getRecommendLiveRoom(8);
        foreach ($data['live']['list'] as $k => $v) {
            $data['live']['list'][$k]['cover'] = url_format($v['cover'], $webconfig['weburl']);
        }
        datamsg(200, '获取成功', set_lang($data));
    }


    /**
     * 获取首页顶部导航列表
     */
    public function getIndexNavList()
    {
        cookie('think_var', 'en-us');
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $list = db('category')->where(['pid' => 0, 'is_show' => 1])->field('id,cate_name')->order('sort DESC')->select();
        $tuian[0] = ['id' => -1, 'cate_name' => '首页'];
        $list = array_merge($tuian, $list);

        datamsg(200, '首页顶部导航列表', set_lang($list));

    }

    /**
     * 联系我们
     */
    public function contactUs()
    {
        $db_name = config("database.database");
        $is_exit_config = Db::query("select * from information_schema.TABLES where TABLE_SCHEMA='{$db_name}' AND TABLE_NAME='sp_contact_us'");
        if ($is_exit_config) {
            $contactUs = Db::name("contact_us")->select();
        } else {
            $contactUs = [];
        }

        $result = [];
        foreach ($contactUs as $key => $value) {
            $result[$value['name_key']] = $value['name_value'];
        }
        $response['status'] = $result && $result['status'] ? true : false;
        $response['img'] = $result && $result['img'] ? $result['img'] : "";
        datamsg(200, '首页顶部导航列表', $response);
    }

    public function getLatestLanguage()
    {
        $lang = input('lang');
        $version = input('version');
        $filePath = APP_PATH."lang/$lang.json";
        // 检查文件是否存在
        if (!file_exists($filePath)) {
            api_throw('Language file not found');
        }
        $fileContent = file_get_contents($filePath);
        $langData = json_decode($fileContent, true);
        if ($version == $langData['version']){
            api_return();
        }
        api_return($langData);
    }

    public function getNews()
    {
        $list = Db::name('news')->whereIn('id', [63,73,74,61,75,58,65])->field('id,ar_title')->select();
        datamsg(200, '获取成功', $list);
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
                'client' => 'user',
            ]);
        }
        return api_return();
    }

    public function storeFcmTokenWithUser()
    {
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }
        $user_id = $tokenRes['user_id'];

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
                'client' => 'user',
            ]);
        }else if ($token_record != null){
            Db::name('fcm_token')->where('token_hash', $token_hash)->update(['user_id' => $user_id, 'device' => $device]);
        }else if ($user_record != null){
            Db::name('fcm_token')->where('user_id', $user_id)->update(['token_hash' => $token_hash, 'token' => $token, 'device' => $device]);
        }

        return api_return();
    }

    public function getAlert()
    {
        $alert = Db::name('config')->where('ename', 'like', 'alert_%')
            ->field('ename,value')
            ->select();
        $alert = array_column($alert, 'value', 'ename');
        if ($alert['alert_status'] == 2 || $alert['alert_id'] == input('last_id')){
//        if ($alert['alert_status'] == 2){
            datamsg(200, '获取成功');
        }
        datamsg(200, '获取成功', [$alert]);
    }

    public function activity()
    {
        // 验证api_token
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $size = min(max((int)input('post.pageSize', 10), 1), 100);

        $goodsPageList = (function () {
            $alias = GoodsShop::modelName();
            $query = GoodsShop::newModelQuery()
                ->alias($alias)
                ->whereByOnSale()
                ->whereByShopOpened()
                ->where('shop_id', 296);//固定店铺商品

            // 自营保证金
            if (ApplyConfig::selfDepositRequired()) {
                $query->whereBySelfDepositPaid();
            }

            return $query;
        })()
            ->order('id', 'desc')
            ->paginate($size);

        $goodsList = $goodsPageList->items();

        $resultData = (function () use ($goodsList) {
            $goodsList = load_relation($goodsList, [
                GoodsShop::RELATION_GOODS => [\app\internal\model\Goods::RELATION_GOODS_LANG_NAMES],
                GoodsShop::RELATION_GOODS_OPTION_SHOPS,
            ]);

            $avgStars         = \app\api\model\Comment::fetchAvgGoodsStarsByGoodsIDS(...array_column($goodsList, 'goods_id'));
            $goodsIconFetcher = GoodsIcon::createIDFetcher(...array_reduce((array)$goodsList, fn(array $carry, GoodsShop $goodsShop) => array_merge($carry, $goodsShop->goods->getIconIDs()), []));

            return array_map(function (GoodsShop $shopGoods) use ($avgStars, $goodsIconFetcher) {
                $data = array_merge(
                    array_merge(
                        $shopGoods->visible(['id', 'shop_id', 'goods_id', 'price'])->toArray(),
                        [
                            'price' => $shopGoods->getDisplayPrice(),
                            'hasoption'  => $shopGoods->isMultipleOption() ? \app\internal\model\Goods::HAS_OPTION_TRUE : \app\internal\model\Goods::HAS_OPTION_FALSE,
                        ]
                    ),
                    array_merge(
                        $shopGoods->goods->visible(['leixing', 'sale_num', 'icon_id', 'market_price', 'shop_price'])->toArray(),
                        [
                            'goods_name' => $shopGoods->goods->getGoodsLangName($this->langID()),
                            // 'thumb_url'  => url_format($shopGoods->goods->thumb_url),
                            'thumb_url' => ImageUrlHandlerService::getAdjustedImageUrl($shopGoods->goods->thumb_url, 'getHomeGoodsList'),
                        ]
                    ),
                    [
                        'coupon'    => 0,
                        'goodsType' => 1,
                        'star'      => \app\api\model\Comment::avgStarFormat((float)$avgStars[$shopGoods->goods_id]),
                        'currency'  => moneyCurrency()->symbol(),
                    ]
                );

                $data['discount_ratio'] = moneyCalculator()->percentageDifference($data['price'], $data['market_price']);

                if (!empty($shopGoods->goods->getIconIDs())) {
                    $data['goods_icon'] = array_reduce($shopGoods->goods->getIconIDs(), function (array $carry, int $iconID) use ($goodsIconFetcher) {
                        $icon = $goodsIconFetcher->fetch($iconID);
                        return $icon ? array_merge($carry, [$icon['type'] => $icon['img']]) : $carry;
                    }, []);
                }

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price', 'market_price', 'shop_price']))
                ));
            }, $goodsList);
        })();

        $goodsPageList = $goodsPageList->toArray();
        $goodsPageList['data'] = $resultData;

        datamsg(200, '获取商品信息成功', $goodsPageList, false);
    }

    public function activityPageInfo()
    {
        $config = Db::name('config')->where('ename', 'like', 'activity_%')
            ->field('ename, value')
            ->select();
        $config = array_column($config, 'value', 'ename');
        $data = [
            'banner' => $config['activity_image1'],
            'header' => $config['activity_image2']
        ];
        datamsg(200, '获取成功', $data, false);
    }

    public function updateAlertId()
    {
        Db::name('config')->where('ename', 'alert_id')->setInc('value');
        datamsg(200, 'success');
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
        $version = Db::name('app_update_config')->where('client', AppUpdateService::CLIENT_USER)->where('platform', $platform)->where('version_code', '>', $version_code)->order('id', 'desc')->find();
        if ($version != null){
            $update_content = json_decode($version['update_content'], true);
            foreach ($update_content as $lang => $item){
                $version['update_content_'.$lang] = $item;
            }
        }

        datamsg(200, 'success', $version);
    }
}
