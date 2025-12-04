<?php

namespace app\Service;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsOption;
use think\Db;

class GoodsDiscountService
{
    /**
     * 获取折扣价格
     *
     * @param $goods_id
     * @param $sku
     * @return array|null 返回一个包含以下信息的数组：
     * *     - 'amount'        => 计算后的折扣价格
     * *     - 'sku'           => 商品 SKU 信息，增加折扣后的单价
     * *     - 'recovery_rate' => 商品的回收率
     */
    public function getGoodsDiscountPrice($goods_id, $sku, $column_name = 'quantity')
    {
        $amount          = 0;
        $original_amount = 0;
        $discount        = 0;
        $quantity        = array_sum(array_column($sku, $column_name));
//        if ($quantity <= 0) {
//            return api_throw('数量错误');
//        }
        $goods = Db::name('goods')->where('id', $goods_id)->find();
        if (!$goods) {
            return api_throw('商品不存在');
        }
        $goods_discount = self::getGoodsDiscountByGoodsId($goods_id);
        foreach ($goods_discount['rules'] as $rule) {
            if ($quantity >= $rule['number']) {
                $discount = max($discount, $rule['discount']);
            }
        }
        foreach ($sku as &$item) {
            if ($item['quantity'] < 0) {
                return api_throw(lang('数量错误'));
            }
            $item['goods_id'] = $goods_id;
            if (isset($item['stock'])){
                $item['quantity'] = $item['stock'];
            }
            // 处理无sku商品
            if ($item['option_id'] == 0) {
                $option = [
                    'title'      => $item['title'],
                    'shop_price' => $goods['shop_price'],
                    'stock'      => $goods['total'],
                ];
            } else {
                // 处理有sku商品
                $option = Db::name('goods_option')->where('id', $item['option_id'])->where('goods_id', $goods_id)->find();
            }
            if ($item['quantity'] > $option['stock']) {
                return api_throw($option['title'] . lang('库存不足'));
            }

            // 计算折扣单价，基于折扣单价计算税费，计算支付总金额
            $item['price']   = round($option['shop_price'] * (1 - $discount / 100), 2); //折扣价
            $tax_price = GoodsModel::tax_price((float)$item['price'], (float)$goods['tax_rate']);//税费
            $item['price'] += $tax_price;
            $amount += $item['price'] * $item[$column_name];

            // 基于原价计算税费，计算原价总金额
            $tax_price = GoodsModel::tax_price((float)$option['shop_price'], (float)$goods['tax_rate']);//税费
            $option['shop_price'] += $tax_price;
            $original_amount += $option['shop_price'] * $item[$column_name];
        }
        $youhui_price=$original_amount-$amount;

        return [
            'amount'          => round($amount, 2),
            'sku'             => $sku,
            'recovery_rate'   => $goods_discount['recovery_rate'],
            'quantity'        => $quantity,
            'original_amount' => round($original_amount, 2),
            'tax_price' =>$tax_price,
            'youhui_price'=>$youhui_price
        ];
    }

    public static function validateTemplateData($data)
    {
        // 校验 name 不为空
        if (empty($data['name'])) {
            return api_throw('name 不能为空');
        }

        // 校验 recovery_rate 必须为大于 0 且小于等于 100 的数值
        if (!is_numeric($data['recovery_rate']) || $data['recovery_rate'] <= 0 || $data['recovery_rate'] > 100) {
            return api_throw('回收比例必须大于 0 且小于等于 100');
        }

        // 校验 rules 最短长度为 1
        if (empty($data['rules']) || count($data['rules']) < 1) {
            return api_throw('规则最短长度为 1');
        }

        // 遍历校验 规则数组
        foreach ($data['rules'] as $rule) {
            if (!isset($rule['number']) || !isset($rule['discount'])) {
                return api_throw('规则数组的每项必须包含 number 和 discount');
            }

            if (!is_numeric($rule['number']) || !is_numeric($rule['discount'])) {
                return api_throw('必须为数字');
            }

            if ($rule['number'] < 0) {
                return api_throw('规则中的 number 不能小于 0');
            }

            if ($rule['discount'] < 0 || $rule['discount'] > 100) {
                return api_throw('规则中的 discount 必须在 0 到 100 之间');
            }
        }

        // 按 number 正序排序
        usort($data['rules'], function ($a, $b) {
            return $a['number'] <=> $b['number'];
        });
        return $data;
    }

