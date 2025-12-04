<?php

namespace app\shop\validate;

use think\Validate;

class Goods extends Validate
{
    protected $rule = [
        'goods_name'                    => 'require',
        'cate_id'                       => ['require', 'regex' => '/^\+?[1-9][0-9]*$/'],
        'market_price'                  => ['requireWith:hasoption,0', 'regex' => '/(^[1-9]([0-9]+)?(\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\.[0-9]([0-9])?$)/', 'gt' => 0],
        'shop_price'                    => ['requireWith:hasoption,0', 'regex' => '/(^[1-9]([0-9]+)?(\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\.[0-9]([0-9])?$)/', 'gt' => 0, 'lt' => 'market_price'],
        'goods_desc'                    => 'require',
        'search_keywords'               => 'require|max:100',
        'free_delivery_opened'          => 'in:0,1',
        'free_delivery_threshold_price' => 'requireIf:free_delivery_opened,1|number',
        //        'onsale'=>'require|in:0,1',
        //        'is_send_free'=>'require|in:0,1',
        //        'is_new'=>'require|in:0,1',
        //        'is_special'=>'require|in:0,1',
        //        'is_hot'=>'require|in:0,1',
        //        'is_recommend'=>'require|in:0,1',
        //        'is_recycle'=>'require|in:0,1',
        //        'type_id' => ['require','regex'=>'/^\+?[1-9][0-9]*$/'],
        'shop_id'                       => ['require', 'regex' => '/^\+?[1-9][0-9]*$/'],
        'goods_pics'                    => 'require',
        'optionArray'                   => 'checkOptionArray',
        'spec_id'                       => 'checkSpec',
        'hasoption'                     => 'require',
        'tax_rate'                      => ['require', 'regex' => '/^\d+(\.\d{1,2})?$/', 'elt' => 100, 'egt' => 0],
        'weight'                        => ['requireWith:hasoption,0', 'regex' => '/(^[1-9]([0-9]+)?(\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\.[0-9]([0-9])?$)/', 'gt' => 0],
    ];

    protected $message = [
        'goods_name.require'                      => '商品名称不能为空',
        'goods_name.max'                          => '商品名称最多50个字符',
        'cate_id.require'                         => '请选择商品分类',
        'cate_id.regex'                           => '商品分类参数错误',
        'market_price.requireWith'                => '≈',
        'market_price.regex'                      => '市场价格格式错误',
        'market_price.gt'                         => '市场价格需大于0',
        'shop_price.requireWith'                  => '商品价格不能为空',
        'shop_price.regex'                        => '商品价格格式错误',
        'shop_price.gt'                           => '商品价格需大于0',
        'shop_price.lt'                           => '商品价格需小于市场价格',
        'goods_desc.require'                      => '商品详情不能为空',
        'search_keywords.require'                 => '搜索关键词不能为空',
        'search_keywords.max'                     => '搜索关键词最多100个字符',
        'free_delivery_opened.in'                 => '免费配送开关参数错误',
        'free_delivery_threshold_price.requireIf' => '请填写免费配送金额',
        'free_delivery_threshold_price.number'    => '免费配送金额必须为数字',
        'tax_rate.require'                        => '请填写税率',
        'tax_rate.regex'                          => '税率格式错误',
        'tax_rate.elt'                            => '税率需小于100',
        'tax_rate.egt'                            => '税率需大于0',
        // 'free_delivery_threshold_price.egt' => '免费配送金额需大于0',
        //        'onsale.require' => '请选择上架或下架',
        //        'onsale.in' => '上下架参数错误',
        //        'is_send_free.require' => '请选择是否设为包邮',
        //        'is_send_free.in' => '设为包邮参数错误',
        //        'is_new.require' => '请选择是否设为新品',
        //        'is_new.in' => '设为新品参数错误',
        //        'is_hot.require' => '请选择是否设为热销',
        //        'is_hot.in' => '设为热销参数错误',
        //        'is_recommend.require' => '请选择是否设为推荐',
        //        'is_recommend.in' => '设为推荐参数错误',
        //        'is_recycle.require' => '请选择是否放入回收站',
        //        'is_recycle.in' => '是否放入回收站参数错误',
        //        'type_id.require' => '缺少商品类型参数',
        //        'type_id.regex' => '缺少商品类型参数',
        'shop_id.require'                         => '缺少商家参数',
        'shop_id.regex'                           => '缺少商家参数',
        'goods_pics.require'                      => '请上传商品图片',
        'weight.requireWith'                      => '重量不能为空',
        'weight.regex'                            => '重量格式错误',
        'weight.gt'                               => '重量需大于0',
    ];

