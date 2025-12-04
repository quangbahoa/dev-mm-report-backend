<?php
declare(strict_types=1);

namespace app\promotion\controller\admin;

use app\admin\controller\Common;

class ChannelPromotion extends Common
{
    public function create(string $activityType, int $activityID)
    {
        return $this->fetch('create', compact('activityType', 'activityID'));
    }

    public function store(string $activityType, int $activityID)
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不允许');
        }

        $validate = new \app\promotion\validate\admin\channelPromotion\Save();
        if (!$validate->check(input('post.'))) {
            return json(['status' => 0, 'mess' => $validate->getError()]);
        }
        unset($validate);

        // 判断key是否存在
        if (\app\promotion\model\ChannelPromotion::activityPromotionExists($activityType, $activityID, input('post.promotion_key/s'))) {
            return json(['status' => 0, 'mess' => '该推广Key已存在']);
        }

        $promotion                = new \app\promotion\model\ChannelPromotion();
        $promotion->activity_type = $activityType;
        $promotion->activity_id   = $activityID;
        $promotion->promotion_key = input('post.promotion_key/s');
        $promotion->channel_name  = input('post.channel_name/s');
        $promotion->save();

        return json(['status' => 1, 'mess' => '添加成功']);
    }

    public function edit(int $id)
    {
        $promotion = \app\promotion\model\ChannelPromotion::get($id);
        if ($promotion === null) {
            $this->error('数据不存在');
        }

        return $this->fetch('edit', compact('promotion'));
    }

    public function update(int $id)
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式不允许');
        }

        $promotion = \app\promotion\model\ChannelPromotion::get($id);
        if ($promotion === null) {
            return json(['status' => 0, 'mess' => '数据不存在']);
        }

        $validate = new \app\promotion\validate\admin\channelPromotion\Save();
        if (!$validate->check(input('post.'))) {
            return json(['status' => 0, 'mess' => $validate->getError()]);
        }
        unset($validate);

        // 判断key是否存在
        if (
            $promotion->promotion_key !== input('post.promotion_key/s')
            && \app\promotion\model\ChannelPromotion::activityPromotionExists($promotion->activity_type, $promotion->activity_id, input('post.promotion_key/s'))) {
            return json(['status' => 0, 'mess' => '该推广Key已存在']);
        }

        $promotion->promotion_key = input('post.promotion_key/s');
        $promotion->channel_name  = input('post.channel_name/s');
        $promotion->save();

        return json(['status' => 1, 'mess' => '修改成功']);
    }

    public function delete(int $id)
    {
        $promotion = \app\promotion\model\ChannelPromotion::get($id);
        if ($promotion === null) {
            return json(['status' => 0, 'mess' => '数据不存在']);
        }

        $promotion->delete();

        return json(['status' => 1, 'mess' => '删除成功']);
    }
}