    public static function validateDiscountData($data)
    {
        // 校验 recovery_rate 必须为大于 0 且小于等于 100 的数值
        if (!is_numeric($data['recovery_rate']) || $data['recovery_rate'] <= 0 || $data['recovery_rate'] > 100) {
            return api_throw('回收比例必须大于 0 且小于等于 100');
        }

        // 校验 规则最短长度为 1
        if (empty($data['rules']) || count($data['rules']) < 1) {
            return api_throw('规则最短长度为 1');
        }

        // 遍历校验 规则数组
        foreach ($data['rules'] as $rule) {
            if (!isset($rule['number']) || !isset($rule['discount'])) {
                return api_throw('规则数组的每项必须包含 number 和 discount');
            }

            if (!is_numeric($rule['number']) || !is_numeric($rule['discount'])) {
                return api_throw('必须为数字');
            }

            if ($rule['number'] < 0) {
                return api_throw('规则中的 number 不能小于 0');
            }

            if ($rule['discount'] < 0 || $rule['discount'] > 100) {
                return api_throw('规则中的 discount 必须在 0 到 100 之间');
            }
        }

        // 按 number 正序排序
        usort($data['rules'], function ($a, $b) {
            return $a['number'] <=> $b['number'];
        });
        return $data;
    }

    /**
     * 设置产品囤货折扣
     *
     * @param $goods_id
     * @param $discount
     * @return void
     */
    public static function setGoodsDiscount($goods_id, $discount)
    {
        Db::name('goods_discount')->where('goods_id', $goods_id)->delete();
        Db::name('goods_discount')->insert([
            'goods_id'      => $goods_id,
            'rules'         => $discount['rules'],
            'recovery_rate' => $discount['recovery_rate'],
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    public static function getGoodsDiscountByGoodsId($goods_id, $format = 'array')
    {
        $discount = Db::name('goods_discount')->where('goods_id', $goods_id)->find();
        if ($discount && $format == 'array') {
            $discount['rules'] = json_decode($discount['rules'], true);
        }
        return $discount;
    }

    public static function getOrderNo($prefix = 'S')
    {
        return $prefix . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
    }

    public function updateOrderStatus($order_id, $order_status)
    {
        if ($order_status == 2) {
            Db::name('stock_up_order')->where('id', $order_id)->update([
                'order_status' => $order_status,
                'pay_time'     => time(),
            ]);
        } else {
            Db::name('stock_up_order')->where('id', $order_id)->update([
                'order_status' => $order_status,
            ]);
        }
    }

    /**
     * 减少平台总库存
     *
     * @param $sku
     * @return void
     */
    public function decStock($sku)
    {
        $goods_id = 0;
        $total = 0;
        foreach ($sku as $item) {
            if ($item['option_id'] != 0) {
                Db::name('goods_option')->where('id', $item['option_id'])->setDec('stock', $item['quantity']);
            }
            $goods_id = $item['goods_id'];
            $total += $item['quantity'];
        }
        //检查商品无库存自动下架
        if ($goods_id > 0){
            GoodsService::autoUnpublish($goods_id);
            Db::name('goods')->where('id', $goods_id)->setDec('total', $total);
        }
    }

    /**
     * 新建商家库存
     *
     * @param $sku
     * @param $order_id
     * @param $shop_id
     * @param $goods_id
     * @return void
     */
    public function storeShopStock($sku, $order_id, $shop_id, $goods_id)
    {
        foreach ($sku as $item) {
            if ($item['quantity'] > 0) {
                $stock_id = Db::name('shop_stock')->insertGetId([
                    'shop_id'    => $shop_id,
                    'order_id'   => $order_id,
                    'option_id'  => $item['option_id'],
                    'stock'      => $item['quantity'],
                    'goods_id'   => $goods_id,
                    'total'      => $item['quantity'],
                    'price'      => $item['price'],
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                self::storeStockLog($stock_id, $order_id, $item['option_id'], $item['quantity'], 0, '囤货入库');
            }
        }
    }

    /**
     * 增加商家库存
     *
     * @param $stock_id
     * @param $num
     * @param $source
     * @return void
     */
    public static function incShopStock($stock_id, $num, $source = '退回入库')
    {
        $shop_stock = Db::name('shop_stock')->lock()->where('id', $stock_id)->find();
        $before     = $shop_stock['stock'];
        Db::name('shop_stock')->where('id', $stock_id)->setInc('stock', $num);
        self::storeStockLog($stock_id, $shop_stock['order_id'], $shop_stock['option_id'], $num, $before, $source);
    }

//    /**
//     * 减去商家库存
//     *
//     * @param $stock_id
//     * @param $option_id
//     * @param $num
//     * @param $purchase_id
//     * @param $source
//     * @return void
//     */
//    public static function decShopStock($stock_id, $option_id, $num, $purchase_id, $source = '发货出库')
//    {
//        $shop_stock = Db::name('shop_stock')->lock()->where('id', $stock_id)->find();
//        $before     = $shop_stock['stock'];
//        Db::name('shop_stock')->where('id', $stock_id)->setDec('stock', $num);
//        self::storeStockLog($stock_id, $shop_stock['order_id'], $option_id, -$num, $before, $source, $purchase_id);
//    }

    /**
     * 减去商家库存
     *
     * @param $stock_id
     * @param $option_id
     * @param $num
     * @param $purchase_id
     * @param $source
     * @return void
     */
    public static function decShopStock($shop_id, $goods_id, $goods_spec, $num, $purchase_id, $source = '发货出库')
    {
        $option_id = 0;
        if ($goods_spec != '') {
            $option = (new GoodsOption())->getGoodsOption($goods_id, $goods_spec);
            if ($option != null) {
                $option_id = $option['id'];
            }
        }
        $shop_stock  = Db::name('shop_stock')
            ->lock()
            ->where('shop_id', $shop_id)
            ->where('goods_id', $goods_id)
            ->where('option_id', $option_id)
            ->order('id asc')
            ->select();
        $total_stock = array_sum(array_column($shop_stock, 'stock'));
        if ($total_stock < $num) {
            return api_throw('库存不足');
        }

        $lock_num = $num;
        foreach ($shop_stock as $item) {
            if ($num <= 0) break;

            // 计算减少的数量
            $reduce = min($num, $item['stock']);

            // 减去相应数量
            $num -= $reduce;

            $before = $item['stock'];
            Db::name('shop_stock')->where('id', $item['id'])->setDec('stock', $reduce);
            self::storeStockLog($item['id'], $item['order_id'], $option_id, -$reduce, $before, $source, $purchase_id);
        }

        //释放锁定库存
        foreach ($shop_stock as $item) {
            if ($lock_num <= 0) break;
            if ($item['lock'] > 0){
                $reduce = min($lock_num, $item['lock']);
                Db::name('shop_stock')->where('id', $item['id'])->setDec('lock', $reduce);
                $lock_num -= $item['lock'];
            }
        }
    }

    /**
     * 回收操作
     *
     * @param $stock
     * @param $order_id
     * @return void
     * @throws \think\Exception
     * @throws \think\exception\PDOException
     */
    public static function recovery($stock, $order_id)
    {
        foreach ($stock as $item) {
            $num = $item['stock'];
            if ($num > 0) {
                Db::name('shop_stock')->where('id', $item['id'])->update(['stock' => 0]);
                self::storeStockLog($item['id'], $order_id, $item['option_id'], -$num, $num, '回收出库');

                if ($item['option_id'] > 0) {
                    Db::name('goods_option')->where('id', $item['option_id'])->setInc('stock', $num);
                }
                Db::name('goods')->where('id', $item['goods_id'])->setInc('total', $num);
            }
        }
        self::updateOrderStatus($order_id, 3);
    }

    /**
     * 添加囤货记录
     *
     * @param $stock_id
     * @param $order_id
     * @param $option_id
     * @param $num
     * @param $before
     * @param $source
     * @param $purchase_id
     * @return void
     */
    public static function storeStockLog($stock_id, $order_id, $option_id, $num, $before, $source = '', $purchase_id = 0)
    {
        Db::name('shop_stock_log')->insert([
            'stock_id'    => $stock_id,
            'order_id'    => $order_id,
            'option_id'   => $option_id,
            'num'         => $num,
            'before'      => $before,
            'after'       => $before + $num,
            'source'      => $source,
            'created_at'  => date('Y-m-d H:i:s'),
            'purchase_id' => $purchase_id,
        ]);
    }

    public static function hasDiscount($goods_id)
    {
        return Db::name('goods_discount')->where('goods_id', $goods_id)->find() ?: false;
    }

    public static function getOptionDefaultName()
    {
        return lang('默认');
    }

    public static function canRecovery($order)
    {
        if ($order['recovery_time'] > time()) {
            return false;
        }
        if ($order['order_status'] != 2) {
            return false;
        }
        if (Db::name('shop_stock')->where('order_id', $order['id'])->sum('stock') <= 0){
            return false;
        }
        return true;
    }

    //提货退款，囤货库存退回
    public static function incShopStockFromPurchase($order_purchase_id, $use_stock_num)
    {
        $stock_log = Db::name('shop_stock_log')->where(['purchase_id' => $order_purchase_id])->order('id asc')->select();
        foreach ($stock_log as $log) {
            if ($use_stock_num <= 0) {
                break;
            }
            $num = abs($log['num']);
            if ($use_stock_num > $num) {
                $use_stock_num -= $num;
            } else {
                $num           = $use_stock_num;
                $use_stock_num = 0;
            }
            self::incShopStock($log['stock_id'], $num);
        }
    }

    //获取回收时间配置
    public static function getRecoveryTimeConfig()
    {
        $recovery_time = Db::name('config')->where('ename', 'recovery_time')->value('value');
        return $recovery_time ?: 90;
    }

    //生成当前回收时间
    public static function generateRecoveryTime()
    {
        $recovery_time = self::getRecoveryTimeConfig();
        return time() + 86400 * $recovery_time;
    }
}
