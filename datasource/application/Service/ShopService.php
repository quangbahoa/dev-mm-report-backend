<?php

namespace app\Service;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsOption;
use think\Db;

class ShopService
{
    public function toStockUp($ids, $shop_id, $lang_code)
    {
        $stock_arr   = [];
        $order_goods = Db::name('order_goods')->whereIn('order_id', $ids)->select();
        $option_ids  = [];
        foreach ($order_goods as $v) {
            $option_ids[] = (new GoodsOption())->getGoodsOption($v['goods_id'], $v['goods_attr_id'])['id'];
        }


        $option_ids = array_unique($option_ids);
        //先汇集每个订单里的sku，再汇总库存数量
        foreach ($option_ids as $option_id) {
            $shop_stock = Db::name('shop_stock')->where('shop_id', $shop_id)->where('option_id', $option_id)->sum('stock');
            if ($shop_stock != null && $shop_stock > 0) {
                $stock_arr[$option_id] = $shop_stock;
            }
        }

        //没有sku的商品
        $no_sku_goods = [];

        $goods_info = [];
        foreach ($order_goods as $value) {
            $goods_id = $value['goods_id'];
            //每个商品根据商品id创建商品信息数组，组装返回值
            if (!isset($goods_info[$goods_id])) {
                $goods_info[$goods_id] = [];
            }

            //sku
            $goods_option = (new GoodsOption())->getGoodsOption($goods_id, $value['goods_attr_id']);

            $quantity = 0;//需要囤货的数量

            if ($goods_option == null) {
                //没有sku，单商品
                $goods_option['id'] = 0;//sku id为0

                if (isset($no_sku_goods[$goods_id])) {
                    $current_stock = $no_sku_goods[$goods_id];
                } else {
                    $current_stock = Db::name('shop_stock')->where('shop_id', $shop_id)->where('goods_id', $goods_id)->where('option_id', 0)->sum('stock');
                }


                if ($current_stock > 0 && $value['goods_num'] > $current_stock) {
                    $quantity = $value['goods_num'] - $current_stock;
                } else {
                    if (Db::name('goods_discount')->where('goods_id', $goods_id)->find() != null) {
                        $quantity = $value['goods_num'];
                    }
                }
                //库存减少
                $no_sku_goods[$goods_id] -= $quantity;


            } else {
                //有囤货库存可以抵扣
                if (isset($stock_arr[$goods_option['id']]) && ($current_stock = $stock_arr[$goods_option['id']]) > 0) {
                    //判断订单数量是否大于当前库存
                    if ($value['goods_num'] > $current_stock) {
                        $quantity = $value['goods_num'] - $current_stock;
                    }
                    //库存减少
                    $stock_arr[$goods_option['id']] -= $quantity;
                } else {
                    //没库存，去囤货
                    if (Db::name('goods_discount')->where('goods_id', $goods_id)->find() != null) {
                        $quantity = $value['goods_num'];
                    }
                }
            }

            //组装好每个商品里的sku
//            if ($quantity > 0) {
                if (isset($goods_info[$goods_id][$goods_option['id']])) {
                    $goods_info[$goods_id][$goods_option['id']]['quantity'] += $quantity;
                } else {
                    $goods_info[$goods_id][$goods_option['id']] = [
                        'quantity' => $quantity,
                    ];
                }
//            }
        }


        $arr = [];
        foreach ($goods_info as $goods_id => $option_info) {
            $sku = [];
            foreach ($option_info as $option_id => $value) {
                if ($option_id == 0) {
                    //无sku商品
                    $goods = Db::name('goods')->where('id', $goods_id)->find();
                    $sku[] = [
                        'title'     => lang('默认'),
                        'price'     => $goods['shop_price'],
                        'quantity'  => $value['quantity'],
                        'option_id' => $option_id,
                        'max_stock' => $goods['total'],
                    ];
                } else {
                    $option = Db::name('goods_option')->where('id', $option_id)->find();
                    $sku[]  = [
                        'title'     => $option['title'],
                        'price'     => $option['shop_price'],
                        'quantity'  => $value['quantity'],
                        'option_id' => $option_id,
                        'max_stock' => $option['stock'],
                    ];
                }
            }
            $tax_rate=Db::name('goods')->where('id', $goods_id)->value("tax_rate");
            if (count($sku) > 0) {
                $arr[] = [
                    'goods_name' => getGoodsLangName($goods_id, $lang_code),
                    'sku'        => $sku,
                    'discount'   => GoodsDiscountService::getGoodsDiscountByGoodsId($goods_id),
                    'goods_id'   => $goods_id,
                    'tax_rate'=>$tax_rate,
                ];
            }
        }

        $goods_list = $this->calculateQuantity($arr);
        $goods_list = $this->calculatePrice($goods_list);

        $total_amount   = array_sum(array_column(array_column($goods_list, 'price_data'), 'amount'));
        $total_quantity = array_sum(array_column(array_column($goods_list, 'price_data'), 'quantity'));
        return [
            'goods_list'     => $goods_list,
            'total_amount'   => $total_amount,
            'total_quantity' => $total_quantity,
            'recovery_time'  => GoodsDiscountService::getRecoveryTimeConfig(),
        ];
    }

