<?php
declare(strict_types=1);

namespace app\shopapi\controller;

use think\Db;
use function app\internal\moneyFormatAmounts;

class ShopFreezeAmount extends Common
{
    public function index()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shop_id = $tokenRes['shop_id'];
        }

        $size = input('size/d', 10);
        // 商家结算费率
        $shop_service_rate = (float) bcdiv(
            Db::name('config')->where(['ename' => 'shop_service_rate'])->value('value'),
            '100',
            4
        );

        $query = Db::name('order')
            ->where('shop_id', $shop_id)
            ->where('fh_status', 1) // 已发货
            ->where('is_send_out', 0) // 是否超时发货
            ->where('is_settle', 0)   // 未结算
            ->order('id desc');

        if ((string) input('order_number') !== '') {
            $query->where('ordernumber', 'like', '%'.input('order_number').'%');
        }

        $list = $query->paginate($size)->each(function ($item) use ($shop_service_rate) {
            // 总价格 = 商品总价 - 优惠
            $total_price = (float) $item['total_price'];
            // 平台服务费
            $service_fee = (float) bcmul((string) $total_price, (string) (1 - $shop_service_rate), 2);
            // 结算分销员佣金
            $invite_profit_amount = (string) $item['invite_code'] !== '' && (float) $item['invite_profit_amount'] > 0
                ? (float) $item['invite_profit_amount']
                : 0.00;
            $profit_amount = bcmul((string)$shop_service_rate, (string)$item['settle_amount'],2);
            //商家结算金额，需要减去分享佣金
            $shop_amount = bcsub((string)$profit_amount,(string)$invite_profit_amount,2);

            $data = [
                'order_id'             => $item['id'],
                'order_number'         => $item['ordernumber'],
                'fh_time'              => $item['fh_time'],
                'total_price'          => $item['total_price'],           // 总价格
                'shop_service_rate'    => $shop_service_rate,             // 商家结算比例
                'service_fee'          => $item['service_fee'],                   // 服务费
                'invite_profit_amount' => $invite_profit_amount,          // 结算分销员佣金
                'shop_amount'          => $shop_amount,                   // 商家结算金额
                'is_shouhou'           => (bool) $item['shouhou'],        // 是否售后
                'settle_amount'        => $item['settle_amount'],        // 商家结算金额
            ];

            // 金额格式化
            return array_merge($data, moneyFormatAmounts(
                array_intersect_key($data, array_flip(['total_price', 'service_fee', 'settle_amount', 'shop_amount']))
            ));
        });

        datamsg(200, '成功', set_lang(['list' => $list]));
    }
}
