<?php
declare(strict_types=1);

namespace app\admin\controller;

use think\Db;

/**
 * 首页商品推荐
 */
class HomeGoodsRecommend extends Common
{
    public function lst()
    {
        $keyword = input('keyword/s', '', 'trim');

        $query = db('home_goods_recommend')->alias('recommend')
            ->join('goods_shop a', 'recommend.goods_shop_id = a.id', 'left')
            ->join('goods b', 'a.goods_id = b.id', 'left')
            ->join('shops c', 'a.shop_id = c.id', 'left')
            ->field('recommend.id,recommend.goods_shop_id,recommend.sort,b.id as goods_id,b.goods_name,b.thumb_url,c.shop_name,c.open_status as shop_open_status')
            ->orderRaw('recommend.sort desc,recommend.id desc');

        (function () use ($query, $keyword) {
            if ($keyword !== '') {
                $query->where('b.goods_name', 'like', "%{$keyword}%");
            }
        })();
        $list = $query->paginate(50);

        $this->assign('list', $list);
        $this->assign('pnum', input('page/d', 1));

        return request()->isAjax()
            ? $this->fetch('ajaxpage')
            : $this->fetch('lst');
    }

    public function goods()
    {
        $keyword = input('keyword/s', '', 'trim');
        $cateId  = input('cate_id/d', 0, 'intval');

        $query = Db::name('goods_shop')->alias('goods_shop')
            ->join('goods goods', 'goods_shop.goods_id = goods.id')
            ->join('shops shops', 'goods_shop.shop_id = shops.id')
            ->join('category category', 'goods.cate_id = category.id')
            ->field('goods_shop.id,goods.id as goods_id,goods.goods_name,goods.thumb_url,category.cate_name,shops.shop_name,goods_shop.rec_sort')
            ->where('goods_shop.status', 1)
            ->where('shops.open_status', 1) // 店铺必须开启
            ->where(function ($query) {
                $query->whereNotExists(
                    Db::name('home_goods_recommend')->fetchSql()
                        ->whereExp('goods_shop_id', "= `goods_shop`.`id`")
                        ->column('1')
                );
            })
            ->order('goods_shop.rec_sort desc,goods_shop.id asc');

        if ($keyword !== '') {
            $query->where('goods.goods_name', 'like', "%{$keyword}%");
        }

        $cateres = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();

        if ($cateId > 0) {
            $query = $query->whereIn('goods.cate_id', array_merge([$cateId], get_all_child($cateres, $cateId)));
        }

        $list = $query->paginate(10, false, ['query' => request()->param()]);

        $this->assign('list', $list);
        $this->assign('pnum', input('page/d', 1));
        $this->assign('cateres', recursive($cateres));
        $this->assign('keyword', !empty($keyword) ? $keyword : '');

        if (request()->isAjax()) {
            return $this->fetch('home_goods_recommend/goods/ajaxpage');
        }
        return $this->fetch('home_goods_recommend/goods/lst');
    }

    //增加推荐商品
    public function add()
    {
        $id  = request()->post()['id'];
        $ids = is_array($id) ? $id : [$id];

        // 获取商品信息
        $goods_list = Db::name('goods_shop')->where('id', 'in', $ids)->select();

        // 启动事务
        Db::startTrans();
        try {
            foreach ($goods_list as $goods) {
                if (!Db::name('home_goods_recommend')->where(['goods_shop_id' => $goods['id']])->find()) {
                    Db::name('home_goods_recommend')->insert([
                        'goods_shop_id' => $goods['id'],
                        'created_at'    => date('Y-m-d H:i:s')
                    ]);
                }
            }
            //提交事务
            Db::commit();
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            return ['code' => 0, 'msg' => '添加失败'];
        }

        return ['code' => 1, 'msg' => '添加成功'];
    }


    public function order()
    {
        $data = input('post.');
        if (!empty($data['sort'])) {
            Db::startTrans();
            try {
                foreach ($data['sort'] as $key => $v) {
                    if ((int)$v > 99) {
                        Db::rollback();
                        return json(['status' => 0, 'mess' => '99']);
                    }
                    Db::name('home_goods_recommend')->where('id', (int)$key)->update(['sort' => (int)$v]);
                }
                //提交事务
                Db::commit();
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                return json(['status' => 0, 'mess' => '更新排序失败']);
            }
        }
        return json(['status' => 1, 'mess' => '更新排序成功']);
    }

    //批量移除
    public function batchOnsale()
    {
        $ids = (array)request()->param()['ids'];

        Db::name('home_goods_recommend')->whereIn('id', array_map('intval', $ids))->delete();

        return json(['status' => 1, 'mess' => '移除成功']);
    }
}