    public function orderGoodsStock($ids, $shop_id, $orders)
    {
        $stock        = 0;//总抵扣数量
        $amount       = 0;//抵扣金额
        $to_stock_up  = false;
        $stock_arr    = [];
        $pay_amount   = 0;//剩余支付金额
        $order_info   = [];
        $no_sku_goods = [];//没有sku的商品


        $order_goods = Db::name('order_goods')->whereIn('order_id', $ids)->select();
        $option_ids  = [];
        foreach ($order_goods as $v) {
            $option_ids[] = (new GoodsOption())->getGoodsOption($v['goods_id'], $v['goods_attr_id'])['id'];
        }


        $option_ids = array_unique($option_ids);
        //先汇集每个订单里的sku，再汇总库存数量
        foreach ($option_ids as $option_id) {
            $shop_stock = Db::name('shop_stock')->where('shop_id', $shop_id)->where('option_id', $option_id)->sum('stock');
            if ($shop_stock != null && $shop_stock > 0) {
                $stock_arr[$option_id] = $shop_stock;
            }
        }
        $indexedArray = array_combine(array_column($orders, 'id'), $orders);

        foreach ($order_goods as $value) {
            $goods_id = $value['goods_id'];
            //每个商品根据商品id创建商品信息数组，组装返回值
            if (!isset($goods_info[$goods_id])) {
                $goods_info[$goods_id] = [];
            }

            //sku
            $goods_option = (new GoodsOption())->getGoodsOption($goods_id, $value['goods_attr_id']);


            $quantity = 0;//需要囤货的数量
            $goods    = Db::name('goods')->where('id', $goods_id)->find();

            if ($goods_option == null) {
                $price = $goods['shop_price'] + $goods['tax_price'];
                if (isset($no_sku_goods[$goods_id])) {
                    $current_stock = $no_sku_goods[$goods_id];
                } else {
                    $current_stock           = Db::name('shop_stock')->where('shop_id', $shop_id)->where('goods_id', $goods_id)->where('option_id', 0)->sum('stock');
                    $no_sku_goods[$goods_id] = $current_stock;
                }

                if ($current_stock > 0) {
                    if ($value['goods_num'] > $current_stock) {
                        $quantity    = $current_stock;
                        $pay_amount  += $price * ($value['goods_num'] - $current_stock);
                        $to_stock_up = true;
                    } else {
                        $quantity = $value['goods_num'];
                    }
                    $amount += $price * $quantity;
                    $stock  += $quantity;
                    //库存减少
                    $no_sku_goods[$goods_id] -= $quantity;
                } else {
                    //没库存，去囤货
                    if (Db::name('goods_discount')->where('goods_id', $value['goods_id'])->find() != null) {
                        $to_stock_up = true;
                    }
                    $pay_amount += $price * $value['goods_num'];
                }

            } else {
                $price = $goods_option['shop_price'] + $goods['tax_price'];;
                //有囤货库存可以抵扣
                if (isset($stock_arr[$goods_option['id']]) && ($current_stock = $stock_arr[$goods_option['id']]) > 0) {
                    //判断订单数量是否大于当前库存
                    if ($value['goods_num'] > $current_stock) {
                        $quantity    = $current_stock;
                        $pay_amount  += $price * ($value['goods_num'] - $current_stock);
                        $to_stock_up = true;
                    } else {
                        $quantity = $value['goods_num'];
                    }
                    $amount += $price * $quantity;
                    $stock  += $quantity;
                    //库存减少
                    $stock_arr[$goods_option['id']] -= $quantity;
                } else {
                    //没库存，去囤货
                    if (Db::name('goods_discount')->where('goods_id', $value['goods_id'])->find() != null) {
                        $to_stock_up = true;
                    }

                    $pay_amount += $price * $value['goods_num'];
                }
            }


            $pay_amount += $indexedArray[$value['order_id']]['purchase_freight'];

            $order_info[] = [
                'price'    => $price,
                'quantity' => $value['goods_num'],
                'amount'   => $price * $value['goods_num'] + $indexedArray[$value['order_id']]['purchase_freight'],
            ];
        }


        return [
            'stock'       => $stock,
            'amount'      => $amount,
            'to_stock_up' => $to_stock_up,
            'pay_amount'  => $pay_amount,
            'order_info'  => $order_info,
        ];
    }


