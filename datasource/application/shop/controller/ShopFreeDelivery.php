<?php
declare(strict_types=1);

namespace app\shop\controller;

class ShopFreeDelivery extends Common
{
    public function index()
    {
        $shopID           = session('shopsh_id');
        $shopFreeDelivery = \app\shop\model\ShopFreeDelivery::get([
            'shop_id' => $shopID,
        ]);
        $this->assign([
            'freeDelivery' => $shopFreeDelivery,
        ]);
        return $this->fetch();
    }

    public function save()
    {
        if (!$this->request->isPost()) {
            return json(array('status' => 0, 'mess' => '请求方式错误'));
        }

        $validate = new \app\shop\validate\ShopFreeDelivery();
        if (!$validate->check(input('post.'))) {
            return json(['status' => 0, 'mess' => $validate->getError()]);
        }
        unset($validate);

        if (input('opened') == 1 && input('threshold_price') <= 0) {
            return json(['status' => 0, 'mess' => '免费配送金额需大于0']);
        }


        $shopID           = session('shopsh_id');
        $shopFreeDelivery = \app\shop\model\ShopFreeDelivery::get([
            'shop_id' => $shopID,
        ]);
        if ($shopFreeDelivery === null) {
            $shopFreeDelivery          = new \app\shop\model\ShopFreeDelivery();
            $shopFreeDelivery->shop_id = $shopID;
        }
        $shopFreeDelivery->save([
            'opened'          => input('opened'),
            'threshold_price' => input('threshold_price'),
        ]);
        return json(['status' => 1, 'mess' => '保存成功']);
    }
}