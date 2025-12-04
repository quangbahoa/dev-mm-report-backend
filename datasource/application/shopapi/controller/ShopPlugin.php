<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use QL\QueryList;
use think\Db;
use think\Exception;

class ShopPlugin extends Common{
    /**
     * 获取分类
     */
    public function getModifyPriceCate(){
        $cateres    = Db::name('category')->field('id,cate_name,tjgd,pid')->where("pid","<>",0)->order('sort asc')->select();
        datamsg(200, '获取分类成功',set_lang($cateres));
    }


    /**
     * 修改价格
     */
    public function shopUpdateModifyPrice(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $data = input('post.');
        $where = [];
        $where['related_goods_id'] = array('<>',0);
        $where['shop_id'] = $shopId;

        if($data['type'] == 1 ){
            $result = $this->validate($data, '\addons\modifyprice\validate\Modifyprice');
            if(true !== $result){
                datamsg(400,$result);
            }
        }
        if($data['type'] == 0){
            $result = $this->validate($data, '\addons\modifyprice\validate\Modifyprice1');
            if(true !== $result){
                datamsg(400,$result);
            }
        }
        if(!empty($data['cate_id'])){
            $where['cate_id'] = $data['cate_id'];
        }
        // 启动事务
        Db::startTrans();
        try{
            $goodss = db('goods')->where($where)->field('id,shop_price,shop_id,related_goods_id,cate_id,hasoption')->select();
            if($data['type'] == 0){
                foreach ($goodss as $k=>$v) {
                    db('goods')->where('id',$v['id'])->setInc('shop_price', $data['regular']);
                    if($v['hasoption'] == 1) {
                        db('goods_option')->where('goods_id',$v['id'])->setInc('shop_price',$data['regular']);
                        $min_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("shop_price","asc")->value("shop_price");
                        $max_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("shop_price","desc")->value("shop_price");
                        $min_market_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("market_price","asc")->value("market_price");
                        $max_market_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("market_price","desc")->value("market_price");
                        $updateData = [];
                        $updateData['min_price'] = $min_price;
                        $updateData['max_price'] = $max_price;
                        $updateData['zs_price'] = $min_price;
                        $updateData['min_market_price'] = $min_market_price;
                        $updateData['max_market_price'] = $max_market_price;
                        $updateData['count'] = 1;
                        Db::name("goods")->where("id",$v['id'])->update($updateData);
                    }
                }
            }

            if($data['type'] == 1){
                foreach ($goodss as $k=>$v) {
                    $price = intval($v['shop_price'] * ($data['scale']/100));
                    db('goods')->where('id',$v['id'])->setInc('shop_price',$price);
                    if($v['hasoption'] == 1) {
                        db('goods_option')->where('goods_id',$v['id'])->setInc('shop_price',$price);
                        $min_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("shop_price","asc")->value("shop_price");
                        $max_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("shop_price","desc")->value("shop_price");
                        $min_market_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("market_price","asc")->value("market_price");
                        $max_market_price = Db::name("goods_option")->where("goods_id",$v['id'])->order("market_price","desc")->value("market_price");
                        $updateData = [];
                        $updateData['min_price'] = $min_price;
                        $updateData['max_price'] = $max_price;
                        $updateData['zs_price'] = $min_price;
                        $updateData['min_market_price'] = $min_market_price;
                        $updateData['max_market_price'] = $max_market_price;
                        $updateData['count'] = 1;
                        Db::name("goods")->where("id",$v['id'])->update($updateData);
                    }
                }
            }


            // 提交事务
            Db::commit();
            datamsg(200,'修改成功');
        } catch (Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400,'修改失败');
        }
    }



    public function goodsCollection(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $currentShopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }


        $url = input('post.shop_url');
        $num = input('post.num');
        $file =ROOT_PATH.'addons/collection/config.php';
        $fileConfig = include_once($file);
        $key1 = $fileConfig['display']['value']['key'];
        if(!isset($key1) || empty($key1)){
            datamsg(400,"平台暂未配置密钥");
        }

        $key = ['key'];// 更改的键值名称
        $value = [$fileConfig['display']['value']['key']];// 对应的值
        for ($i = 0; $i < count($key); $i++) {
            $keys[$i] = '/\'' . $key[$i] . '\'(.*?),/';
            $values[$i] = "'". $key[$i]. "'". "=>" . "'".$value[$i] ."',";
        }
        $fileurl = $file;// 我的文件位置
        $string = file_get_contents($fileurl); //加载配置文件
        $string = preg_replace($keys, $values, $string); // 正则查找替换
        file_put_contents($fileurl, $string); // 写入配置文件

        if(!$url){
            datamsg(400,"商品地址不能为空");
        }

        //获取全站
        $tempu=parse_url($url);
        $wzurl=$tempu['host'];
        if($wzurl['host'] == 'shopee.tw'){
            unset($wzurl['path']);
        }
        $zd = substr($wzurl,strripos($wzurl,".")+1);
        $wz1 = mb_strpos($url,'i.');
        $shopId = substr($url,$wz1+2,9);

        $shopsItem = $this->getOneItems($shopId,$wzurl,$zd,$key1,1,$num);
        if($shopsItem['status'] == 1){
            $goodsNum = $this->getOneGoods($shopId,$wzurl,$zd,$key1,$shopsItem['data'],$num,$currentShopId);
        }elseif($shopsItem['status'] == 0){
            datamsg(400,$shopsItem['mess']);
        }

        if($goodsNum['status'] == 1){
            datamsg(200,$goodsNum['mess'],[]);
        }

        if($goodsNum['status'] == 0){
            datamsg(400,$goodsNum['mess']);
        }

    }



    /**
     * 获取单个店铺所以商品列表信息
     * @param $shops
     * @return mixed
     */
    public function getOneItems($shopsId,$wzurl,$zd,$key,$page=1,$num){
        $res = [];
        $ql =  QueryList::get('https://api09.99api.com/shopee/shopGoods?apikey='.$key.'&shopId='.$shopsId.'&market='.$zd.'&page='.$page);
        usleep(1000000);
        $data = $ql->getHtml();
        $ql->destruct();
        $data = json_decode($data,true);

        if($data['retcode'] == 4005){
            $value = array('status'=>0, 'mess'=>'请检查key是否正确');
            return $value;
        }

        if($data['retcode'] == 5000){
            $value = array('status'=>0, 'mess'=>'99api接口访问失败，请检查！');
            return $value;
        }


        if($data['retcode'] == 2000){
            $value = array('status'=>0, 'mess'=>'请检查商品链接是否正确');
            return $value;
        }
        $res = [];
        $res= $data['data']['items'];
        if($data['hasNext'] == true){
            $info = $this->getOneItems($shopsId,$wzurl,$zd,$key,$data['page']+1,$num);
            foreach ($info as $k => $v){
                array_push($res,$v);
            }
            if(count($res) == $num){
                $value = array('status'=>1, 'mess'=>'获取成功','data'=>$res);
                return $value;
            }
        }

        $value = array('status'=>1, 'mess'=>'获取成功','data'=>$res);
        return $value;
    }

    public function getOneGoods($shopsId,$wzurl,$zd,$key,$items,$num,$currentShopId=0){
        foreach ($items as $k => $v) {
            if($k == $num){
                $value = array('status'=>1, 'mess'=>'共获取'.($num).'条商品');
                return $value;
            }
            usleep(1000000);
            $ql1 = QueryList::get('https://api09.99api.com/shopee/goodsDetail?apikey=' . $key . '&itemId=' . $v['itemId'] . '&shopId=' . $shopsId . '&market='.$zd);
//            $ql1 = QueryList::get('https://api09.99api.com/shopee/goodsDetail?apikey=0D7B063CC04241BE3E01DA2466CAA549&itemId=9060234508&shopId=266774931&market=sg');
            $data1 = $ql1->getHtml();
            $ql1->destruct();
            $data1 = json_decode($data1, true);
            $price = [
                'price' => $data1['data']['price'],
                'price_min' => $data1['data']['priceMin'],
                'price_max' => $data1['data']['priceMax'],
                'price_min_before_discount' => $data1['data']['priceMinBeforeDiscount'],
                'price_max_before_discount' => $data1['data']['priceMaxBeforeDiscount'],
                'price_before_discount' => $data1['data']['priceBeforeDiscount'],
            ];

            if($data1['data']['priceMinBeforeDiscount']<1){
                $price['price_min_before_discount'] = $data1['data']['priceMin'];
            }
            if($data1['data']['priceMaxBeforeDiscount']<1){
                $price['price_max_before_discount'] = $data1['data']['priceMax'];
            }
            if($data1['data']['priceBeforeDiscount']<1){
                $price['price_before_discount'] = $data1['data']['priceMax'];
            }
            $related_goods_id = $this->addGoods($data1['data'],$wzurl,$price);
            $this->addGoods($data1['data'],$wzurl,$price,$currentShopId,$related_goods_id);
        }

        $value = array('status'=>1, 'mess'=>'共获取'.count($items).'条商品');
        return $value;
    }


    public function addGoods($data,$wzurl,$price,$currentShopId=0,$related_goods_id=0){
        $goodsInfo = $data;
        $data = [];
        $data['goods_name'] = filterEmoji($goodsInfo['name']);
        $data['search_keywords'] = filterEmoji($goodsInfo['name']);
        $data['market_price'] = intval($price['price_before_discount']/100000);
        $data['shop_price'] = intval($price['price']/100000);
        $data['min_market_price'] = intval($price['price_min_before_discount']/100000);
        $data['max_market_price'] = intval($price['price_max_before_discount']/100000);
        $data['min_price'] = intval($price['price_min']/100000);
        $data['max_price'] = intval($price['price_max']/100000);
        $data['zs_price'] = intval($price['price']/100000);
        $data['onsale'] = 0;
        $data['goods_desc'] = '<p class="hrQhmh">'.nl2br(filterEmoji($goodsInfo['description'])).'</p>';
        $data['keywords'] = filterEmoji($goodsInfo['name']);
        $data['goods_brief'] =filterEmoji($goodsInfo['name']);
        $data['addtime'] = time();
        $data['is_new'] = 1;
        $data['shop_id'] = 1;
        $data['total'] = 9999;
        $data['thumb_url'] = 'https://cf.'.$wzurl.'/file/'.$goodsInfo['image'];

        if($currentShopId){
            $data['shop_id'] = $currentShopId;
            $data['related_goods_id'] = $related_goods_id;
        }


        //判断商品是否有规格
        if(empty($goodsInfo['tierVariations'][0]['name'])){
            $data['hasoption']  = 0;
        }else{
            $data['hasoption']  = 1;
        }
        $goodsId = Db::name('goods')->insertGetId($data);

        if($goodsId && $data['hasoption'] == 1){
            //添加规格tier_variations
            $goodsSpec = db('goods_spec');


            foreach ($goodsInfo['tierVariations'] as $k => $v){

                $a           = array('goods_id' => $goodsId, 'sort' => $k, 'title' => $v['name']);

                $spec_id = $goodsSpec->insertGetId($a);
                $itemids = array();
                foreach ($v['options'] as $k1 => $v1){
                    if(!empty($v['images'])){
                        $thumb = 'https://cf.'.$wzurl.'/file/'.$v['images'][$k1];
                    }
                    $d           = array('spec_id' => $spec_id, 'sort' => $k, 'title' => $v1, 'show' => 1, 'thumb' => $thumb);

                    $item_id = Db::name('goods_spec_item')->insertGetId($d);
                    $itemids[]    = $item_id;
                }

                Db::name('goods_spec')->where('id', $spec_id)->update(array('content' => serialize($itemids)));
            }
            $u = ',';
            $y = '/';

            if(strpos($goodsInfo['tierVariations'][0]['name'],$u) == false && strpos($goodsInfo['tierVariations'][0]['name'],$y) == false) {
                foreach ($goodsInfo['skus'] as $k => $v){
                    $newids = [];
                    $spec = explode(',', $v['name']);
                    foreach ($spec as $k1=>$v1){
                        $newids[] = $this->getSpecItemId($v1,$goodsId);
                    }
                    $newids = implode('_',$newids);
                    $a      = array('title' => str_ireplace('+', ',', $v['name']), 'shop_price' => intval($v['price']), 'market_price' => intval($v['priceBeforeDiscount']/100000), 'stock' => 1000, 'weight' => 1, 'goods_sn' => '', 'product_sn' => '', 'goods_id' => $goodsId, 'specs' => $newids);
                    Db::name('goods_option')->insertGetId($a);
                }
            }else{
                foreach ($goodsInfo['skus'] as $k => $v){
                    $goodsSpecId = $this->getSpecItemId($v['name'],$goodsId);
                    if($v['priceBeforeDiscount'] < 1){
                        $market_price = $data['market_price'];
                    }else{
                        $market_price = intval($v['priceBeforeDiscount']/100000);
                    }
                    $a      = array('title' => str_ireplace('+', ',', $v['name']), 'shop_price' => intval($v['price']), 'market_price' => $market_price, 'stock' => 1000, 'weight' => 1, 'goods_sn' => '', 'product_sn' => '', 'goods_id' => $goodsId, 'specs' => $goodsSpecId);
                    Db::name('goods_option')->insertGetId($a);
                }
            }


            foreach ($goodsInfo['images'] as $k=>$v){
                db('goods_pic')->insertGetId(['goods_id'=>$goodsId,'img_url'=>'https://cf.'.$wzurl.'/file/'.$v]);
                if($k == 5){
                    break;
                }
            }
        }
        return $goodsId;
    }



