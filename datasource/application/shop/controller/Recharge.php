<?php

namespace app\shop\controller;

use app\Service\PayForGPayService;
use think\Db;
use think\Exception;
use think\Log;

class Recharge extends Common{

    //充值
    public function info(){
        $shop_id = session('shopsh_id');
        if(request()->isAjax()){
            $type = input('post.type');
            $price = abs(input('post.price'));
            $img = input('post.pic_id');
            if ($type == 1 && empty($img)){
                datamsg(400,'请上传凭证');
            }
            if ($price < 10000){
                datamsg(400,'线上充值最小金额为10000');
            }
            //创建充值订单
            $order_number = 'SC' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
            $user = Db::name('user')->where('shop_id',$shop_id)->find();
            if (empty($user)){
                datamsg(400,'数据错误');
            }

            try {
                Db::startTrans();
                $id=Db::name('user_recharge')->insertGetId([
                    'uid'=>$user['id'],
                    'order_number'=>$order_number,
                    'total_price'=>$price,
                    'currency_symbol'=>'₫',
                    'currency_amount'=>$price,
                    'type'=>$type,
                    'img'=>empty($img) ? '' : $img,
                    'add_time'=>time(),
                ]);
                if($type == 2){
//                    //发起支付
//                    $payModel = new \app\common\controller\Pay();
//                    $res_pay = $payModel->createPay($order_number,$price,$user['id'], 'https://seller.muamau.com/shop/index/index.html');
//                    if ($res_pay['code'] == '000' && !empty($res_pay['checkoutUrl'])){
//                        Db::commit();
//                        datamsg(1,'成功',['order_number'=>$order_number,'pay_url'=>$res_pay['checkoutUrl']]);
//                    }else{
//                        Db::rollback();
//                        datamsg(400,'失败',$res_pay);
//                    }

                    $payService = new PayForGPayService();
                    $pay_url = $payService->pay([
                        'order_id' => $id,
                        'user_id' => $user['id'],
                        'amount' => $price,
                        'back_url' => 'https://' . $_SERVER['HTTP_HOST'] . '/shop',
                        'order_type' => 'user_recharge',
                    ]);
                    Db::commit();
                    datamsg(1,'成功',['pay_url'=>$pay_url]);
                }else{
                    Db::commit();
                    datamsg(1,'成功',['order_number'=>$order_number]);
                }
            }catch (Exception $e){
                log::info($e->getTraceAsString());
                Db::rollback();
                datamsg(400,'失败');
            }
        }else{
            //收款账户
            $info = Db::name('admin_bankcard')->where('type',1)->find();
            $this->assign('info',$info);
            return $this->fetch();
        }
    }




}