    public function calculatePrice($goods_list)
    {
        $goodsDiscountService = new GoodsDiscountService();
        foreach ($goods_list as &$item) {
            $priceData = $goodsDiscountService->getGoodsDiscountPrice($item['goods_id'], $item['sku']);
            unset($priceData['sku']);
            $item['price_data'] = $priceData;
        }
        return $goods_list;
    }

    public function calculateQuantity($goods_list)
    {
        foreach ($goods_list as &$item) {
            $goods_discount = GoodsDiscountService::getGoodsDiscountByGoodsId($item['goods_id']);
            if ($goods_discount != null) {
                $total_quantity = array_sum(array_column($item['sku'], 'quantity'));
                // 获取最小值
                $min_number = min(array_column($goods_discount['rules'], 'number'));
                //如果所需囤货数量小于最小囤货值
                if ($total_quantity < $min_number) {
                    $sku_count = count($item['sku']);
                    // 计算均分的商和余数
                    $base_value = intdiv($min_number, $sku_count); // 每个基本分配值
                    $remainder  = $min_number % $sku_count; // 余数

                    foreach ($item['sku'] as $index => &$value) {
                        // 给前 remainder 个分配多 1
                        $value['quantity'] = $base_value + ($index < $remainder ? 1 : 0);
                    }
                } else {
                    foreach ($item['sku'] as &$value) {
                        // 超过 min_number 时，直接设置为总量
                        $value['quantity'] = $total_quantity;
                    }
                }
            }
        }
        return $goods_list;
    }

    /**
     * 获取单个sku的商家囤货库存
     *
     * @param $shop_id
     * @param $goods_id
     * @param $goods_spec
     * @return float|int|string
     */
    public static function getShopStock($shop_id, $goods_id, $goods_spec)
    {
        $option_id = 0;
        if ($goods_spec != '') {
            $option = (new GoodsOption())->getGoodsOption($goods_id, $goods_spec);
            if ($option != null) {
                $option_id = $option['id'];
            }
        }
        return Db::name('shop_stock')->where('shop_id', $shop_id)->where('goods_id', $goods_id)->where('option_id', $option_id)->sum('stock');
    }

    /**
     * 判断是否可以去囤货
     *
     * @param $quantity
     * @param $shop_id
     * @param $goods_id
     * @param $goods_spec
     * @return bool
     */
    public static function canToStockUp($quantity, $shop_id, $goods_id, $goods_spec)
    {
        $to_stock_up = false;
        if ($quantity <= 0) {
            return false;
        }
//        $shop_stock = self::getShopStock($shop_id, $goods_id, $goods_spec);
//        if ($quantity > $shop_stock) {
            if (Db::name('goods_discount')->where('goods_id', $goods_id)->find() != null) {
                $to_stock_up = true;
            }
//        }
        return $to_stock_up;
    }

    public static function useStockByOrderGoods($quantity, $shop_id, $goods_id, $goods_spec)
    {
        $goods_stock = ShopService::getShopStock($shop_id, $goods_id, $goods_spec);
        $use_stock   = min($quantity, $goods_stock);
        return $use_stock;
    }

    /**
     * 获取订单采购单价
     *
     * @param $goods_id
     * @param $goods_spec
     * @return array|bool|float|int|mixed|object|\stdClass|null
     */
    public static function getOrderPurchasePrice($goods_id, $goods_spec = '')
    {
        $goods = Db::name('goods')->where('id', $goods_id)->find();
        if ($goods == null) {
            return api_throw('商品不存在');
        }
        $price = $goods['shop_price'];
        if ($goods_spec != '') {
            $option = (new GoodsOption())->getGoodsOption($goods_id, $goods_spec);
            $price  = $option['shop_price'];
            if ($price == null) {
                return api_throw('商品规格不存在');
            }

        }
        //$price += $goods['tax_price'];
        $price += GoodsModel::tax_price((float)$price, (float)$goods['tax_rate']);
        return $price;
    }