//通过商品id和商品规格项获取规格项id
    public function getSpecItemId($title,$goodsId){
        $goodsSpec = db('goods_spec')->where(['goods_id'=>$goodsId])->select();
        $ids = [];
        foreach ($goodsSpec as $k=>$v){
            $ids[] = unserialize($v['content']);
        }
        $itemIds = [];
        foreach ($ids as $k => $v){
            foreach ($v as $k1 => $v1){
                $itemIds[] = $v1;
            }
        }
        $specItems = db('goods_spec_item')->whereIn('id',$itemIds)->select();
        foreach ($specItems as $k=>$v){
            if($v['title'] == $title){
                return $v['id'];
            }
        }
    }


    /**
     * 获取单个店铺所以商品列表信息
     * @param $shops
     * @return mixed
     */
    public function getOneItems12($shopsId,$wzurl,$key,$page,$num,$num1=1){
        $ql =  QueryList::get('https://api09.99api.com/shopee/shopGoods?apikey='.$key.'&shopId='.$shopsId.'&market=my&page='.$page);
        $data = $ql->getHtml();
        $ql->destruct();
        $data = json_decode($data,true);
        if($data['status'] == 4005){
            $value = array('status'=>0, 'mess'=>'请检查key是否正确');
            return $value;
        }

        if($data['retcode'] == 2000){
            $value = array('status'=>0, 'mess'=>'请检查商品链接是否正确');
            return $value;
        }


        foreach ($data['data']['items'] as $k => $v) {
            if($k == $num){
                $value = array('status'=>1, 'mess'=>'共获取'.($num).'条商品');
                return $value;
            }
            usleep(1000000);
            $ql1 = QueryList::get('https://api09.99api.com/shopee/goodsDetail?apikey=' . $key . '&itemId=' . $v['itemId'] . '&shopId=' . $shopsId . '&market=my');
            $data1 = $ql1->getHtml();
            $ql1->destruct();
            $data1 = json_decode($data1, true);
            $price = [
                'price' => $data1['data']['price'],
                'price_min' => $data1['data']['priceMin'],
                'price_max' => $data1['data']['priceMax'],
                'price_min_before_discount' => $data1['data']['priceMinBeforeDiscount'],
                'price_max_before_discount' => $data1['data']['priceMaxBeforeDiscount'],
                'price_before_discount' => $data1['data']['priceBeforeDiscount'],
            ];
            $this->addGoods($data1['data'],$wzurl,$price);
            $num1 = $num1+1;
        }

        if($data['hasNext'] == true){
            $this->getOneItems($shopsId,$wzurl,$key,$page+1,$num-$num1,$num1);
        }
        $value = array('status'=>1, 'mess'=>'共获取'.$num1.'条商品');
        return $value;
    }



    /**
     * 商家余额和用户余额互相转换
     */
    public function walletShopUser(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        Db::startTrans();
        try{
            $type = input('post.type'); //1 商家钱转入用户 2用户钱转入商家
            $money = input('post.money'); //操作金额
            if(empty($money) || $money=='0.00'){
                throw new Exception("金额不能为空");
            }
            if (!preg_match('/^(([1-9][0-9]*)|(([0]\.\d{1,2}|[1-9][0-9]*\.\d{1,2})))$/', $money)) {
                throw new Exception("金额错误");
            }

            $shop_wallet = Db::name("shop_wallet")->where("shop_id",$shopId)->find();
            if(!$shop_wallet){
                throw new Exception("没有找到店铺钱包");
            }
            $member = Db::name("member")->where("shop_id",$shopId)->find();
            if(!$member){
                throw new Exception("没有找到用户");
            }
            $member_wallet = Db::name("wallet")->where("user_id",$member['id'])->find();
            if(!$member_wallet){
                throw new Exception("没有找到用户钱包");
            }

            switch ($type){
                case 1:         //商家端的余额转入用户
                    if($money > $shop_wallet['price']){
                        throw new Exception("商家余额不足");
                    }
                    //商家钱包余额减去
                    Db::name('shop_wallet')->where("shop_id",$shopId)->setDec('price',$money);
                    Db::name('shop_detail')->insert(array('de_type'=>2,'zc_type'=>3,'price'=>$money,'order_type'=>6,'shop_id'=>$shopId,'wat_id'=>$shop_wallet['id'],'time'=>time()));

                    //用户钱包增加
                    Db::name('wallet')->where("user_id",$member['id'])->setInc('price',$money);
                    Db::name('detail')->insert(array('de_type' => 1,'sr_type'=>9, 'price' => $money, 'order_type' => 6,  'user_id' => $member['id'], 'wat_id' => $member_wallet['id'], 'time' => time()));

                    break;
                case 2:         //用户端的余额转入商家
                    if($money > $member_wallet['price']){
                        throw new Exception("用户余额不足");
                    }
                    //商家钱包余额增加
                    Db::name('shop_wallet')->where("shop_id",$shopId)->setInc('price',$money);
                    Db::name('shop_detail')->insert(array('de_type'=>1,'sr_type'=>4,'price'=>$money,'order_type'=>7,'shop_id'=>$shopId,'wat_id'=>$shop_wallet['id'],'time'=>time()));

                    //用户钱包减去
                    Db::name('wallet')->where("user_id",$member['id'])->setDec('price',$money);
                    Db::name('detail')->insert(array('de_type' => 2,'zc_type' => 5, 'price' => $money, 'order_type' => 5, 'order_id' => "", 'user_id' => $member['id'], 'wat_id' => $member_wallet['id'], 'time' => time()));
                    break;
                default:
                    throw new Exception("选择类型错误");
            }

            Db::commit();
            datamsg(200,'操作成功');
        }catch (\Exception $e){
            Db::rollback();
            datamsg(400,$e->getMessage());
        }
    }





    //获取直通车插件商家订单列表
    public function getThroughOrderList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }
        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;


        $list = Db::name('plugin_through_order')->alias('a')
            ->field('a.*,b.through_name')
            ->join('plugin_through b','a.through_id = b.id')
            ->where('shop_id',$shopId)
            ->limit($offset,$perpage)->select();
        foreach ($list as $k => $v){
            $list[$k]['create_time'] = date('Y-m-d H:i:s',$v['create_time']);
        }
        datamsg(200,'操作成功',$list);
    }

    //获取直通车插件流量卡列表
    public function getThroughList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }
        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $list = Db::name('plugin_through')->order(['is_show'=>'desc','create_time'=>'desc'])->limit($offset,$perpage)->paginate()->each(function($item,$k)use(&$shopId){
            $numbers = Db::name('plugin_through_order')->where(['shop_id'=>$shopId,'through_id'=>$item['id']])->sum('number');
            $usesNumbers = Db::name('plugin_through_order')->where(['shop_id'=>$shopId,'through_id'=>$item['id']])->sum('uses_number');
            $item['uses_number'] = $numbers - $usesNumbers;
            $item['create_time']  = date('Y-m-d H:i:s',$item['create_time']);
            return $item;
        });

        datamsg(200,'操作成功',$list);
    }
    //购买流量卡
    public function postIdThrough(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        $id = input('post.id');
        $through = Db::name('plugin_through')->where('id',$id)->find();
        if(!$through){
            datamsg(400,lang('参数错误'));
        }
        $data = [];
        $data['through_order_number'] = 'B' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        $data['type'] = $through['type'];
        $data['price'] = $through['price'];
        $data['number'] = $through['number'];
        $data['through_id'] = $id;
        $data['create_time'] = $through['create_time'];
        $data['shop_id'] = $shopId;
        $data['through_name'] = $through['through_name'];
        $data['time'] = $through['time'];
        $data['use_number'] = $through['use_number'];
        Db::startTrans();
        try{
            $throughOrderId = Db::name('plugin_through_order')->insertGetId($data);
            //处理商家钱包及明细
            $shopWallet = Db::name('shop_wallet')->where('shop_id',$shopId)->find();
            if($shopWallet['price'] < $data['price']){
                datamsg(400,lang('钱包余额不足，请充值'));
            }
            Db::name('shop_wallet')->where('shop_id',$shopId)->setDec('price',$data['price']);
            Db::name('shop_detail')->insert(array('de_type'=>2,'zc_type'=>5,'price'=>$data['price'],'order_type'=>9,'order_id'=>$throughOrderId,'shop_id'=>$shopId,'wat_id'=>$shopWallet['id'],'time'=>time()));
            //处理平台钱包及明细
            Db::name('pt_wallet')->where('id',1)->setInc('price',$data['price']);
            Db::name('pt_detail')->insert(array('de_type'=>1,'sr_type'=>3,'price'=>$data['price'],'order_type'=>4,'order_id'=>$throughOrderId,'shop_id'=>$shopId,'wat_id'=>1,'time'=>time()));
            Db::commit();
            datamsg(200,lang('购买成功'));
        } catch (\Exception $e) {
            datamsg(400,lang('购买失败'));
        }
    }
}