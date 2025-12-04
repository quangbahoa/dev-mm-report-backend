<?php

namespace app\supplieradmin\controller;

use app\Service\GoodsDiscountService;
use think\Db;

class GoodsDiscount extends Common
{
    public function lst()
    {
        $where = [];
        if (input('post.name') != null) {
            $where['name'] = ['like', '%' . input('post.name') . '%'];
        }
        $list = Db::name('discount_templates')->where($where)->order('id desc')->paginate(10)
            ->each(function ($item) {
                $item['rules'] = json_decode($item['rules'], true);
                return $item;
            });


        $this->assign('list', $list);
        $this->assign('page', $list->render());
        return $this->fetch();
    }


    // 保存折扣模板
    public function add()
    {
        if (!request()->isAjax()) {
            return $this->fetch();
        }

        $data = GoodsDiscountService::validateTemplateData(input('post.'));

        $template = [
            'name'          => $data['name'],
            'rules'         => json_encode($data['rules']),
            'recovery_rate' => $data['recovery_rate'],
            'created_at'    => date('Y-m-d H:i:s'),
        ];
        Db::name('discount_templates')->insert($template);
        return api_return();
    }

    public function edit()
    {
        $id = input('param.id');
        if (!request()->isAjax()) {
            $data = Db::name('discount_templates')->where('id', $id)->find();

            $data['rules'] = json_decode($data['rules'], true);
            $this->assign('data', $data);
            return $this->fetch();
        }

        $data     = GoodsDiscountService::validateTemplateData(input('post.'));
        $discount = Db::name('discount_templates')->where('id', input('post.id'))->find();
        if ($discount == null) {
            return api_return('模板不存在');
        }

        $template = [
            'name'          => $data['name'],
            'rules'         => json_encode($data['rules']),
            'recovery_rate' => $data['recovery_rate'],
        ];
        Db::name('discount_templates')->where('id', $data['id'])->update($template);
        return api_return();
    }

    // 应用折扣模板
    public function applyTemplate()
    {
        $templateId = input('post.template_id');
        $productIds = input('post.product_ids');

        if (!$templateId || !$productIds || !is_array($productIds)) {
            return json(['status' => 'error', 'message' => '模板ID或商品ID格式错误']);
        }

        // 从数据库获取模板
        $template = Db::name('discount_templates')->where('id', $templateId)->find();

        if (!$template) {
            return json(['status' => 'error', 'message' => '模板不存在']);
        }

        $rules = json_decode($template['rules'], true);

        // 批量设置商品的折扣价格
        foreach ($productIds as $productId) {
            foreach ($rules as $rule) {
                Db::name('product_discounts')->insert([
                    'product_id'   => $productId,
                    'min_quantity' => $rule['min_quantity'],
                    'discount'     => $rule['discount'],
                ]);
            }
        }

        return json(['status' => 'success', 'message' => '折扣已应用']);
    }

    // 批量设置折扣价
    public function setDiscount()
    {
        $data = input('post.');

        if (!isset($data['product_ids']) || !isset($data['rules']) || !is_array($data['product_ids']) || !is_array($data['rules'])) {
            return json(['status' => 'error', 'message' => '商品ID或规则格式错误']);
        }

        foreach ($data['product_ids'] as $productId) {
            foreach ($data['rules'] as $rule) {
                Db::name('product_discounts')->insert([
                    'product_id'   => $productId,
                    'min_quantity' => $rule['min_quantity'],
                    'discount'     => $rule['discount'],
                ]);
            }
        }

        return json(['status' => 'success', 'message' => '折扣设置成功']);
    }

    public function destroy()
    {
        $id = input('post.id');
        if (!$id) {
            return api_return('ID不能为空');
        }
        Db::name('discount_templates')->where('id', $id)->delete();
        return api_return();
    }

    public function getTemplates()
    {
        $list = Db::name('discount_templates')->order('id desc')->select();
        foreach ($list as &$item) {
            $rules = json_decode($item['rules'], true);
//            $str   = '';
//            foreach ($rules as $key => $rule) {
//                $str .= '<div>' . $rule['number'] . '/' . $rule['discount'] . '%</div>';
//            }
//            $str .= '<div>回收比例: ' . $item['recovery_rate'] . '%</div>';
            $item['rules'] = $rules;
        }
        return json(['code' => 0, 'data' => $list]);
    }
}