    /**
     * 获取保证金余额
     *
     * @param $shop_id
     * @return int
     */
    public static function getShopDepositBalance($shop_id)
    {
        $balance = 0;

        $apply = Db::name('apply_info')->where('shop_id', $shop_id)->order('id desc')->find();
        if ($apply == null) {
            return $balance;
        }

//        $rz_order = Db::name('rz_order')->where('apply_id', $apply['id'])->where('state', 1)->where('tui', 0)->sum('total_price');
//        if ($rz_order != null) {
//            $balance += $rz_order['total_price'];
//        }
        $balance += Db::name('rz_pic')->where('apply_id', $apply['id'])->where('type', 2)->where('checked', 1)->sum('amount');

        return $balance;
    }

    /**
     * 保证金转余额
     *
     * @param $shop_id
     * @param $amount
     * @return mixed
     */
    public static function decShopDepositToWallet($shop_id, $total_amount)
    {
        $shop_deposit_balance = ShopService::getShopDepositBalance($shop_id);

        $amount = min($shop_deposit_balance, $total_amount);//转移金额

        if ($amount <= 0){
            return $amount;
        }

        $shopWalletService = new ShopWalletService();

        //增加商家钱包余额
        $shopWalletService->incBalance($amount, $shop_id, 'rz_pic', 0);

        $apply = Db::name('apply_info')->where('shop_id', $shop_id)->order('id desc')->find();

        $list = Db::name('rz_pic')->where('apply_id', $apply['id'])->where('checked', 1)->where('amount', '>', 0)->select();
        $dec_amount = $amount;
        foreach ($list as $item){
            $deduct = min($item['amount'], $dec_amount);
            Db::name('rz_pic')->where('id', $item['id'])->setDec('amount', $deduct);

            $dec_amount -= $deduct;
            if ($dec_amount <= 0) {
                break;
            }
        }
        //添加记录
        Db::name('shop_deposit_log')->insert([
            'shop_id'    => $shop_id,
            'amount'     => -$amount,
            'source'     => '转出余额',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        //保证金不足自营产品全部下架
        $config_amount = Db::name('apply_config')->where('id',2)->value('amount');
        if (($shop_deposit_balance - $total_amount) < $config_amount){
            Db::name('goods_shop')->where('shop_id', $shop_id)->where('type', 2)->update(['status' => 2]);
        }
        return $amount;
    }

    public static function shopInfoValidate($data, $shop_id = 0, $shop_name_unique = true)
    {
        // 规则: shop_name 必填、唯一、长度 6-39
        if (empty($data['shop_name'])) {
            return '店铺名称不能为空';
        } elseif (strlen($data['shop_name']) < 6 || strlen($data['shop_name']) > 39) {
            return '店铺名称只能为6到39个字符';
        }

        if ($shop_name_unique == true){
            if (self::isShopNameExists($data['shop_name'], $shop_id)){
                return '店铺名称已存在';
            }
        }

        // 规则: shop_desc 必填、最大长度 5000
        if (empty($data['shop_desc'])) {
            return '商铺描述不能为空';
        } elseif (strlen($data['shop_desc']) > 5000) {
            return '店铺描述最多5000个字符';
        }

        // 规则: search_keywords 必填、最大长度 255
        if (empty($data['search_keywords'])) {
            return '搜索关键词不能为空';
        } elseif (strlen($data['search_keywords']) > 255) {
            return '搜索关键词最多255个字符';
        }

        // 规则: contacts 必填、长度 2-30
        if (empty($data['contacts'])) {
            return '联系人姓名不能为空';
        } elseif (strlen($data['contacts']) < 2 || strlen($data['contacts']) > 30) {
            return '联系人姓名只能为2到30个字符';
        }

        // 规则: telephone 必填
        if (empty($data['telephone'])) {
            return '手机号不能为空';
        }

        return true;
    }

    public static function isShopNameExists($shop_name, $shop_id)
    {
        if (Db::name('shops')->where('id', '<>', $shop_id)->where('shop_name', $shop_name)->find() != null){
            return true;
        }
        return false;
    }
}
