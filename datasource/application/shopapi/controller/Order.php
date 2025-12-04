<?php

namespace app\shopapi\controller;

use app\internal\model\Exceptions\OrderInvalidStateException;
use app\internal\model\Exceptions\OrderShopShippedException;
use app\internal\model\Exceptions\OrderUnPaidException;
use app\Service\Notification\NotificationService;
use app\Service\OrderPayService;
use app\Service\OrderService;
use app\Service\ShopService;
use app\shop\model\Exceptions\OrderNotPurchaseOrderException;
use think\Db;
use GuzzleHttp\Client;
use function app\internal\moneyFormatAmounts;

class Order extends Common{

    //常规订单列表
    public function get_list(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $filter = input('post.filter');
        if(!$filter || !in_array($filter, [1,2,3,4,5,6])){
            $filter = 1;
        }
        $where = [];

        //搜索
        $where_search = [];
        if (input('post.search')){
            $where_search['a.ordernumber|b.goods_name'] = ['like','%' . input('post.search') . '%'];
        }

        switch($filter){
            //全部
            case 1:
                $sort = ['a.addtime'=>'desc','a.id'=>'desc'];
                break;
            //待付款
            case 2:
                $where = ['a.state'=>0,'a.fh_status'=>0,'a.order_status'=>0];
                $sort = ['a.addtime'=>'desc','a.id'=>'desc'];
                break;
            //待发货
            case 3:
                $where = ['a.state'=>1,'a.fh_status'=>0,'a.order_status'=>0];
                $sort = ['a.pay_time'=>'desc','a.id'=>'desc'];
                break;
            //待收货
            case 4:
                $where = ['a.state'=>1,'a.fh_status'=>1,'a.order_status'=>0];
                $sort = ['a.fh_time'=>'desc','a.id'=>'desc'];
                break;
            //待评价
            case 5:
                $where = ['a.state'=>1,'a.fh_status'=>1,'a.order_status'=>1,'a.ping'=>0];
                $sort = ['a.coll_time'=>'desc','a.id'=>'desc'];
                break;
            //已取消
            case 6:
                $where = ['a.order_status'=>3];
                $sort = ['a.can_time'=>'desc','a.id'=>'desc'];
                break;
        }
        $orderService= new OrderService();
        $data = Db::name('order')->alias('a')
            ->join('order_goods b','b.order_id = a.id')
            ->field('a.ordernumber,a.total_price,a.state,a.fh_status,a.order_status,a.ping,a.send_out,b.goods_attr_id,
            b.goods_name,b.thumb_url,b.goods_attr_str,b.goods_num,b.price')
            ->where(['a.shop_id'=>$shopId,'a.is_show'=>1,'a.supplier_id'=>$shopId])
            ->where($where)
            ->where($where_search)
            ->order($sort)
            ->paginate($size)
            ->each(function ($v)use($orderService){
                //订单状态
                if($v['state'] == 0 && $v['fh_status'] == 0 && $v['order_status'] == 0){
                    $v['order_zt'] = "待付款";
                    $v['filter'] = 2;
                }elseif($v['state'] == 1 && $v['fh_status'] == 0 && $v['order_status'] == 0){
                    $v['order_zt'] = "待发货";
                    $v['filter'] = 3;
                }elseif($v['state'] == 1 && $v['fh_status'] == 1 && $v['order_status'] == 0){
                    $v['order_zt'] = "待收货";
                    $v['filter'] = 4;
                }elseif($v['state'] == 1 && $v['fh_status'] == 1 && $v['order_status'] == 1 && $v['ping'] == 0){
                    $v['order_zt'] = "待评价";
                    $v['filter'] = 5;
                }elseif($v['order_status'] == 3){
                    $v['order_zt'] = "已取消";
                    $v['filter'] = 6;
                }
                if($v['send_out']<time()){
                    $v['is_send_out'] = 1;
                }
                $v = $orderService->thumbUrlRow($v);

                return $v;
            });
        datamsg(200,'获取订单信息成功',set_lang($data));
    }

    //常规订单详情
    public function details(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        if(!input('post.order_num')){
            datamsg(400,'缺少订单号',array('status'=>400));
        }
        $order_num = input('post.order_num');

        $info = Db::name('order')->alias('a')
            ->field('a.*,b.order_number as order_zong_number')
            ->join('sp_order_zong b','a.zong_id = b.id','LEFT')
            ->where(['a.ordernumber'=>$order_num,'a.shop_id'=>$shopId,'a.is_show'=>1])
            ->find();
        if(!$info){
            datamsg(400,'找不到相关订单',array('status'=>400));
        }
        unset($info['coupon_id'],$info['shouhou'],$info['is_show'],$info['del_time'],
            $info['user_id'],$info['zong_id'],$info['zdsh_time'],$info['finish_time'],$info['supplier_id'],$info['beizhu']);

        //订单状态
        if($info['state'] == 0 && $info['fh_status'] == 0 && $info['order_status'] == 0){
            $info['order_zt'] = "待付款";
            $info['filter'] = 2;
        }elseif($info['state'] == 1 && $info['fh_status'] == 0 && $info['order_status'] == 0){
            $info['order_zt'] = "待发货";
            $info['filter'] = 3;
        }elseif($info['state'] == 1 && $info['fh_status'] == 1 && $info['order_status'] == 0){
            $info['order_zt'] = "待收货";
            $info['filter'] = 4;
        }elseif($info['state'] == 1 && $info['fh_status'] == 1 && $info['order_status'] == 1 && $info['ping'] == 0){
            $info['order_zt'] = "待评价";
            $info['filter'] = 5;
        }elseif($info['order_status'] == 3){
            $info['order_zt'] = "已取消";
            $info['filter'] = 6;
        }

        //商品信息
        $info['goodsinfo'] = Db::name('order_goods')
            ->where('order_id',$info['id'])
            ->field('id,goods_id,goods_name,thumb_url,goods_attr_str,price,goods_num,th_status')
            ->find();

        //物流
        if($info['fh_status'] == 1){
            $order_wulius = Db::name('order_wuliu')->where('order_id',$info['id'])->find();
            $info['ps_name'] = $order_wulius['ps_name'];
            $info['ps_num'] = $order_wulius['ps_num'];
            $info['has_edit'] = $order_wulius['has_edit'];
        }
        $orderGoods = Db::name('order_goods')->where("order_id", $info['id'])->find();
        $info['goods_attr_id'] = $orderGoods['goods_attr_id'];
        $orderService = new OrderService();
        $info = $orderService->thumbUrlRow($info);
        $info['goodsinfo']= $orderService->thumbUrlRow($info['goodsinfo']);
        datamsg(200,'获取订单详情成功',set_lang($info));
    }

    //获取物流公司列表
    public function get_send(){
        $list = Db::name('logistics')->where('is_show',1)->order('sort','asc')->select();
        datamsg(200,'成功',$list);
    }

    //发货填写物流
    public function send(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        if(!input('post.order_num')){
            datamsg(400,'缺少订单号',array('status'=>400));
        }
        if(!input('post.ps_name') || !input('post.ps_num')){
            datamsg(400,'请完善物流信息',array('status'=>400));
        }
        $order_num = input('post.order_num');
        $ps_name = input('post.ps_name');
        $ps_num = input('post.ps_num');

        $info = Db::name('order')
            ->where(['ordernumber'=>$order_num,'shop_id'=>$shopId,'is_show'=>1,'state'=>1,'fh_status'=>0,'shouhou'=>0])
            ->find();
        if(!$info || $info['send_out'] < time()){
            datamsg(400,'找不到相关订单',array('status'=>400));
        }

        //自动收货时间
        $order_config = Db::name('order_timeout')->where('id',1)->find();
        $zdsh_time = empty($order_config['order_confirm']) ? 7 : $order_config['order_confirm'];
        $zdsh_time = time() + ($zdsh_time * 86400);

        //是否超时发货
        if ($info['send_out'] < time()){
            //超时发货罚款
            $deduct = empty($order_config['send_timeout']) ? 1 : $order_config['send_timeout'];
            $fine = round($info['total_price'] * ($deduct / 100),2);
            if (!empty($order_config['send_timeout_max']) && $fine > $order_config['send_timeout_max']){
                $fine = $order_config['send_timeout_max'];
            }
            if (!empty($order_config['send_timeout_min']) && $fine < $order_config['send_timeout_min']){
                $fine = $order_config['send_timeout_min'];
            }
        }

        //订单结算金额
        $settle_amount = OrderService::getSettleAmount($info);


        // 启动事务
        Db::startTrans();
        try{
            //添加订单物流信息
            $order_wuliu_id=Db::name('order_wuliu')->insertGetId([
                'ps_name'=>$ps_name,
                'ps_num'=>$ps_num,
                'order_id'=>$info['id'],
            ]);

            //更改订单状态
            Db::name('order')->where('id',$info['id'])->update([
                'fh_status'=>1,
                'fh_time'=>time(),
                'zdsh_time'=>$zdsh_time,
                'is_fine'=>empty($fine) ? 0 : 1,
                'fine'=>empty($fine) ? 0 : $fine,
                'settle_amount' => $settle_amount,
            ]);

            //cod直接结算
            if ($info['zf_type'] == OrderPayService::PAY_TYPE_COD){
                OrderService::orderSettle($info);
            }
            // 提交事务
            Db::commit();
            $orderService = new OrderService();
            $result=$orderService->addOrderWuliuLog(['id' => $order_wuliu_id, 'ps_name' => $ps_name, 'ps_num' => $ps_num],  $shopId,'seller',0);

            //商家发货app推送
            NotificationService::sendAppNotificationByUserId([
                'user_id' => $info['user_id'],
                'title' => 'Đơn hàng của bạn đã được giao đi',
                'body' => 'Người bán đã gửi hàng, đơn hàng đang được vận chuyển. Vui lòng chờ đợi, bạn có thể kiểm tra thông tin vận chuyển trong chi tiết đơn hàng.'
            ]);
            datamsg(200,'提交成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400,'提交失败',$e->getMessage());
        }
    }

    public function getExpressList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $ps_name = input('post.ps_name');
        $ps_num = input('post.ps_num');
        $logistics = Db::name('logistics')->where(['log_name'=>$ps_name])->find();
        $order = Db::name('order')->alias('a')
            ->join('sp_order_wuliu b','a.id = b.order_id')
            ->where(['a.shop_id'=>$shopId,'b.ps_num'=>$ps_num])
            ->field('a.telephone')
            ->find();
        $phone = substr($order['telephone'], -4);
        if(!$ps_name||!$ps_num){
            datamsg(400,'参数错误');
        }
        // $res = https_request('https://yyunion.bbcubest.com/Common/Upload/getExpressList',['ps_name'=>$ps_name,'ps_num'=>$ps_num,'ps_company_code'=>$logistics['kdniao_code'],'ps_phone'=>$phone]);
        // $res = json_decode($res,true);
        // if($res['status']==200){
        //     datamsg(200, '成功',$res['data']);
        // }else{
        //     datamsg(400, '失败');
        // }
        $res = getExpressList($ps_num,$logistics['kdniao_code'],$phone);
        datamsg(200, '成功',$res);
    }

    //修改运单号物流数据
    public function getWuliu(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $order_id = input('post.order_id');
        $order = Db::name('order')
            ->where('id', $order_id)
            ->where('shop_id', $shopId)
            ->find();
        if($order==null){
            datamsg(400,'订单不存在');
        }

        $orderWuliu= Db::name('order_wuliu')->where('order_id',$order_id)->find();
        datamsg(200, '成功',$orderWuliu);
    }

    //修改运单号    只能修改一次
    public function editWuliu(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $order_id = input('post.order_id');
        $ps_name = input('post.ps_name');
        $ps_num  = input('post.ps_num');
        $order = Db::name('order')
            ->where('id', $order_id)
            ->where('shop_id', $shopId)
            ->find();
        if($order==null){
            datamsg(400,'订单不存在');
        }
        if($order['supplier_id']==0){
            datamsg(400,'只有自营订单才能修改运单号');
        }
        if ((int)$order['is_show'] !== 1 || (int)$order['state'] !== 1 || (int)$order['fh_status'] !== 1 || (int)$order['order_status'] !== 0) {
            return json(['code' => 0, 'msg' => '订单信息错误']);
        }
        $orderWuliu=Db::name('order_wuliu')->where('order_id', $order_id)->find();
        if($orderWuliu==null){
            datamsg(400,'运单号数据不存在');
        }
        if ($orderWuliu['has_edit'] == 1) {
            datamsg(400,'运单号只能修改一次');
        }

        if(empty($ps_name)){
            datamsg(400,'请选择物流公司');
        }
        $logistics = Db::name('logistics')->where(['log_name'=>$ps_name])->find();
        if($logistics==null){
            datamsg(400,'物流公司数据错误');
        }
        if(empty($ps_num)){
            datamsg(400,'请填写运单号');
        }

        if($orderWuliu['ps_name']==$ps_name && $orderWuliu['ps_num']==$ps_num){
            datamsg(400,'数据无改动');
        }

        Db::startTrans();
        Db::name('order_wuliu')
            ->where('order_id', $order['id'])
            ->update([
                'ps_name' => $ps_name,
                'ps_num' => $ps_num,
                'has_edit' => 1,
            ]);
        $orderService = new OrderService();
        $result=$orderService->addOrderWuliuLog(['id' => $orderWuliu['id'], 'ps_name' => $ps_name, 'ps_num' => $ps_num],  $shopId,'seller',1);
        if($result==true){
            Db::commit();
            datamsg(200, '成功',[]);
        }else{
            // 回滚事务
            Db::rollback();
            datamsg(400,'提交失败');
        }

    }


    public function _getExpressList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $ps_name = input('post.ps_name');
        $ps_num = input('post.ps_num');
        if(!$ps_name||!$ps_num){
            datamsg(400,'参数错误');
        }
        $expressList = [];
        if (strpos($ps_num, 'YF') !== false){
            $url = 'https://api.fanoq.com/api/trackingInfo/search?code=YF20240729173207230348';
            $res = json_decode(https_request($url),true);
            if($res['code']==200){
                $list = $res['data']['info']['trackingInfo'];
                foreach ($list as $k=>$v){
                    $expressList[$k]['message'] = $v['message'];
                    $expressList[$k]['dateTime'] = $v['planTime'];
                    $expressList[$k]['statusName'] = $v['statusName'];
                }
                datamsg(200, '成功',$expressList);
            }else{
                datamsg(400, '失败');
            }
        }else{
//            require_once(__DIR__."/../../../extend/Tracking/Tracking/Request.php");
//            require_once(__DIR__."/../../../extend/Tracking/Tracking/ApiInterface.php");
//            require_once(__DIR__."/../../../extend/Tracking/Tracking/Api.php");
//            require_once(__DIR__."/../../../extend/Tracking/Tracking/Webhook.php");
//            $api = new \Tracking\Api('13gd740m-gsnn-lsnx-4w9d-lweh2f552ym8');
//            $data = [
//                ["tracking_number" => "856788943011", "courier_code" => "jt-express"],
//            ];
//            $response = json_decode($api->create($data),true);
//            datamsg(200, '成功',$response);
//            $data = ["tracking_numbers" => $ps_num];
//            $response = json_decode($api->get($data),true);
//            if($response['code']==200){
//                $list = $response['data'][0]['origin_info']['trackinfo'];
//                foreach ($list as $k=>$v){
//                    $expressList[$k]['message'] = $v['tracking_detail'];
//                    $expressList[$k]['dateTime'] = $v['checkpoint_date'];
//                    $expressList[$k]['statusName'] = $v['checkpoint_delivery_status'];
//                }
//                datamsg(200, '成功',$expressList);
//            }else{
//                datamsg(400, '失败');
//            }
            $data = [
                [
                    'trackNum' => $ps_num,
                    'code' => 'jt-express-vn',
                ],
            ];
            $client = new Client();
//            $res = $client->request('POST', 'https://apigetway.track718.net/v2/tracks',
//                [
//                    'headers' => [
//                        'Content-Type' => 'application/json',
//                        'Track718-API-Key' => '95bc6c50-5172-11ef-8124-899a19606785',
//                    ],
//                    'json' => $data
//                ])->getBody()->getContents();
            $res = $client->request('POST', 'https://apigetway.track718.net/v2/tracking/query',
                [
                    'headers' => [
                        'Content-Type' => 'application/json',
                        'Track718-API-Key' => '95bc6c50-5172-11ef-8124-899a19606785',
                    ],
                    'json' => $data,
                ])->getBody()->getContents();
            $res = json_decode($res, true);
            datamsg(200, '成功',$res);
        }
    }

