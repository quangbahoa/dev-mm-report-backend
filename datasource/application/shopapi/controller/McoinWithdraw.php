<?php
declare(strict_types=1);

namespace app\shopapi\controller;

use app\shopapi\model\ShopMcoinWithdraw;
use think\Db;

class McoinWithdraw extends Common
{

    public function withdraw()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId   = $tokenRes['shop_id'];
        $validate = new \app\shopapi\validate\McoinWithdraw();
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $amount = input('post.amount/d');
        Db::startTrans();
        try {
            // 获取商家余额
            $shop_wallet = Db::name('shop_wallet')->where('shop_id', $shopId)->find();
            if (empty($shop_wallet) || $shop_wallet['total_balance'] < $amount) {
                Db::rollback();
                datamsg(400, 'Mcoin不足');
            }

            //减少商家余额
            Db::name('shop_wallet')->where('shop_id', $shopId)->setDec('total_balance', $amount);
            // 添加 icon 提取纪录
            ShopMcoinWithdraw::create([
                'shop_id' => $shopId,
                'amount'  => $amount,
            ]);
            Db::commit();
            datamsg(200, 'Mcoin提取成功');
        } catch (\Exception $e) {
            Db::rollback();
            datamsg(400, 'Mcoin提取失败');
        }
    }
}