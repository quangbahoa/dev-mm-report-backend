<?php
declare(strict_types=1);

namespace app\shop\validate;

use think\Validate;

class GoodsPost extends Validate
{
    protected $rule = [
        'id'                            => 'number',
        'cate_id'                       => 'require|number',
        'shcate_id'                     => 'number',
        'thumb_url'                     => 'require|url',
        'can_code'                      => 'require|in:1,2',
        'hasoption'                     => 'require|in:0,1',
        'market_price'                  => ['requireIf' => 'hasoption,0', 'number', 'gt' => 0, 'elt' => \app\shop\model\Goods::PRICE_MAX_AMOUNT],
        'shop_price'                    => 'requireIf:hasoption,0|number|gt:0|elt:market_price',
        'cost_price'                    => 'requireIf:hasoption,0|number|gt:0|elt:shop_price',
        'total'                         => ['requireIf' => 'hasoption,0', 'number', 'egt' => 0, 'elt' => \app\shop\model\Goods::TOTAL_MAX],
        'sku'                           => 'require|max:100',
        'weight'                        => ['requireIf' => 'hasoption,0', 'number', 'gt' => 0, 'elt' => \app\shop\model\Goods::WEIGHT_MAX],
        'tax_rate'                      => ['require', 'regex' => '/^\d*(\.\d{1,2})?$/', 'elt' => 100, 'egt' => 0],
        'free_delivery_opened'          => 'require|in:0,1',
        'free_delivery_threshold_price' => 'requireIf:free_delivery_opened, 1|number|gt:0',
        'search_keywords'               => 'max:100',
        'keywords'                      => 'max:100',
        'goods_brief'                   => 'max:250',
        'goods_pics'                    => 'require|array'
    ];

    protected $message = [
        'id.number'                               => '参数错误',
        'cate_id.require'                         => '请选择商品分类',
        'cate_id.number'                          => '请选择商品分类',
        'shcate_id.number'                        => '参数错误',
        'thumb_url.require'                       => '请上传商品图片',
        'thumb_url.url'                           => '请上传商品图片',
        'can_code.in'                             => '参数错误',
        'hasoption.require'                       => '请选择是否设置规格',
        'hasoption.in'                            => '参数错误',
        'market_price.requireIf'                  => '市场价格格式错误',
        'market_price.number'                     => '市场价格格式错误',
        'market_price.gt'                         => '市场价格需大于0',
        'market_price.elt'                        => '市场价格格式错误',
        'shop_price.requireIf'                    => '商品价格不能为空',
        'shop_price.number'                       => '商品价格格式错误',
        'shop_price.gt'                           => '商品价格需大于0',
        'cost_price.requireIf'                    => '成本价不能为空',
        'cost_price.number'                       => '成本价格式错误',
        'cost_price.gt'                           => '成本价需大于0',
        'total.requireIf'                         => '库存不能为空',
        'total.number'                            => '库存格式错误',
        'total.egt'                               => '库存需大于0',
        'total.elt'                               => '库存格式错误',
        'sku.require'                             => '请填写商品编号',
        'sku.max'                                 => '商品编号最多100个字符',
        'weight.requireIf'                        => '请填写商品重量',
        'weight.number'                           => '商品重量格式错误',
        'weight.gt'                               => '商品重量需大于0',
        'weight.elt'                              => '商品重量格式错误',
        'tax_rate.require'                        => '请填写税率',
        'tax_rate.regex'                          => '税率格式错误',
        'tax_rate.elt'                            => '税率需小于100',
        'tax_rate.egt'                            => '税率需大于0',
        'free_delivery_opened.in'                 => '参数错误',
        'free_delivery_threshold_price.requireIf' => '参数错误',
        'free_delivery_threshold_price.gt'        => '免费配送金额需大于0',
        'goods_pics.require'                      => '请上传商品图片',
        'goods_pics.array'                        => '请上传商品图片',
    ];

    /**
     * 添加商品多语言验证规则
     * @param string $code
     * @param $require
     * @return void
     */
    public function addGoodsLang(string $code, $require = false)
    {
        $this->rule(
            "goods_name_{$code}",
            array_merge($require ? ['require'] : [], ['max' => 250])
        );
        $this->message([
            "goods_name_{$code}.require" => "商品名称不能为空",
            "goods_name_{$code}.max"     => "商品名称最多250个字符",
        ]);

        if ($require) {
            $this->rule(
                "goods_desc_{$code}",
                array_merge($require ? ['require'] : [], ['max' => 250])
            );
            $this->message([
                "goods_desc_{$code}.require" => "商品描述不能为空",
            ]);
        }
    }
}