    protected $scene = [
        'edit' => [
            'goods_name',
            'cate_id',
            'shcate_id',
            'market_price',
            'shop_price',
            'search_keywords',
            'goods_desc',
            'onsale',
            'is_send_free',
            'is_new',
            'is_special',
            'is_hot',
            'is_recommend',
            'is_recycle',
            'shop_id',
            'optionArray',
            'spec_id',
            'free_delivery_opened',
            'free_delivery_threshold_price',
            'tax_rate',
            'weight'
        ],
    ];

    protected function checkSpec($value, $rule, $data)
    {
        if (isset($data['spec_id']) && !is_array($data['spec_id'])) {
            return '规格错误';
        }

        $specCount = count($data['spec_id']);

        if ((isset($data['hasoption']) && (int)$data['hasoption'] === 1) && $specCount === 0) {
            return '规格错误';
        }

        // 验证 spec_title
        if (!is_array($data['spec_title']) || count($data['spec_title']) != $specCount) {
            return '规格标题错误';
        }

        // 验证 spec_title 是否重复
        if (count($data['spec_title']) != count(array_unique($data['spec_title']))) {
            return '规格标题重复';
        }

        foreach ($data['spec_title'] as $specTitle) {
            if (trim($specTitle) === '') {
                return '规格标题不能为空';
            }
        }

        // 验证 spec_item_title
        foreach ($data['spec_id'] as $spceID) {
            $spceItemTitleKey = "spec_item_title_{$spceID}";
            if (!isset($data[$spceItemTitleKey]) || !is_array($data[$spceItemTitleKey]) || count($data[$spceItemTitleKey]) == 0) {
                return '规格项标题错误';
            }

            // 验证 spec_item_title 是否有空白
            foreach ($data[$spceItemTitleKey] as $specItemTitle) {
                if (trim($specItemTitle) === '') {
                    return '规格项标题不能为空';
                }
            }
        }

        return true;
    }

    // 自定义验证规则
    protected function checkOptionArray($value, $rule, $data)
    {
        if (!isset($data['hasoption']) || $data['hasoption'] != 1) {
            return true;
        }

        if (($value = json_decode($value, true)) === null && !is_array($value)) {
            return '商品规格参数错误';
        }

        if (!isset($value['option_ids']) || count($value['option_ids']) === 0) {
            return '请填写商品规格';
        }

        for ($i = 0; $i < count($value['option_ids']); $i++) {
            $stock        = trim($value['option_stock'][$i]);
            $marketPrice  = trim($value['option_marketprice'][$i]);
            $productPrice = trim($value['option_productprice'][$i]);
            $costPrice    = trim($value['option_costprice'][$i]);
            $sku          = trim($value['option_sku'][$i]);
            $weight       = trim($value['option_weight'][$i]);
            if ($stock === '' || !is_numeric($stock) || $stock < 0) {
                return '库存不能小于0';
            }
            if ($marketPrice === '' || !is_numeric($marketPrice) || $marketPrice < 0) {
                return '市场价格不能小于0';
            }
            if ($productPrice === '' || !is_numeric($productPrice) || $productPrice < 0) {
                return '销售价格不能小于0';
            }

            if ($productPrice > $marketPrice) {
                return '商品价格需小于市场价格';
            }

            if ($costPrice === '' || !is_numeric($costPrice) || $costPrice < 0) {
                return '成本价格不能小于0';
            }
            if (empty($sku)) {
                return 'SKU不能为空';
            }
            if ($weight !== '' && (!is_numeric($weight) || $weight < 0)) {
                return '重量不能小于0';
            }

        }
        return true;
    }

}