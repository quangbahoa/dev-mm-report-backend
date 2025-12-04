<?php
namespace app\supplieradmin\validate;
use think\Validate;

class Goods extends Validate
{
    protected $rule = [
        'goods_name' => 'require',
        'cate_id'=>['require','regex'=>'/^\+?[1-9][0-9]*$/'],
//        'shcate_id'=>['require','regex'=>'/^\+?[1-9][0-9]*$/'],
        'market_price'=>['requireWith:hasoption,0','regex'=>'/(^[1-9]([0-9]+)?(\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\.[0-9]([0-9])?$)/','gt'=>0],
//        'shop_price'=>['require','regex'=>'/(^[1-9]([0-9]+)?(\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\.[0-9]([0-9])?$)/','gt'=>0,'lt'=>'market_price'],
        'shop_price'=>['requireWith:hasoption,0','regex'=>'/(^[1-9]([0-9]+)?(\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\.[0-9]([0-9])?$)/','gt'=>0],
        'search_keywords' => 'require|max:100',
        'goods_desc'=>'require',
//        'is_send_free'=>'require|in:0,1',
        'is_recycle'=>'require|in:0,1',
//        'type_id' => ['require','regex'=>'/^\+?[1-9][0-9]*$/'],
        'shop_id' => ['require','regex'=>'/^\+?[0-9][0-9]*$/'],
        'spec_id' => 'checkSpec',
//        'goods_pics' => 'require',
        'tax_rate' => ['require', 'regex' => '/^\d+(\.\d{1,2})?$/', 'elt' => 100, 'egt' => 0],
        'weight'=>['requireWith:hasoption,0','regex'=>'/(^[1-9]([0-9]+)?(\.[0-9]{1,2})?$)|(^(0){1}$)|(^[0-9]\.[0-9]([0-9])?$)/','gt'=>0],
    ];

    protected $message = [
        'goods_name.require' => '商品名称不能为空',
        'cate_id.require' => '请选择商品分类',
        'cate_id.regex' => '商品分类参数错误',
//        'shcate_id.require' => '请选择店铺分类',
//        'shcate_id.regex' => '店铺分类参数错误',
        'market_price.requireWith' => '市场价格不能为空',
        'market_price.regex' => '市场价格格式错误',
        'market_price.gt' => '市场价格需大于0',
        'shop_price.requireWith' => '商品价格不能为空',
        'shop_price.regex' => '商品价格格式错误',
        'shop_price.gt' => '商品价格需大于0',
//        'shop_price.lt'=> '商品价格需小于市场价格',
        'tax_rate.require' => '请填写税率',
        'tax_rate.regex' => '税率格式错误',
        'tax_rate.elt' => '税率需小于100',
        'tax_rate.egt' => '税率需大于0',
        'search_keywords.require' => '搜索关键词不能为空',
        'search_keywords.max' => '搜索关键词最多100个字符',
        'goods_desc.require' => '商品详情不能为空',
        'is_send_free.require' => '请选择是否设为包邮',
        'is_send_free.in' => '设为包邮参数错误',
        'is_recycle.require' => '请选择是否放入回收站',
        'is_recycle.in' => '是否放入回收站参数错误',
//        'type_id.require' => '缺少商品类型参数',
//        'type_id.regex' => '缺少商品类型参数',
        'shop_id.require' => '缺少商家参数',
        'shop_id.regex' => '缺少商家参数',
//        'goods_pics.require' => '请上传商品图片',
        'weight.requireWith' => '重量不能为空',
        'weight.regex' => '重量格式错误',
        'weight.gt' => '重量需大于0',
    ];

    protected $scene = [
        'edit'  =>  ['goods_name','cate_id','shcate_id','market_price','shop_price','search_keywords','goods_desc','onsale','is_send_free','is_hot', 'is_recycle','shop_id', 'spec_id', 'tax_rate','weight'],
    ];

    protected function checkSpec($value, $rule, $data) {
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

}