    public function orderPreview()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_id = (int)$tokenRes['shop_id'];

        $ids = (array)input('post.ids/a');

        $orders = (function () use ($ids, $shop_id) {
            $orderIDs = array_unique(array_map('intval', $ids));
            $orders   = \app\shop\model\Order::fetchListByIDs(...$orderIDs);
            if (count($orderIDs) !== count($orders)) {
                datamsg(400, '订单信息错误');
            }
            $orders = load_relation($orders, [\app\shop\model\Order::RELATION_ORDER_GOODS]);

            foreach ($orders as $order) {
                if ($order->shop_id !== $shop_id) {
                    datamsg(400, '订单信息错误');
                }
                try {
                    $order->validateOrderStatusForPurchase();
                } catch (OrderUnPaidException $e) {
                    datamsg(400, '订单未支付');
                } catch (OrderShopShippedException $e) {
                    datamsg(400, '订单已发货');
                } catch (OrderNotPurchaseOrderException|OrderInvalidStateException $e) {
                    datamsg(400, '订单信息错误');
                }
            }

            return $orders;
        })();

        $resultData = (function () use ($orders) {
            $stock     = [];//库存列表
            $goodsData = array_map(function (\app\shop\model\Order $order) use (&$stock) {
                $orderGoods = $order->order_goods;
                $data       = $orderGoods->visible(['order_id', 'goods_id', 'shop_id', 'goods_name', 'goods_attr_id', 'goods_attr_str', 'price', 'goods_num'])->toArray();

                $stock_key = $data['goods_id'] . '_' . $data['goods_attr_id'];
                if (!isset($stock[$stock_key])) {
                    $stock[$stock_key] = ShopService::getShopStock($orderGoods->shop_id, $orderGoods->goods_id, $orderGoods->goods_attr_id);
                }

                // 此处已经添加了税费
                $data['price']        = ShopService::getOrderPurchasePrice($orderGoods->goods_id, $orderGoods->goods_attr_id);
                $data['use_stock']    = min($orderGoods->goods_num, $stock[$stock_key]);
                $data['goods_num']    -= $data['use_stock'];
                $data['amount']       = $data['goods_num'] * $data['price'];
                $data['to_stock_up']  = ShopService::canToStockUp($data['goods_num'], $orderGoods->shop_id, $orderGoods->goods_id, $orderGoods->goods_attr_id);
                $data['stock_amount'] = $data['use_stock'] * $data['price'];

                // 设置税费和单价
                $data = array_merge($data, (function () use ($orderGoods, $data) {
                    // 获取采购价格
                    $goods = \app\shop\model\Goods::fetchByID($orderGoods->goods_id);
                    if (!$goods) {
                        datamsg(400, '商品不存在');
                    }
                    if ($orderGoods->getGoodsSpecAttr()) {
                        $goodsOption = $goods->getGoodsOptionByGoodsSpecAttr($orderGoods->getGoodsSpecAttr());
                        if (!$goodsOption) {
                            datamsg(400, '商品规格不存在');
                        }
                    }
                    // 商品单价
                    $unit_price = isset($goodsOption) ? $goodsOption->shop_price : $goods->shop_price;
                    return [
                        'unit_price'      => $unit_price,
                        'total_tax_price' => $goods->calculateTaxFree($unit_price) * $data['goods_num'],
                    ];
                })());

                // 运费
                $data['total_purchase_freight'] = $order->purchase_freight;

                $stock[$stock_key] -= $data['use_stock'];

                // 金额格式化
                return array_merge($data, moneyFormatAmounts(
                    array_intersect_key($data, array_flip(['price', 'amount', 'stock_amount', 'total_purchase_freight', 'total_tax_price', 'unit_price']))
                ));
            }, $orders);

            $total_purchase_freight = array_sum(array_column($orders, 'purchase_freight'));
            $data =  [
                'goods'              => $goodsData,
                'total_quantity'     => array_sum(array_column($goodsData, 'goods_num')),
                'total_amount'       => array_sum(array_column($goodsData, 'amount')) + $total_purchase_freight,
                'total_use_stock'    => array_sum(array_column($goodsData, 'use_stock')),
                'total_stock_amount' => array_sum(array_column($goodsData, 'stock_amount')),
            ];

            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['total_amount', 'total_stock_amount']))
            ));
        })();

        return api_return($resultData);
    }
}
