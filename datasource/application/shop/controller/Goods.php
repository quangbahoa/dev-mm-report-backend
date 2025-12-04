<?php
namespace app\shop\controller;

use app\Service\CategoryService;
use app\Service\GoodsService;
use app\shop\model\Goods as GoodsModel;
use app\shop\model\GoodsAttr as GoodsAttrModel;
use app\shop\model\GoodsLang as GoodsLangModel;
use app\shop\model\GoodsOption as GoodsOptionModel;
use app\shop\model\GoodsParam as GoodsParamModel;
use app\shop\model\GoodsPic as GoodsPicModel;
use app\shop\model\GoodsSpec as GoodsSpecModel;
use app\shop\model\GoodsSpecItem as GoodsSpecItemModel;
use think\Db;
use think\Lang;

class Goods extends Common
{
    public function lst()
    {
        $shopId       = session('shopsh_id');
        $shopAdminId  = session('shopadmin_id');
        $apply_config = Db::name('apply_config')->where(['id' => 2, 'status' => 1])->find();
        $shopAdmin    = Db::name('shop_admin')->where('id', $shopAdminId)->find();
        // 判断商家是否缴纳自营保证金
        if ($shopAdmin['zy_pay'] != 2 && ($apply_config !== null && $apply_config['amount'] > 0)) {
            return $this->fetch('power');
        }

        $filter  = input('filter/d', 3, fn($val) => in_array($val, [1, 2, 3]) ? (int) $val : 3);
        $keyword = input('keyword/s', '', 'trim');
        $cate_id = input('cate_id/d');

        $cateres = Db::name('shop_cate')
            ->where('shop_id', $shopId)
            ->field('id,cate_name,pid')
            ->order('sort asc')
            ->select();

        $query = Db::name('goods')->alias('goods')
            ->join('shop_cate shop_cate', 'goods.shcate_id = shop_cate.id', 'LEFT')
            ->join('goods_shop goods_shop', "goods.id = goods_shop.goods_id and goods.shop_id=goods_shop.shop_id", 'LEFT')
            ->join('goods related_goods', 'goods.related_goods_id = related_goods.id', 'LEFT')
            ->where('goods.shop_id', $shopId)
            ->where('goods.is_recycle', 0)
            ->field([
                'goods.id', 'goods.goods_name', 'goods.thumb_url', 'goods.market_price', 'goods.shop_price',
                'goods.cost_price', 'goods.onsale', 'goods.checked',
                'shop_cate.cate_name', 'goods_shop.status', 'goods_shop.fenxiao',
                'related_goods.shop_price as purchase_price','goods.hasoption'
            ])
            ->order(['goods.onsale' => 'desc', 'goods.id' => 'desc']);

        if ($filter != 3) {
            $query->where('goods_shop.status', $filter);
        }

        // 关键字搜索
        if ($keyword !== '') {
            $query->where('goods.goods_name', 'like', "%{$keyword}%");
        }

        // 分类搜索
        if ($cate_id !== 0 && $cate_id != null) {
            $query->whereIn('goods.shcate_id', [$cate_id, ...get_all_child($cateres, $cate_id)]);
        }
        $GoodsService = new GoodsService();
        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => request()->param()])
            ->each(function ($v) use ($GoodsService,$shopId) {
                if ($v['hasoption'] == 1) {
                    $v['goods_id']=$v['id'];
                    $v = $GoodsService->showPriceMinAndMaxByShop($v, $shopId,true);
                }
                return $v;
            });

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d', 1));
        $this->assign('filter', $filter);
        $this->assign('cateres', recursive($cateres));

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    public function catelist()
    {
        if (input('cate_id')) {
            $shopId = session('shopsh_id');
            $cid    = input('cate_id');

            $cates = Db::name('shop_cate')->where('id', $cid)->where('shop_id', $shopId)->find();
            if ($cates) {
                $filter = input('filter');
                if (!$filter || !in_array($filter, [1, 2, 3])) {
                    $filter = 3;
                }

                $where                 = [];
                $where['a.shop_id']    = $shopId;
                $where['a.is_recycle'] = 0;

                switch ($filter) {
                    case 1:
                        $where['a.onsale'] = 1;
                        break;
                    case 2:
                        $where['a.onsale'] = 0;
                        break;
                    case 3:

                        break;
                }


                $cate_name            = $cates['cate_name'];
                $cateres              = Db::name('shop_cate')->where('shop_id',
                    $shopId)->field('id,cate_name,pid')->order('sort asc')->select();
                $cateId               = [];
                $cateId               = get_all_child($cateres, $cid);
                $cateId[]             = $cid;
                $cateId               = implode(',', $cateId);
                $where['a.shcate_id'] = ['in', $cateId];
                $list                 = Db::name('goods')
                    ->alias('a')
                    ->field('a.id,a.goods_name,a.market_price,a.shop_price,a.onsale,a.checked,b.cate_name')
                    ->join('sp_shop_cate b', 'a.shcate_id = b.id', 'LEFT')
                    ->where($where)
                    ->order('a.addtime desc')
                    ->paginate(25);
                $page                 = $list->render();

                if (input('page')) {
                    $pnum = input('page');
                } else {
                    $pnum = 1;
                }

                $this->assign('cate_id', $cid);
                $this->assign('cate_name', $cate_name);
                $this->assign('list', $list);
                $this->assign('page', $page);
                $this->assign('pnum', $pnum);
                $this->assign('filter', $filter);
                $this->assign('cateres', recursive($cateres));
                if (request()->isAjax()) {
                    return $this->fetch('ajaxpage');
                } else {
                    return $this->fetch('lst');
                }
            } else {
                $this->error('参数错误');
            }
        } else {
            $this->error('缺少参数');
        }
    }

    //商品回收站
    public function hslst()
    {
        $shopId                = session('shopsh_id');
        $where                 = [];
        $where['a.shop_id']    = $shopId;
        $where['a.is_recycle'] = 1;
        $where['a.onsale']     = 0;
        $list                  = Db::name('goods')->alias('a')->field('a.id,a.goods_name,a.thumb_url,a.market_price,a.shop_price,a.onsale,a.checked,b.cate_name')->join('sp_shop_cate b',
            'a.shcate_id = b.id', 'LEFT')->where($where)->order('a.addtime desc')->paginate(10);
        $page                  = $list->render();

        $cateres = Db::name('shop_cate')->where('shop_id',
            $shopId)->field('id,cate_name,pid')->order('sort asc')->select();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);
        $this->assign('cateres', recursive($cateres));
        if (request()->isAjax()) {
            return $this->fetch('hsajaxpage');
        } else {
            return $this->fetch('hslst');
        }
    }

    //批量放入回收站
    public function batchRecycle()
    {
        $inputIds   = input('get.');
        $ids['ids'] = [];
        foreach ($inputIds['ids'] as $key => $value) {
            if ($value) {
                $ids['ids'][] = $value;
            }
        }
        $shopId = session('shopsh_id');
        if (!empty($ids) && is_array($ids['ids'])) {
            $goods = Db::name('goods')->field("id")->where('id', 'in', $ids['ids'])->where('shop_id',
                $shopId)->where('is_recycle', 0)->select();
            if (count($ids['ids']) == count($goods)) {
                // 启动事务
                Db::startTrans();
                try {
                    foreach ($ids['ids'] as $k => $v) {
                        Db::name('goods')->where('id', $v)->update(['is_recycle' => 1, 'onsale' => 0]);
                        $ymanages = Db::name('shop_management')->where('shop_id', $shopId)->where('cate_id',
                            $v['cate_id'])->find();
                        if ($ymanages) {
                            $good_manages = Db::name('goods')->where('shop_id', $shopId)->where('cate_id',
                                $v['cate_id'])->where('onsale', 1)->where('is_recycle', 1)->field('id')->find();
                            if (!$good_manages) {
                                Db::name('shop_management')->where('id', $ymanages['id'])->delete();
                            }
                        }

                        $yrbrands = Db::name('shop_managebrand')->where('shop_id', $shopId)->where('brand_id',
                            $v['brand_id'])->find();
                        if ($yrbrands) {
                            $good_brands = Db::name('goods')->where('shop_id', $shopId)->where('brand_id',
                                $v['brand_id'])->where('onsale', 1)->field('id')->find();
                            if (!$good_brands) {
                                Db::name('shop_managebrand')->where('id', $yrbrands['id'])->delete();
                            }
                        }
                    }

                    (new GoodsService())->setMinPriceShow($v);
//                    Db::name('shops')->where('id', $shopId)->setDec('goods_num', 1);
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('商品批量加入回收站', 'goods', $ids['ids']);
                    $value = ['status' => 1, 'mess' => '批量加入回收站成功'];
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    dump($e->getMessage());
                    die;
                    $value = ['status' => 0, 'mess' => '加入回收站失败'];
                }

            } else {
                $value = ['status' => 0, 'mess' => '找不到相关信息'];
            }
        } else {
            $value = ['status' => 0, 'mess' => '未选中任何数据'];
        }

        return json($value);
    }


    //批量上下架
    public function batchOnsale()
    {
        $data   = input('get.');
        $shopId = session('shopsh_id');
        if ($data['type'] == 2) {
            $typeMess = '上架';
            $onsale   = 1;
        } else {
            $typeMess = '下架';
            $onsale   = 2;
        }
        if (!empty($data['ids']) && is_array($data['ids'])) {
            $goods = Db::name('goods')
                ->where('id', 'in', $data['ids'])
                ->where('shop_id', $shopId)
                ->where('is_recycle', 0)
                ->select();
            if (count($data['ids']) == count($goods)) {
                // 启动事务
                Db::startTrans();
                try {
                    foreach ($data['ids'] as $k => $v) {
                        GoodsService::canPublish($shopId, $v);
                        //查看商品是否通过审核
                        $goods = Db::name('goods')->where('id', $v)->find();
                        if ($goods['checked'] == 1) {
                            Db::name('goods_shop')->where([
                                'goods_id' => $v, 'shop_id' => $shopId,
                            ])->update(['status' => $onsale]);
                            (new GoodsService())->setMinPriceShow($v);
                            ys_admin_logs('商品批量'.$typeMess, 'goods', $data['ids']);
                            $value = ['status' => 1, 'mess' => '批量'.$typeMess.'成功'];
                        } else {
                            $value = ['status' => 0, 'mess' => '商品未通过审核'];
                        }
                    }
                    // 提交事务
                    Db::commit();
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    die;
                    $value = ['status' => 0, 'mess' => $typeMess.'失败'];
                }

            } else {
                $value = ['status' => 0, 'mess' => '找不到相关信息'];
            }
        } else {
            $value = ['status' => 0, 'mess' => '未选中任何数据'];
        }

        return json($value);
    }

    //批量修改分类
    public function setcate()
    {
        if (request()->isAjax()) {
            $data  = input('post.');
            $ids   = explode(',', $data['ids']);
            $goods = db('goods');
            // 启动事务
            Db::startTrans();
            try {
                if (!empty($data['cate_id'])) {
                    $goods->where('id', 'in', $ids)->update(['cate_id' => $data['cate_id']]);
                }
                if (!empty($data['shcate_id'])) {
                    $goods->where('id', 'in', $ids)->update(['shcate_id' => $data['shcate_id']]);
                }
                // 提交事务
                Db::commit();
                datamsg(1, '批量修改成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(0, '批量修改失败');
            }
        }
        $shopId    = session('shopsh_id');
        $cateres   = Db::name('category')->field('id,cate_name,tjgd,pid')->order('sort asc')->select();
        $shcateres = Db::name('shop_cate')->where('shop_id',
            $shopId)->field('id,cate_name,pid')->order('sort asc')->select();
        $this->assign('cateres', recursive($cateres));
        $this->assign('shcateres', recursive($shcateres));

        return $this->fetch();
    }

    //修改上下架状态
    public function gaibian()
    {
        $shopId = session('shopsh_id');
        $id     = input('post.id');
        $name   = input('post.name');
        $value  = input('post.value');
        if ($name) {
            if (isset($value) && in_array($value, [0, 1])) {
                //查看商品是否通过审核
                $goods = Db::name('goods')->where('id', $id)->find();
                if ($goods['checked'] == 1) {
                    if ($name == 'status') {
                        $status = 2;
                        if ($value == 1) {
                            $status = 1;
                        }
                    } elseif ($name == 'fenxiao') {
                        $status = 2;
                        if ($value == 0) {
                            $status = 1;
                        }
                        if ($status == 2) {
                            //是否设置了分销比例
                            $re = Db::name('shops')->where('id', $shopId)->value('fenxiao_ratio');
                            if (empty($re)) {
                                return json(['code' => 0, 'msg' => lang('未设置分销比例')]);
                            }
                        }
                    }
                    $data[$name] = $status;

                    if ($name == 'status' && $status == 1){
                        GoodsService::canPublish($shopId, $id);
                    }

                    Db::name('goods_shop')->where(['goods_id' => $id, 'shop_id' => $shopId])->update($data);

                    if ($name == 'status') {
                        (new GoodsService())->setMinPriceShow($id);
                    }

                    $result = ['code' => 1, 'msg' => '更新成功'];
                } else {
                    $result = ['code' => 0, 'msg' => '商品未通过审核'];
                }
            } else {
                $result = ['code' => 0, 'msg' => '更新失败'];
            }
        } else {
            $result = ['code' => 0, 'msg' => '更新失败'];
        }
        $result['msg'] = lang($result['msg']);

        return json($result);
    }

    //送检
    public function send()
    {
        if (request()->isAjax()) {
            $shopId  = session('shopsh_id');
            $id      = input('post.goods_id');
            $ps_name = input('post.ps_name');
            $ps_num  = input('post.ps_num');
            $goods   = Db::name('goods')->where(['id' => $id, 'shop_id' => $shopId, 'checked' => 3])->find();
            if ($goods) {
                Db::name('goods')->where(['id' => $id, 'shop_id' => $shopId])->update([
                    'checked' => 4,
                    'ps_name' => $ps_name,
                    'ps_num'  => $ps_num,
                ]);

                return json(['status' => 1, 'mess' => '成功']);
            } else {
                return json(['status' => 0, 'mess' => '信息错误']);
            }
        } else {
            //物流公司
            $logistics = Db::name('logistics')->order('sort', 'asc')->select();
            $goods_id  = input('id');
            $this->assign('logistics', $logistics);
            $this->assign('goods_id', $goods_id);

            return $this->fetch();
        }

    }

    //设置默认商品属性
    public function progaibian()
    {
        $shopId   = session('shopsh_id');
        $id       = input('post.id');
        $name     = input('post.name');
        $value    = input('post.value');
        $goods_id = input('post.goods_id');
        $goods    = Db::name('goods')->where('id', $goods_id)->where('shop_id', $shopId)->where('is_recycle',
            0)->field('id')->find();
        if ($goods) {
            $products = Db::name('product')->where('id', $id)->where('goods_id', $goods_id)->find();
            if ($products) {
                if ($value == 1) {
                    // 启动事务
                    Db::startTrans();
                    try {
                        Db::name('product')->where('goods_id', $goods_id)->where('def', 1)->update(['def' => 0]);
                        Db::name('product')->where('id', $id)->where('goods_id', $goods_id)->update(['def' => 1]);
                        // 提交事务
                        Db::commit();
                        $result = 1;
                    } catch (\Exception $e) {
                        // 回滚事务
                        Db::rollback();
                        $result = 0;
                    }
                } elseif ($value == 0) {
                    $count = Db::name('product')->where('id', $id)->where('goods_id', $goods_id)->update(['def' => 0]);
                    if ($count > 0) {
                        $result = 1;
                    } else {
                        $result = 0;
                    }
                }
            } else {
                $result = 0;
            }
        } else {
            $result = 0;
        }

        return json($result);
    }

    public function deleteone()
    {
        $shopId = session('shopsh_id');

        if (input('post.ypic_id') && input('post.goods_id')) {
            $goods = Db::name('goods')->where('id', input('post.goods_id'))->where('shop_id',
                $shopId)->where('is_recycle', 0)->field('id')->find();
            if ($goods) {
                $pics = Db::name('goods_pic')->where('id', input('post.ypic_id'))->where('goods_id',
                    input('post.goods_id'))->field('id,img_url')->find();
                if ($pics) {
                    $count = Db::name('goods_pic')->delete(input('post.ypic_id'));
                    if ($count > 0) {
                        if (!empty($pics['img_url']) && file_exists('./'.$pics['img_url'])) {
                            @unlink('./'.$pics['img_url']);
                        }
                        $value = 1;
                    } else {
                        $value = 0;
                    }
                } else {
                    $value = 0;
                }
            } else {
                $value = 0;
            }
        } else {
            $value = 0;
        }

        return json($value);
    }

    public function add()
    {
        $shopId       = session('shopsh_id');
        $shopAdminId  = session('shopadmin_id');
        $apply_config = Db::name('apply_config')->where(['id' => 2, 'status' => 1])->find();
        $shopAdmin    = Db::name('shop_admin')->where('id', $shopAdminId)->find();
        //判断商家是否缴纳自营保证金
        if ($shopAdmin['zy_pay'] != 2) {
            if ($apply_config && $apply_config['amount'] > 0) {
                return $this->fetch('power');
            }
        }
//        $shop = Db::name('shops')->where('id',$shopId)->find();
//        if ($shop['is_self'] == 0){
//            return $this->fetch('power');
//        }

        $cateidres   = Db::name('manage_cate')->where('shop_id', $shopId)->where('checked',
            1)->field('cate_id')->select();
        $categoryres = Db::name('category')->field('id,cate_name,pid')->where(['is_show'=>1])->order('sort asc')->select();
        $catearr     = [];
        $fenlei      = [];
        foreach ($cateidres as $val2) {
            $fenlei   = get_all_child($categoryres, $val2['cate_id']);
            $fenlei[] = $val2['cate_id'];
            $catearr  = array_merge($catearr, $fenlei);
        }
        $catearr = array_unique($catearr);
        $catearr = implode(',', $catearr);
        $lang_id = $this->getLangId();
        $categoryService = new CategoryService();
        $cateres = $categoryService->getInAtLang($catearr, $lang_id);

        $shcateres = Db::name('shop_cate')->where('shop_id',
            $shopId)->field('id,cate_name,pid')->order('sort asc')->select();

        //获取商家可用的分类  品牌
        $cateresids   = array_column($cateres, 'id');
        $shcateresIds = array_column($shcateres, 'id');
        if ($cateresids && $shcateresIds) {
            $newids = array_unique(array_merge($cateresids, $shcateresIds));
        } elseif ($cateresids) {
            $newids = $cateresids;
        } else {
            $newids = $shcateresIds;
        }

        //获取系统可用的品牌
        $brandresDb       = Db::name("brand")->where("is_show", 1)->select();
        $brandresKeyValue = [];
        foreach ($brandresDb as $key => $value) {
            $brandresKeyValue[$value['id']] = ",{$value['cate_id_list']},"; //拼接两个逗号，防止在匹配的时候匹配到 12, 12223这样的
        }

        $brandresids = [];
        foreach ($newids as $key => $value) {
            foreach ($brandresKeyValue as $key1 => $value1) {
                if (strpos($value1, ",{$value},") !== false) {
                    $brandresids[] = $key1;
                }
            }
        }
        $brandresids = $brandresids ? array_unique($brandresids) : [-1];
        $brandres    = Db::name("brand")->field("id,brand_name")->whereIn("id", $brandresids)->where("is_show",
            1)->select();


        $levres       = Db::name('member_level')->field('id,level_name')->order('id asc')->select();
        $dispatchData = Db::name('dispatch')->where('shop_id', $shopId)->order('sort DESC,id DESC')->select();
        $areas        = get_areas();
        $langs        = Db::name('lang')->alias('a')
            ->join('country b', 'a.id=b.lang_id')
            ->where(['b.checked' => 1])
            ->field('a.*')
            ->order('b.id asc')
            ->select();

        $icon = Db::name('goods_icon')->where('status', 1)->select();

        if (input('cate_id')) {
            $this->assign('cate_id', input('cate_id'));
        }
        $client = session('client');
        $this->assign('client', $client);
        $this->assign("brandres", $brandres);
        $this->assign('cateres', recursive($cateres));
        $this->assign('langs', $langs);
        $this->assign('icon', $icon);
        $this->assign('shcateres', recursive($shcateres));
        $this->assign('levres', $levres);
        $this->assign('dispatchData', $dispatchData);
        $this->assign('areas', $areas);

        return $this->fetch('post');
    }

    public function getshuxingLst()
    {
        if (request()->isPost()) {
            $shopId = session('shopsh_id');
            if (input('post.typeid') && input('post.cate_id')) {
                $typeId  = input('post.typeid');
                $cate_id = input('post.cate_id');

                $cates = Db::name('category')->where('id', $cate_id)->field('id,pid')->find();
                if ($cates) {
                    $cateidres = Db::name('manage_cate')->where('shop_id', $shopId)->where('checked',
                        1)->field('cate_id')->select();
                    $catearr   = [];
                    foreach ($cateidres as $v) {
                        $catearr[] = $v['cate_id'];
                    }

                    if ($cates['pid'] == 0) {
                        $cid = $cate_id;
                    } else {
                        $categoryres = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                        $cateIds     = [];
                        $cateIds     = get_all_parent($categoryres, $cate_id);
                        $cid         = end($cateIds);
                    }

                    if (in_array($cid, $catearr)) {
                        $gdtypes = Db::name('type')->where('id', $typeId)->find();
                        if ($gdtypes && $typeId == $cates['type_id']) {
                            $attrres = Db::name('attr')->where('type_id', $typeId)->order('sort asc')->select();
                        } else {
                            $attrres = '';
                        }
                    } else {
                        $attrres = '';
                    }
                } else {
                    $attrres = '';
                }
            } else {
                $attrres = '';
            }

            return json($attrres);
        }
    }

    public function getAttrLst()
    {
        if (input('post.type_id') && input('post.id')) {
            if (input('post.cate_id')) {
                $shopId  = session('shopsh_id');
                $type_id = input('post.type_id');
                $id      = input('post.id');
                $cate_id = input('post.cate_id');

                $cates = Db::name('category')->where('id', $cate_id)->field('id,pid')->find();

                if ($cates) {
                    $cateidres = Db::name('manage_cate')->where('shop_id', $shopId)->where('checked',
                        1)->field('cate_id')->select();
                    $catearr   = [];
                    foreach ($cateidres as $v) {
                        $catearr[] = $v['cate_id'];
                    }

                    if ($cates['pid'] == 0) {
                        $cid = $cate_id;
                    } else {
                        $categoryres = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                        $cateIds     = [];
                        $cateIds     = get_all_parent($categoryres, $cate_id);
                        $cid         = end($cateIds);
                    }

                    if (in_array($cid, $catearr)) {
                        $gdtypes = Db::name('type')->where('id', $type_id)->find();
                        if ($gdtypes && $type_id == $cates['type_id']) {
                            $goods = Db::name('goods')->where('id', $id)->where('shop_id', $shopId)->where('is_recycle',
                                0)->field('id')->find();
                            if ($goods) {
                                $attrres = Db::name('attr')->where('type_id', $type_id)->order('sort asc')->select();
                                $arr     = Db::name('goods_attr')->where('goods_id', $id)->select();
                                $gares   = [];
                                if ($arr) {
                                    foreach ($arr as $k => $v) {
                                        $gares[$v['attr_id']][] = $v;
                                    }
                                }
                                $value = ['attrres' => $attrres, 'gares' => $gares];
                            } else {
                                $value = '';
                            }
                        } else {
                            $value = '';
                        }
                    } else {
                        $value = '';
                    }
                } else {
                    $value = '';
                }
            } else {
                $value = '';
            }
        } else {
            $value = '';
        }

        return json($value);
    }

    public function edit()
    {
        if (input('id')) {
            $shopId  = session('shopsh_id');
            $adminId = session('admin_id');
            $client  = session('client');
            $goodss  = Db::name('goods')->where('id', input('id'))->where('shop_id', $shopId)->where('is_recycle',
                0)->find();
            if ($goodss) {
                $goodss['purchase_price'] = db('goods')->where('id', $goodss['related_goods_id'])->value('shop_price');
                // 获取goods_shop表数据
                $goodsShop = Db::name('goods_shop')
                    ->where('goods_id', $goodss['id'])
                    ->where('shop_id', $shopId)
                    ->find();
                if ($goodsShop !== null) {
                    $goodss['fenxiao'] = $goodsShop['fenxiao'] ?? 1;
                    $goodss['free_delivery_opened'] = $goodsShop['free_delivery_opened'] ?? 0;
                    $goodss['free_delivery_threshold_price'] = $goodsShop['free_delivery_threshold_price'] ?? 0.00;
                } else {
                    $goodss['fenxiao']                       = 1;
                    $goodss['free_delivery_opened']            = 0;
                    $goodss['free_delivery_threshold_price'] = 0.00;
                }

                $goodss['fenxiao']        = Db::name('goods_shop')->where([
                    'goods_id' => $goodss['id'], 'shop_id' => $shopId,
                ])->value('fenxiao');
                $langs                    = Db::name('lang')->alias('a')
                    ->join('country b', 'a.id=b.lang_id')
                    ->where(['b.checked' => 1])
                    ->field('a.*')
                    ->order('b.id asc')
                    ->select();
                $goodsLangs               = Db::name('goods_lang')->alias('a')
                    ->join('lang b', 'b.id=a.lang_id')
                    ->join('country c', 'b.id=c.lang_id')
                    ->where(['c.checked' => 1, 'a.goods_id' => $goodss['id']])
                    ->order('c.id asc')
                    ->select();
                $cateidres                = Db::name('manage_cate')->where('shop_id', $shopId)->where('checked',
                    1)->field('cate_id')->select();
                $categoryres              = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                $catearr                  = [];
                $fenlei                   = [];
                foreach ($cateidres as $val2) {
                    $fenlei   = get_all_child($categoryres, $val2['cate_id']);
                    $fenlei[] = $val2['cate_id'];
                    $catearr  = array_merge($catearr, $fenlei);
                }
                $catearr = array_unique($catearr);
                $catearr = implode(',', $catearr);
//                $cateres = Db::name('category')->where('id', 'in',
//                    $catearr)->field('id,cate_name,tjgd,pid')->order('sort asc')->select();
                $lang_id = $this->getLangId();
                $categoryService = new CategoryService();
                $cateres = $categoryService->getInAtLang($catearr, $lang_id);

                $shcateres = Db::name('shop_cate')->where('shop_id',
                    $shopId)->field('id,cate_name,pid')->order('sort asc')->select();
                $brandres  = Db::name('brand')->where('find_in_set('.$goodss['cate_id'].',cate_id_list)')->field('id,brand_name')->select();
                $levres    = Db::name('member_level')->field('id,level_name')->order('id asc')->select();
                $params    = Db::name('goods_param')->where('goods_id', input('id'))->order('sort ASC')->select();

                $goodpicres = Db::name('goods_pic')->where('goods_id', input('id'))->order('sort asc')->select();
                $mpres      = Db::name('member_price')->where('goods_id', input('id'))->select();


                $specs    = [];
                $allspecs = Db::name('goods_spec')->where('goods_id', input('id'))->order('sort ASC')->select();

                foreach ($allspecs as &$s) {
                    $s['items'] = Db::name('goods_spec_item')->where('spec_id', $s['id'])->select();

                }

                unset($s);

                $html    = '';
                $options = Db::name('goods_option')->where('goods_id', input('id'))->order('id asc')->select();

                if (0 < count($options)) {
                    $specitemids = explode('_', $options[0]['specs']);

                    foreach ($specitemids as $itemid) {
                        foreach ($allspecs as $ss) {
                            $items = $ss['items'];

                            foreach ($items as $it) {
                                if ($it['id'] == $itemid) {

                                    $specs[] = $ss;
                                    break;
                                }
                            }
                        }
                    }

                    $html     = '';
                    $html     .= '<table class="table table-bordered table-condensed">';
                    $html     .= '<thead>';
                    $html     .= '<tr class="active">';
                    $len      = count($specs);
                    $newlen   = 1;
                    $h        = [];
                    $rowspans = [];
                    $i        = 0;

                    while ($i < $len) {
                        $html    .= '<th>'.$specs[$i]['title'].'</th>';
                        $itemlen = count($specs[$i]['items']);

                        if ($itemlen <= 0) {
                            $itemlen = 1;
                        }

                        $newlen *= $itemlen;
                        $h      = [];
                        $j      = 0;

                        while ($j < $newlen) {
                            $h[$i][$j] = [];
                            ++$j;
                        }

                        $l            = count($specs[$i]['items']);
                        $rowspans[$i] = 1;
                        $j            = $i + 1;

                        while ($j < $len) {
                            $rowspans[$i] *= count($specs[$j]['items']);
                            ++$j;
                        }

                        ++$i;
                    }

                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">'.lang('库存').'</div><div class="input-group"><input type="text" class="form-control input-sm option_stock_all"  VALUE=""/><span class="input-group-addon" ><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置" onclick="setCol(\'option_stock\');"></a></span></div></div></th>';

                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">'.lang('市场价格').'</div><div class="input-group"><div class="input-group-addon">₫</div><input  format="currency" type="text" class="form-control  input-sm option_marketprice_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置" onclick="setCol(\'option_marketprice\');"></a></span></div></div></th>';
                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">'.lang('销售价格').'</div><div class="input-group"><div class="input-group-addon">₫</div><input  format="currency" type="text" class="form-control input-sm option_productprice_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置" onclick="setCol(\'option_productprice\');"></a></span></div></div></th>';
                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">'.lang('成本价格').'</div><div class="input-group"><div class="input-group-addon">₫</div><input  format="currency" type="text" class="form-control input-sm option_costprice_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置" onclick="setCol(\'option_costprice\');"></a></span></div></div></th>';
//                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">进货价格</div><div class="input-group"><input type="text" class="form-control input-sm option_productprice_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置"></a></span></div></div></th>';
                    if ($client != 'mobile') {
                        $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">SKU</div><div class="input-group"><input type="text" class="form-control input-sm option_sku_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置" onclick="setCol(\'option_sku\');"></a></span></div></div></th>';
//                        $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">条码</div><div class="input-group"><input type="text" class="form-control input-sm option_productsn_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置" onclick="setCol(\'option_productsn\');"></a></span></div></div></th>';
                        $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">'.lang('重量').'（kg）</div><div class="input-group"><input type="text" class="form-control input-sm option_weight_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="批量设置" onclick="setCol(\'option_weight\');"></a></span></div></div></th>';
                    }


                    $html .= '</tr></thead>';
                    $m    = 0;

                    while ($m < $len) {
                        $k   = 0;
                        $kid = 0;
                        $n   = 0;
                        $j   = 0;

                        while ($j < $newlen) {
                            $rowspan = $rowspans[$m];

                            if (($j % $rowspan) == 0) {
                                $h[$m][$j] = [
                                    'html' => '<td class=\'full\' rowspan=\''.$rowspan.'\'>'.htmlspecialchars($specs[$m]['items'][$kid]['title']).'</td>',
                                    'id'   => $specs[$m]['items'][$kid]['id'],
                                ];
                            } else {
                                $h[$m][$j] = ['html' => '', 'id' => htmlspecialchars($specs[$m]['items'][$kid]['id'])];
                            }

                            ++$n;

                            if ($n == $rowspan) {
                                ++$kid;

                                if ((count($specs[$m]['items']) - 1) < $kid) {
                                    $kid = 0;
                                }

                                $n = 0;
                            }

                            ++$j;
                        }

                        ++$m;
                    }

                    $hh = '';
                    $i  = 0;

                    while ($i < $newlen) {
                        $hh  .= '<tr>';
                        $ids = [];
                        $j   = 0;

                        while ($j < $len) {
                            $hh    .= $h[$j][$i]['html'];
                            $ids[] = $h[$j][$i]['id'];
                            ++$j;
                        }

                        $ids = implode('_', $ids);
                        $val = [
                            'id'        => '', 'title' => '', 'stock' => '', 'productprice' => '', 'marketprice' => '',
                            'costprice' => '', 'sku' => '', 'virtual' => '','weight' => '',
                        ];

                        foreach ($options as $o) {
                            $relatedGoodsId = db('goods')->where('id', $o['goods_id'])->value('related_goods_id');
                            $goodsOption    = db('goods_option')->where([
                                'goods_id' => $relatedGoodsId, 'title' => $o['title'],
                            ])->find();
                            if ($goodsOption['is_seckill'] == 1) {
                                $purchasePrice = $goodsOption['seckill_price'];
                            } elseif ($goodsOption['assemble_price'] == 1) {
                                $purchasePrice = $goodsOption['assemble_price'];
                            } elseif ($goodsOption['is_integral'] == 1) {
                                $purchasePrice = $goodsOption['integral_price'];
                            } else {
                                $purchasePrice = $goodsOption['shop_price'];
                            }

                            if ($ids === $o['specs']) {
                                $val = [
                                    'id'             => $o['id'], 'title' => $o['title'], 'stock' => $o['stock'],
                                    'productprice'   => $o['shop_price'], 'marketprice' => $o['market_price'],
                                    'costprice'      => $o['cost_price'], 'sku' => $o['sku'],'weight' => $o['weight'],
                                    'purchase_price' => $purchasePrice,
                                ];
                                unset($temp);
                                break;
                            }
                        }

                        $hh .= '<td>';
                        $hh .= '<input data-name="option_stock_'.htmlspecialchars($ids).'"  type="text" class="form-control option_stock option_stock_'.htmlspecialchars($ids).'" value="'.htmlspecialchars($val['stock']).'"/>';
                        $hh .= '</td>';
                        $hh .= '<input data-name="option_id_'.htmlspecialchars($ids).'"  type="hidden" class="form-control option_id option_id_'.htmlspecialchars($ids).'" value="'.htmlspecialchars($val['id']).'"/>';
                        $hh .= '<input data-name="option_ids"  type="hidden" class="form-control option_ids option_ids_'.htmlspecialchars($ids).'" value="'.htmlspecialchars($ids).'"/>';
                        $hh .= '<input data-name="option_title_'.htmlspecialchars($ids).'"  type="hidden" class="form-control option_title option_title_'.htmlspecialchars($ids).'" value="'.htmlspecialchars($val['title']).'"/>';
                        $hh .= '<td><div class="input-group"><div class="input-group-addon">₫</div><input data-name="option_marketprice_'.htmlspecialchars($ids).'" type="text" class="form-control option_marketprice option_marketprice_'.htmlspecialchars($ids).'" value="'.htmlspecialchars($val['marketprice']).'"/></div></td>';
                        $hh .= '<td><div class="input-group"><div class="input-group-addon">₫</div><input data-name="option_productprice_'.htmlspecialchars($ids).'" type="text" class="form-control option_productprice option_productprice_'.htmlspecialchars($ids).'" " value="'.htmlspecialchars($val['productprice']).'"/></div></td>';
                        $hh .= '<td><div class="input-group"><div class="input-group-addon">₫</div><input data-name="option_costprice_'.htmlspecialchars($ids).'" type="text" class="form-control option_costprice option_costprice_'.htmlspecialchars($ids).'" " value="'.htmlspecialchars($val['costprice']).'"/></div></td>';
//                        $hh .= '<td><input  disabled="disabled" type="text" class="form-control" value="' . $val['purchase_price'] . '"/></td>';
                        if ($client != 'mobile') {
                            $hh .= '<td><input data-name="option_sku_'.htmlspecialchars($ids).'" type="text" class="form-control option_sku option_sku_'.htmlspecialchars($ids).'" " value="'.htmlspecialchars($val['sku']).'"/></td>';
//                            $hh .= '<td><input data-name="option_productsn_' . $ids . '" type="text" class="form-control option_productsn option_productsn_' . $ids . '" " value="' . $val['productsn'] . '"/></td>';
                            $hh .= '<td><input data-name="option_weight_' . htmlspecialchars($ids) . '" type="text" class="form-control option_weight option_weight_' . htmlspecialchars($ids) . '" " value="' . htmlspecialchars($val['weight']) . '"/></td>';
                        }
                        $hh .= '</tr>';

                        ++$i;
                    }

                    $html .= $hh;
                    $html .= '</table>';

                }

                $dispatchData = Db::name('dispatch')->where('shop_id', $shopId)->order('sort DESC,id DESC')->select();
                $areas        = get_areas();
                $this->assign('dispatchData', $dispatchData);
                $this->assign('areas', $areas);
                $this->assign('html', $html);
                $this->assign('allspecs', $allspecs);


                if (input('s')) {
                    $this->assign('search', input('s'));
                }

                $this->assign('pnum', input('page'));
                $this->assign('filter', input('filter'));

                if (input('cate_id')) {
                    $this->assign('cate_id', input('cate_id'));
                }

                $GoodsService = new GoodsService();
                $goodss['goods_id'] = $goodss['id'];
                $goodss = $GoodsService->showPrice($goodss);
                if ($goodss['hasoption'] == 1) {
                    $goodss['market_price'] = "";
                    $goodss['shop_price'] = "";
                    $goodss['cost_price'] = "";
                    $goodss['weight'] = "";
                }

                $icon       = Db::name('goods_icon')->where('status', 1)->select();
                $goods_icon = Db::name('goods_shop')->where(['shop_id' => $shopId, 'goods_id' => input('id')])->find();

                $this->assign('client', $client);
                $this->assign('langs', $langs);
                $this->assign('goodsLangs', $goodsLangs);
                $this->assign('cateres', recursive($cateres));
                $this->assign('shcateres', recursive($shcateres));
                $this->assign('brandres', $brandres);
                $this->assign('levres', $levres);
                $this->assign('icon', $icon);
                $this->assign('goods_icon', $goods_icon);
                $this->assign('params', $params);
                $this->assign('goodpicres', $goodpicres);
                $this->assign('mpres', $mpres);

                $this->assign('goodss', $goodss);
                $this->assign('item', $goodss);

                return $this->fetch('post');
            } else {
                $this->error('找不到相关信息');
            }
        } else {
            $this->error('缺少参数');
        }
    }

    //根据分类获取品牌和类型
    public function getbrandtype()
    {
        if (request()->isPost()) {
            $shopId  = session('shopsh_id');
            $cate_id = input('post.cate_id');

            if ($cate_id) {
                $cates = Db::name('category')->where('id', $cate_id)->field('id,pid')->find();
                if ($cates) {
                    $cateidres = Db::name('manage_cate')->where('shop_id', $shopId)->where('checked',
                        1)->field('cate_id')->select();
                    $catearr   = [];
                    foreach ($cateidres as $v) {
                        $catearr[] = $v['cate_id'];
                    }

                    if ($cates['pid'] == 0) {
                        $cid = $cate_id;
                    } else {
                        $categoryres = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();
                        $cateIds     = [];
                        $cateIds     = get_all_parent($categoryres, $cate_id);
                        $cid         = end($cateIds);
                    }

                    if (in_array($cid, $catearr)) {
                        $brandres = Db::name('brand')->where('find_in_set('.$cate_id.',cate_id_list)')->field('id,brand_name')->select();
                        $types    = Db::name('type')->where('id', $cates['type_id'])->field('id,type_name')->find();
                    } else {
                        $brandres = '';
                        $types    = '';
                    }
                } else {
                    $brandres = '';
                    $types    = '';
                }
            } else {
                $brandres = '';
                $types    = '';
            }
            if (empty($brandres) && empty($types)) {
                $value = [];
            } else {
                $value = ['brandres' => $brandres, 'types' => $types];
            }

            return json($value);
        }
    }

    //商品单选属性库存列表
    public function product()
    {
        if (request()->isPost()) {
            $data   = input('post.');
            $shopId = session('shopsh_id');
            if (!empty($data['goods_number']) && !empty($data['goods_id'])) {
                $goods_number = $data['goods_number'];
                $goods_id     = $data['goods_id'];
                $goodsinfo    = Db::name('goods')->where('id', $goods_id)->where('shop_id',
                    $shopId)->where('is_recycle', 0)->find();
                if ($goodsinfo) {
                    if (!empty($data['product_id'])) {
                        $product_id = $data['product_id'];
                    }

                    if (!empty($data['goods_attr'])) {
                        $goods_attr = $data['goods_attr'];
                        $zyzarr     = [];
                        foreach ($goods_number as $yk => $yv) {
                            if (isset($yv) && preg_match("/^[0-9]+$/", $yv)) {
                                $yzarr = [];
                                foreach ($goods_attr as $key => $val) {
                                    if (empty($val[$yk])) {
                                        $value = ['status' => 0, 'mess' => '有商品属性为空，保存失败'];

                                        return json($value);
                                    } else {
                                        $yzshuxings = Db::name('goods_attr')->alias('a')->field('a.id')->join('sp_attr b',
                                            'a.attr_id = b.id', 'INNER')->where('a.id', $val[$yk])->where('a.goods_id',
                                            $goods_id)->where('b.attr_type', 1)->find();
                                        if ($yzshuxings) {
                                            $yzarr[] = $val[$yk];
                                        } else {
                                            $value = ['status' => 0, 'mess' => '有商品属性参数错误，保存失败'];

                                            return json($value);
                                        }
                                    }
                                }
                                if (!empty($yzarr)) {
                                    $yzarr    = implode(',', $yzarr);
                                    $zyzarr[] = $yzarr;
                                }
                            } else {
                                $value = ['status' => 0, 'mess' => '有库存为空或不为数字，保存失败'];

                                return json($value);
                            }
                        }

                        if (count($zyzarr) != count(array_unique($zyzarr))) {
                            $value = ['status' => 0, 'mess' => '存在相同的商品属性组合库存，保存失败'];

                            return json($value);
                        }

                        foreach ($goods_number as $k => $v) {
                            if (empty($v) || !preg_match("/^[0-9]+$/", $v)) {
                                $v = 0;
                            }

                            $goodsAttr = [];
                            foreach ($goods_attr as $key => $val) {
                                if (empty($val[$k])) {
                                    continue 2;
                                }
                                $goodshuxings = Db::name('goods_attr')->alias('a')->field('a.id')->join('sp_attr b',
                                    'a.attr_id = b.id', 'INNER')->where('a.id', $val[$k])->where('a.goods_id',
                                    $goods_id)->where('b.attr_type', 1)->find();
                                if ($goodshuxings) {
                                    $goodsAttr[] = $val[$k];
                                } else {
                                    continue 2;
                                }
                            }
                            if (!empty($goodsAttr)) {
                                $goodsAttr = implode(',', $goodsAttr);
                                // 启动事务
                                Db::startTrans();
                                try {
                                    if (!empty($product_id[$k])) {
                                        $product1 = Db::name('product')->where('id', $product_id[$k])->where('goods_id',
                                            $goods_id)->find();
                                        $product2 = Db::name('product')->where('id', 'neq',
                                            $product_id[$k])->where('goods_attr', $goodsAttr)->where('goods_id',
                                            $goods_id)->find();
                                        if ($product1 && !$product2) {
                                            Db::name('product')->where('id', $product_id[$k])->where('goods_id',
                                                $goods_id)->update(['goods_attr' => $goodsAttr, 'goods_number' => $v]);
                                        }
                                    } else {
                                        $products = Db::name('product')->where('goods_attr',
                                            $goodsAttr)->where('goods_id', $goods_id)->find();
                                        if (!$products) {
                                            $kc_id = Db::name('product')->insertGetId([
                                                'goods_attr' => $goodsAttr, 'goods_number' => $v,
                                                'goods_id'   => $goods_id, 'shop_id' => $shopId,
                                            ]);
                                        }
                                    }
                                    // 提交事务
                                    Db::commit();
                                    $value = ['status' => 1, 'mess' => '保存成功'];
                                } catch (\Exception $e) {
                                    // 回滚事务
                                    Db::rollback();
                                    $value = ['status' => 0, 'mess' => '保存失败'];
                                }
                            }
                        }
                    } else {
                        foreach ($goods_number as $k => $v) {
                            if (empty($v) || !preg_match("/^[0-9]+$/", $v)) {
                                $v = 0;
                            }

                            // 启动事务
                            Db::startTrans();
                            try {
                                if (!empty($product_id[$k])) {
                                    $products = Db::name('product')->where('id', $product_id[$k])->where('goods_id',
                                        $goods_id)->find();
                                    if ($products) {
                                        Db::name('product')->where('id', $product_id[$k])->where('goods_id',
                                            $goods_id)->update(['goods_number' => $v]);
                                    }
                                } else {
                                    $products = Db::name('product')->where('goods_id', $goods_id)->find();
                                    if (!$products) {
                                        $kc_id = Db::name('product')->insertGetId([
                                            'goods_attr' => '', 'goods_number' => $v, 'goods_id' => $goods_id,
                                            'shop_id'    => $shopId,
                                        ]);
                                    }
                                }
                                // 提交事务
                                Db::commit();
                                $value = ['status' => 1, 'mess' => '保存成功'];
                            } catch (\Exception $e) {
                                // 回滚事务
                                Db::rollback();
                                $value = ['status' => 0, 'mess' => '保存失败'];
                            }
                        }
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '找不到相关商品信息，保存失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '保存失败'];
            }

            return json($value);
        } else {
            $id        = input('id');
            $shopId    = session('shopsh_id');
            $goodsinfo = Db::name('goods')->where('id', input('id'))->where('shop_id', $shopId)->where('is_recycle',
                0)->find();
            if ($goodsinfo) {
                $_radioAttrRes = Db::name('goods_attr')->alias('a')->field('a.id,a.attr_id,a.attr_value,b.attr_name,b.attr_type')->join('sp_attr b',
                    'a.attr_id = b.id', 'INNER')->where('a.goods_id', $id)->where('b.attr_type', 1)->select();

                $radioAttrRes = [];
                if ($_radioAttrRes) {
                    foreach ($_radioAttrRes as $v) {
                        $radioAttrRes[$v['attr_id']][] = $v;
                    }
                }

                $goods_name = Db::name('goods')->where('id', input('id'))->value('goods_name');
                $prores     = Db::name('product')->where('goods_id', input('id'))->select();
                if (input('pnum')) {
                    $this->assign('pnum', input('pnum'));
                }
                $this->assign('prores', $prores);
                $this->assign('goods_name', $goods_name);
                $this->assign('goods_id', input('id'));
                $this->assign('radioAttrRes', $radioAttrRes);

                return $this->fetch();
            } else {
                $this->error('找不到相关信息');
            }
        }
    }


    //删除商品属性
    public function deletega()
    {
        if (request()->isPost()) {
            if (input('post.id') && input('post.goods_id')) {
                $shopId    = session('shopsh_id');
                $id        = input('post.id');
                $goods_id  = input('post.goods_id');
                $goodsinfo = Db::name('goods')->where('id', $goods_id)->where('shop_id', $shopId)->where('is_recycle',
                    0)->field('id')->find();
                if ($goodsinfo) {
                    //活动信息
                    $huodong   = 0;
                    $activitys = Db::name('seckill')->where('goods_id', $goods_id)->where('checked', 'neq',
                        2)->where('is_show', 1)->where('end_time', 'gt',
                        time())->field('id,goods_attr,price')->order('price asc')->find();
                    if (!$activitys) {
                        $activitys = Db::name('group_buy')->where('goods_id', $goods_id)->where('checked', 'neq',
                            2)->where('is_show', 1)->where('end_time', 'gt',
                            time())->field('id,goods_attr,price')->order('price asc')->find();
                        if (!$activitys) {
                            $activitys = Db::name('assemble')->where('goods_id', $goods_id)->where('checked', 'neq',
                                2)->where('is_show', 1)->where('end_time', 'gt',
                                time())->field('id,goods_attr,price')->order('price asc')->find();
                            if ($activitys) {
                                $huodong = 3;
                            }
                        } else {
                            $huodong = 2;
                        }
                    } else {
                        $huodong = 1;
                    }

                    if ($huodong) {
                        switch ($huodong) {
                            case 1:
                                $value = ['status' => 0, 'mess' => '商品已参与秒杀活动，活动期间不允许删除商品规格属性'];
                                break;
                            case 2:
                                $value = ['status' => 0, 'mess' => '商品已参与团购活动，活动期间不允许删除商品规格属性'];
                                break;
                            case 3:
                                $value = ['status' => 0, 'mess' => '商品已参与拼团活动，活动期间不允许删除商品规格属性'];
                                break;
                        }

                        return json($value);
                    }

                    $pro = Db::name('product')->where('goods_id',
                        $goods_id)->where('find_in_set('.$id.',goods_attr)')->field('id')->limit(1)->find();
                    if ($pro) {
                        $value = ['status' => 0, 'mess' => '该商品库存中正在使用此商品属性，删除失败'];
                    } else {
                        // 启动事务
                        Db::startTrans();
                        try {
                            Db::name('goods_attr')->where('id', $id)->where('goods_id', $goods_id)->delete();
                            //更新商品属性集合
                            $goods_shuxing = Db::name('goods_attr')->where('goods_id',
                                $goods_id)->field('attr_id,attr_value')->select();
                            $shuxings      = '';
                            foreach ($goods_shuxing as $kcv => $gcv) {
                                if ($kcv == 0) {
                                    $shuxings = $gcv['attr_id'].':'.$gcv['attr_value'];
                                } else {
                                    $shuxings = $shuxings.','.$gcv['attr_id'].':'.$gcv['attr_value'];
                                }
                            }
                            Db::name('goods')->update(['id' => $goods_id, 'shuxings' => $shuxings]);
                            // 提交事务
                            Db::commit();
                            $value = ['status' => 1, 'mess' => '删除成功'];
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                            $value = ['status' => 0, 'mess' => '删除失败'];
                        }
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '商品信息有误，删除失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少参数，删除失败'];
            }

            return json($value);
        }
    }

    //删除库存信息
    public function delproduct()
    {
        if (request()->isPost()) {
            if (input('post.id') && input('post.goods_id')) {
                $shopId    = session('shopsh_id');
                $id        = input('post.id');
                $goods_id  = input('post.goods_id');
                $goodsinfo = Db::name('goods')->where('id', $goods_id)->where('shop_id', $shopId)->where('is_recycle',
                    0)->field('id')->find();
                if ($goodsinfo) {
                    $products = Db::name('product')->where('id', $id)->where('goods_id', $goods_id)->find();
                    if ($products) {
                        $count = Db::name('product')->where('id', $id)->where('goods_id', $goods_id)->delete();
                        if ($count > 0) {
                            $value = ['status' => 1, 'mess' => '删除成功'];
                        } else {
                            $value = ['status' => 0, 'mess' => '删除失败'];
                        }
                    } else {
                        $value = ['status' => 0, 'mess' => '删除失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '商品信息有误，删除失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '缺少参数，删除失败'];
            }

            return json($value);
        }
    }

    //放入回收站
    public function recycle()
    {
        $id     = input('id');
        $shopId = session('shopsh_id');
        if (!empty($id) && !is_array($id)) {
            $goods = Db::name('goods')->where('id', $id)->where('shop_id', $shopId)->where('is_recycle', 0)->find();
            if ($goods) {
                // 启动事务
                Db::startTrans();
                try {
                    Db::name('goods')->where('id', $id)->update(['is_recycle' => 1, 'onsale' => 0]);
                    $ymanages = Db::name('shop_management')->where('shop_id', $shopId)->where('cate_id',
                        $goods['cate_id'])->find();
                    if ($ymanages) {
                        $good_manages = Db::name('goods')->where('shop_id', $shopId)->where('cate_id',
                            $goods['cate_id'])->where('onsale', 1)->where('is_recycle', 0)->field('id')->find();
                        if (!$good_manages) {
                            Db::name('shop_management')->where('id', $ymanages['id'])->delete();
                        }
                    }

                    $yrbrands = Db::name('shop_managebrand')->where('shop_id', $shopId)->where('brand_id',
                        $goods['brand_id'])->find();
                    if ($yrbrands) {
                        $good_brands = Db::name('goods')->where('shop_id', $shopId)->where('brand_id',
                            $goods['brand_id'])->where('onsale', 1)->where('is_recycle', 0)->field('id')->find();
                        if (!$good_brands) {
                            Db::name('shop_managebrand')->where('id', $yrbrands['id'])->delete();
                        }
                    }

                    Db::name('shops')->where('id', $shopId)->setDec('goods_num', 1);
                    (new GoodsService())->setMinPriceShow($id);
                    // 提交事务
                    Db::commit();



                    $value = ['status' => 1, 'mess' => '加入回收站成功'];
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    $value = ['status' => 0, 'mess' => '加入回收站失败'];
                }
            } else {
                $value = ['status' => 0, 'mess' => '找不到相关信息'];
            }
        } else {
            $value = ['status' => 0, 'mess' => '未选中任何数据'];
        }

        return json($value);
    }

    //取出回收站商品
    public function recovery()
    {
        $id     = input('id');
        $shopId = session('shopsh_id');
        if (empty($id) && is_array($id)) {
            return json(['status' => 0, 'mess' => '未选中任何数据']);
        }
        $goods = Db::name('goods')->where('id', $id)->where('shop_id', $shopId)->where('is_recycle', 1)->where('onsale',
            0)->find();
        if (!$goods) {
            return json(['status' => 0, 'mess' => '找不到相关信息']);
        }
//        if($goods['checked'] != 1){
//            return json(['status'=>0,'mess'=>'违规商品不可恢复']);
//        }
        // 启动事务
        Db::startTrans();
        try {
            Db::name('goods')->where('id', 'in', $id)->update(['is_recycle' => 0]);

            $ymanages = Db::name('shop_management')->where('shop_id', $shopId)->where('cate_id',
                $goods['cate_id'])->find();
            if (!$ymanages) {
                Db::name('shop_management')->insert(['shop_id' => $shopId, 'cate_id' => $goods['cate_id']]);
            }

//            $yrbrands = Db::name('shop_managebrand')->where('shop_id',$shopId)->where('brand_id',$goods['brand_id'])->find();
//            if(!$yrbrands){
//                Db::name('shop_managebrand')->insert(array('shop_id'=>$shopId,'brand_id'=>$goods['brand_id']));
//            }

            Db::name('shops')->where('id', $shopId)->setInc('goods_num', 1);

            (new GoodsService())->setMinPriceShow($id);

            // 提交事务
            Db::commit();

            return json(['status' => 1, 'mess' => '恢复商品成功']);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();

            return json(['status' => 0, 'mess' => '恢复商品失败']);
        }
    }

    //删除商品
    public function delete()
    {
        if (input('post.id')) {
            $id = array_filter(explode(',', input('post.id')));
        } else {
            $id = input('id');
        }

        $shopId = session('shopsh_id');

        if (!empty($id)) {
            if (!is_array($id)) {
                $goods = Db::name('goods')->where('id', $id)->where('shop_id', $shopId)->where('is_recycle',
                    1)->where('onsale', 0)->find();
                if ($goods) {
                    $good_picres = Db::name('goods_pic')->where('goods_id', $id)->field('id,img_url')->select();
                    $attr_picres = Db::name('goods_attr')->where('goods_id', $id)->field('id,attr_pic')->select();

                    // 启动事务
                    Db::startTrans();
                    try {
                        Db::name('goods')->where('id', $id)->delete();
                        Db::name('goods_attr')->where('goods_id', $id)->delete();
                        Db::name('product')->where('goods_id', $id)->delete();
                        Db::name('cart')->where('goods_id', $id)->where('shop_id', $shopId)->delete();
                        if ($goods['thumb_url'] && file_exists('./'.$goods['thumb_url'])) {
                            @unlink('./'.$goods['thumb_url']);
                        }

                        if ($good_picres) {
                            foreach ($good_picres as $v) {
                                if ($v['img_url'] && file_exists('./'.$v['img_url'])) {
                                    @unlink('./'.$v['img_url']);
                                }
                            }
                        }

                        if ($attr_picres) {
                            foreach ($attr_picres as $val) {
                                if ($val['attr_pic'] && file_exists('./'.$val['attr_pic'])) {
                                    @unlink('./'.$val['attr_pic']);
                                }
                            }
                        }

                        // 提交事务
                        Db::commit();
                        ys_admin_logs('删除商品成功', 'goods', $id);
                        $value = ['status' => 1, 'mess' => '删除商品成功'];
                    } catch (\Exception $e) {
                        // 回滚事务
                        Db::rollback();
                        $value = ['status' => 0, 'mess' => '删除商品失败'];
                    }
                } else {
                    $value = ['status' => 0, 'mess' => '找不到相关信息'];
                }
            } else {
                $idarr = $id;
                foreach ($idarr as $vd) {
                    $goods = Db::name('goods')->where('id', $vd)->where('shop_id', $shopId)->where('is_recycle',
                        1)->where('onsale', 0)->find();
                    if ($goods) {
                        $good_picres = Db::name('goods_pic')->where('goods_id', $vd)->field('id,img_url')->select();
                        $attr_picres = Db::name('goods_attr')->where('goods_id', $vd)->field('id,attr_pic')->select();

                        // 启动事务
                        Db::startTrans();
                        try {
                            Db::name('goods')->where('id', $vd)->delete();
                            Db::name('goods_attr')->where('goods_id', $vd)->delete();
                            Db::name('product')->where('goods_id', $vd)->delete();

                            if ($goods['thumb_url'] && file_exists('./'.$goods['thumb_url'])) {
                                @unlink('./'.$goods['thumb_url']);
                            }

                            if ($good_picres) {
                                foreach ($good_picres as $v) {
                                    if ($v['img_url'] && file_exists('./'.$v['img_url'])) {
                                        @unlink('./'.$v['img_url']);
                                    }
                                }
                            }

                            if ($attr_picres) {
                                foreach ($attr_picres as $val) {
                                    if ($val['attr_pic'] && file_exists('./'.$val['attr_pic'])) {
                                        @unlink('./'.$val['attr_pic']);
                                    }
                                }
                            }

                            // 提交事务
                            Db::commit();
                            ys_admin_logs('删除商品成功', 'goods', $vd);
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                        }
                    }
                }
                $value = ['status' => 1, 'mess' => '删除商品成功'];
            }
        } else {
            $value = ['status' => 0, 'mess' => '未选中任何数据'];
        }

        return json($value);
    }


    //搜索商品

    /**
     * @Description 已弃用，请使用 lst
     * @return mixed
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function search()
    {
        $shopId = session('shopsh_id');

        if (input('post.keyword') != '') {
            cookie('shopgoods_name', input('post.keyword'), 3600);
        } else {
            cookie('shopgoods_name', null);
        }

        if (input('post.cate_id') != '') {
            cookie('shopgoods_cate_id', input('post.cate_id'), 3600);
        }

        if (input('post.attr') != '') {
            cookie('shopgoods_attr', input('post.attr'), 3600);
        }

        if (input('post.onsale') != '') {
            cookie('shopgoods_onsale', input('post.onsale'), 3600);
        }


        $cateres = Db::name('shop_cate')->where('shop_id',
            $shopId)->field('id,cate_name,pid')->order('sort asc')->select();

        $where                 = [];
        $where['a.shop_id']    = $shopId;
        $where['a.is_recycle'] = 0;

        if (cookie('shopgoods_name')) {
            $where['a.goods_name'] = ['like', '%'.cookie('shopgoods_name').'%'];
        }

        if (cookie('shopgoods_cate_id') != '') {
            //(int)将cookie字符串强制转换成整型
            $cid = (int) cookie('shopgoods_cate_id');
            if ($cid != 0) {
                $cateId               = [];
                $cateId               = get_all_child($cateres, $cid);
                $cateId[]             = $cid;
                $cateId               = implode(',', $cateId);
                $where['a.shcate_id'] = ['in', $cateId];
            }
        }

        if (cookie('shopgoods_attr') != '') {
            if (cookie('shopgoods_attr') != '0') {
                $where['a.'.cookie('shopgoods_attr')] = 1;
            }
        }

        if (cookie('shopgoods_onsale') != '') {
            //(int)将cookie字符串强制转换成整型
            $sale = (int) cookie('shopgoods_onsale');
            if ($sale != 0) {
                if ($sale == 1) {
                    $where['a.onsale'] = 1;
                } elseif ($sale == 2) {
                    $where['a.onsale'] = 0;
                }
            }
        }

        $list = Db::name('goods')->alias('a')->field('a.id,a.goods_name,a.thumb_url,a.market_price,a.shop_price,a.onsale,a.checked,b.cate_name')->join('sp_shop_cate b',
            'a.shcate_id = b.id', 'LEFT')->where($where)->order(['a.onsale' => 'desc', 'a.id' => 'desc'])->paginate(25);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $search = 1;

        $filter = 3;

        if (cookie('shopgoods_name')) {
            $this->assign('goods_name', cookie('shopgoods_name'));
        }
        $this->assign('cate_id', $cid);
        $this->assign('attr', cookie('shopgoods_attr'));
        $this->assign('onsale', $sale);
        $this->assign('cateres', recursive($cateres));
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);
        $this->assign('search', $search);
        $this->assign('filter', $filter);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }

    //搜索商品
    public function hssearch()
    {
        $shopId = session('shopsh_id');

        if (input('post.keyword') != '') {
            cookie('hsgoods_name', input('post.keyword'), 3600);
        } else {
            cookie('hsgoods_name', null);
        }

        if (input('post.cate_id') != '') {
            cookie('hsgoods_cate_id', input('post.cate_id'), 3600);
        }

        $cateres = Db::name('shop_cate')->where('shop_id',
            $shopId)->field('id,cate_name,pid')->order('sort asc')->select();

        $where                 = [];
        $where['a.shop_id']    = $shopId;
        $where['a.is_recycle'] = 1;
        $where['a.onsale']     = 0;

        if (cookie('hsgoods_name')) {
            $where['a.goods_name'] = ['like', '%'.cookie('goods_name').'%'];
        }

        if (cookie('hsgoods_cate_id') != '') {
            //(int)将cookie字符串强制转换成整型
            $cid = (int) cookie('hsgoods_cate_id');
            if ($cid != 0) {
                $cateId               = [];
                $cateId               = get_all_child($cateres, $cid);
                $cateId[]             = $cid;
                $cateId               = implode(',', $cateId);
                $where['a.shcate_id'] = ['in', $cateId];
            }
        }

        $list = Db::name('goods')->alias('a')->field('a.id,a.goods_name,a.thumb_url,a.market_price,a.shop_price,a.onsale,b.cate_name')->join('sp_shop_cate b',
            'a.shcate_id = b.id', 'LEFT')->where($where)->order('a.addtime desc')->paginate(25);
        $page = $list->render();

        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }

        $search = 1;

        if (cookie('hsgoods_name')) {
            $this->assign('goods_name', cookie('hsgoods_name'));
        }
        $this->assign('cate_id', $cid);
        $this->assign('cateres', recursive($cateres));
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', $pnum);
        $this->assign('search', $search);
        if (request()->isAjax()) {
            return $this->fetch('hsajaxpage');
        } else {
            return $this->fetch('hslst');
        }
    }

    public function tpl()
    {
        $tpl    = input('param.tpl');
        $specid = input('param.specid');
        $title  = input('param.title');

        if ($tpl == 'option') {
            $tag = get_random_string(32);

            return $this->fetch('goods/tpl/option');
        } else {
            if ($tpl == 'spec') {
                $spec = ['id' => get_random_string(32), 'title' => $title];
                $this->assign('spec', $spec);

                return $this->fetch('goods/tpl/spec');
            } else {
                if ($tpl == 'specitem') {
                    $spec     = ['id' => $specid];
                    $specItem = ['id' => get_random_string(32), 'title' => $title, 'show' => 1];
                    $this->assign('spec', $spec);
                    $this->assign('specitem', $specItem);

                    return $this->fetch('goods/tpl/spec_item');
                } else {
                    if ($tpl == 'param') {
                        $tag = get_random_string(32);

                        return $this->fetch('goods/tpl/param');
                    }
                }
            }
        }
    }

    // TODO 有bug，后面有时间再处理 先用 postNew() 2024-10-18
    public function post()
    {
        // 获取 session 中的 shop_id
        $shopId  = session('shopsh_id');
        $data    = input('post.');
        $goodsId = 0;
        // 获取多语言支持的内容
        $langs = Db::name('lang')->alias('a')
            ->join('country b', 'a.id=b.lang_id')
            ->where(['b.checked' => 1])
            ->field('a.*')
            ->order('b.id asc')
            ->select();


        // 提取名称、描述、参数的多语言内容
        GoodsService::extractLangField($data, $langs, 'goods_name_', 'goods_name');
        GoodsService::extractLangField($data, $langs, 'goods_desc_', 'goods_desc');
        GoodsService::extractLangField($data, $langs, 'goods_parameter_', 'goods_parameter');

        // 判断是否编辑
        $isEdit            = isset($data['id']) && $data['id'] > 0;
        $data['shop_id']   = $shopId;
        $data['hasoption'] = input('post.hasoption', 0);

        // 验证表单数据
        $validationRule = $isEdit ? 'Goods.edit' : 'Goods';
        $result         = $this->validate($data, $validationRule);
        if ($result !== true) {
            return json(['status' => 0, 'mess' => $result]);
        }

        // 编辑时检查商品是否存在
        if ($isEdit) {
            $goodss = Db::name('goods')->where([
                'id'         => $data['id'],
                'shop_id'    => $shopId,
                'is_recycle' => 0,
            ])->find();

            if (!$goodss) {
                return json(['status' => 0, 'mess' => '找不到相关信息，编辑失败']);
            }
            $goodsId = $data['id'];
        }

        // 检查分类参数
        $category = Db::name('category')->where('id', $data['cate_id'])->find();
        if (!$category) {
            return json(['status' => 0, 'mess' => '参数错误']);
        }

        // 检查是否有下级分类
        if (Db::name('category')->where('pid', $data['cate_id'])->find()) {
            return json(['status' => 0, 'mess' => '商品分类存在下级分类，编辑失败']);
        }

        // 检查店铺分类参数
        $shopCategory = Db::name('shop_cate')->where([
            'id'      => $data['shcate_id'],
            'shop_id' => $shopId,
        ])->find();

        if (!$shopCategory || Db::name('shop_cate')->where('pid', $data['shcate_id'])->find()) {
            return json(['status' => 0, 'mess' => '店铺分类参数错误或存在下级分类，编辑失败']);
        }

        // 检查品牌参数
        if (!empty($data['brand_id'])) {
            $brand = Db::name('brand')->where([
                'id' => $data['brand_id'],
            ])->whereFindInSet($data['cate_id'], 'cate_id_list')->field('id')->find();

            if (!$brand) {
                return json(['status' => 0, 'mess' => '品牌参数错误，编辑失败']);
            }
        }

        // 设置商品缩略图
        $data['thumb_url'] = !empty($data['goods_thumb']) ? $data['goods_thumb'] : $goodss['thumb_url'];

        // 处理商品图片数量
        $countnum = (!empty($data['ypic_id']) ? Db::name('goods_pic')->where('goods_id', $goodsId)->whereIn('id',
                $data['ypic_id'])->count() : 0)
            + (!empty($data['goods_pics']) ? count($data['goods_pics']) : 0);

        if ($countnum > $this->webconfig['goodsimg_maxnum']) {
            return json(['status' => 0, 'mess' => '商品图片最多上传'.$this->webconfig['goodsimg_maxnum'].'张']);
        }

        if (isset($data['can_cod']) && !in_array($data['can_cod'], [1, 2])) {
            return json(['status' => 0, 'mess' => '参数错误']);
        }

        // 处理搜索关键词
        $data['search_keywords'] = str_replace('，', ',', $data['search_keywords']);

        $goodsService = new GoodsService();
        Db::startTrans();

        try {
            // 检查是否为编辑已有商品
            if ($isEdit) {
                $goodsService->updateGoods($goodsId, $data);
                $goodsService->updateGoodsLang($goodsId, $data, $langs);
                $goodsService->syncGoodsShop($goodsId, $shopId, $data['shop_price']);
            } else {
                $goodsId = $goodsService->createGoods($data, $shopId);
                $goodsService->createGoodsLang($goodsId, $data, $langs);
                $goodsService->syncNewGoodsShop($goodsId, $shopId, $data['shop_price']);
            }

            // 处理商品的图片、图标和其他细节
            $goodsService->processImages($goodsId, $data);
            $goodsService->updateGoodsPrices($goodsId, $data);
            $goodsService->handleCategoryManagement($goodsId, $data, $shopId);
            $goodsService->processProductParameters($goodsId, $data);
            $goodsService->processProductSpecifications($goodsId, $data, $shopId);

            Db::commit();
            ys_admin_logs('编辑商品', 'goods', $goodsId);

            $message = $isEdit ? '编辑成功' : '新增成功';

            return json(['status' => 1, 'mess' => $message]);

        } catch (\Exception $e) {
            Db::rollback();
            $message = $isEdit ? '编辑失败' : '新增失败';

            return json(['status' => 0, 'mess' => $message.': '.$e->getMessage()]);
        }
    }

    /**
     * 新增商品&修改商品
     * @return void
     */
    public function postNew()
    {
        if (!request()->isPost()) {
            return;
        }

        $shopId = session('shopsh_id');
        // 判断商品是否存在
        if (input('id/d', 0) !== 0) {
            $goods = Db::name('goods')
                ->where('shop_id', $shopId)
                ->where('is_recycle', 0)
                ->where('id', input('id/d'))
                ->find();
            if ($goods === null) {
                return json(['status' => 0, 'mess' => '找不到相关信息，编辑失败']);
            }
        }

        $data = array_merge(
            input(),
            [
                'shop_id'    => $shopId,
                // 没有多语言，不需要去访问 Db::name('lang')
                'goods_name' => input('goods_name_vnm/s', '', 'trim'),
                'goods_desc' => input('goods_desc_vnm/s', '', 'trim'),
                'parameter'  => input('goods_parameter_vnm/s', '', 'trim'),
                // 前端可能会不传值，默认为0
                'hasoption'  => input('hasoption/d', 0),
            ]
        );

        $GoodsService = new GoodsService();
        // 验证参数
        $validate = isset($goods)
            ? validate('Goods')->scene('edit')
            : validate('Goods');
        if (!$validate->check($data)) {
            return json(['status' => 0, 'mess' => $validate->getError()]);
        }
        unset($validate);
        if ($data['hasoption'] == 1) {
            $data = $GoodsService->minOptionPrice($data); //获取规格最小价格
        }

        if (strpos(input('goods_desc_vnm/s', '', 'trim'), '正在上传') !== false ||
            strpos(input('goods_desc_en-us/s', '', 'trim'), '正在上传') !== false) {
            return json(['status' => 0, 'mess' => '请等待详情图片上传完成']);
        }

        // cod 验证
        if (!in_array($data['can_cod'], [1, 2])) {
            return json(['status' => 0, 'mess' => '参数错误']);
        }

        if ($data['can_cod'] == 1){
            $maxPrice = $data['shop_price'] ?? 0; // 最大价格

            if (isset($data['optionArray'])) {
                $goods_spec_option_array = json_decode($data['optionArray'], true);
                if (!empty($goods_spec_option_array['option_productprice'])) {
                    $maxPrice = max($goods_spec_option_array['option_productprice']);
                }
            }

//            if ($maxPrice > 1000000) {
//                return json(['status' => 0, 'mess' => '金额大于1000000无法开启COD']);
//            }
        }

        // 分类验证 TODO 没有判断 店铺是否申请了类目
        if ((int) Db::name('category')->where('id', (int) $data['cate_id'])->count() === 0) {
            return json(['status' => 0, 'mess' => '参数错误']);
        }

        if ((int) Db::name('category')->where('pid', (int) $data['cate_id'])->count() > 0) {
            return json(['status' => 0, 'mess' => '商品分类存在下级分类，编辑失败']);
        }

        // 店铺分类验证
        if (isset($data['shcate_id']) && (int) $data['shcate_id'] > 0) {
            if ((int) Db::name('shop_cate')->where('id', (int) $data['shcate_id'])->count() === 0) {
                return json(['status' => 0, 'mess' => '参数错误']);
            }

            // if ((int) Db::name('shop_cate')->where('pid', (int) $data['shcate_id'])->count() > 0) {
            //     return json(['status' => 0, 'mess' => '店铺分类存在下级分类，编辑失败']);
            // }
        }



        //TODO 审核要求内容 后续删除
        $temp_list = Db::name('category_temp')->select();
        foreach ($temp_list as $item){
            // 如果 $data['goods_name'] 中包含 $item['name'] 中的字
            if (stripos($data['goods_name'], $item['name']) !== false) {
                // 返回错误信息
                return json(['status' => 0, 'mess' => '请提供有关的材料，许可证']);
            }
        }

        /* 品牌验证 TODO 删除 系统没有品牌
        if (isset($data['brand_id']) && (int)$data['brand_id'] > 0) {
            if (
                (int)Db::name('brand')
                    ->where('id', (int)$data['brand_id'])
                    ->where("find_in_set({$data['cate_id']},cate_id_list)")
                    ->count() === 0
            ) {
                return json(['status' => 0, 'mess' => '品牌参数错误，编辑失败']);
            }
        }
        */
        // 验证商品图片数量
        if (isset($this->webconfig['goodsimg_maxnum']) && (int) $this->webconfig['goodsimg_maxnum'] > 0) {
            $goods_pics_total =
                (isset($data['goods_pics']) ? count($data['goods_pics']) : 0)
                + (
                isset($data['ypic_id']) && isset($goods)
                    ? (int) Db::name('goods_pic')->where('goods_id', $goods['id'])->whereIn('id',
                    $data['ypic_id'])->count()
                    : 0
                );
            if ($goods_pics_total > (int) $this->webconfig['goodsimg_maxnum']) {
                return json(['status' => 0, 'mess' => '商品图片数量不能超过'.$this->webconfig['goodsimg_maxnum'].'张']);
            }
            unset($goods_pics_total);
        }

        // 验证免费配送金额
        if ($data['free_delivery_opened'] == 1 && $data['free_delivery_threshold_price'] <= 0) {
            return json(['status' => 0, 'mess' => '免费配送金额需大于0']);
        }

        // 验证是否有填写退货地址
        $shopShdz = Db::name('shop_shdz')->where('shop_id', $shopId)->find();
        if ($shopShdz == null) {
            return json(['status' => 0, 'mess' => '请先设置售后地址']);
        }

        $data['shcate_id']       = isset($data['shcate_id']) ? (int) $data['shcate_id'] : 0;
        $data['search_keywords'] = implode(',', array_map('trim', explode(',', $data['search_keywords'])));
        // 启动事务
        Db::startTrans();
        try {
            if (!isset($goods)) {
                $goods       = [
                    'shop_id'         => $shopId,
                    'leixing'         => 2,
                    'checked'         => 0,
                    'addtime'         => time(),
                    'goods_name'      => $data['goods_name'],
                    'cate_id'         => $data['cate_id'],
                    'shcate_id'       => $data['shcate_id'],
                    'brand_id'        => isset($data['brand_id']) ? (int) $data['brand_id'] : 0,
                    'thumb_url'       => $data['goods_thumb'],
                    'can_cod'         => $data['can_cod'],
                    'market_price'    => $data['market_price'],
                    'shop_price'      => $data['shop_price'],
                    'cost_price'      => $data['cost_price'],
                    'sku'             => $data['sku'] ?? '',
                    // 'tax_price'       => $data['tax_price'],
                    // 税费 改为 税率
                    'tax_rate'        => (float)$data['tax_rate'],
                    'search_keywords' => $data['search_keywords'],
                    'keywords'        => $data['keywords'],
                    'goods_brief'     => $data['goods_brief'],
                    'total'           => $data['total'],
                    'hasoption'       => $data['hasoption'],
                    'parameter'       => $data['parameter'],
                    'goods_desc'      => $data['goods_desc'],
                    'weight'      => $data['weight'],
                ];
                $goods['id'] = DB::name('goods')->insertGetId($goods);

                // 添加多语言商品名称和商品详情
                $langs = Db::name('lang')->alias('lang')
                    ->join('country country', 'lang.id=country.lang_id')
                    ->where(['country.checked' => 1])
                    ->field('lang.*')
                    ->order('country.id asc')
                    ->select();

                $goodsLangDb = db('goods_lang');
                foreach ($langs as $lang) {
                    $goodsLangDb->insert([
                        'goods_id'        => $goods['id'],
                        'lang_id'         => $lang['id'],
                        'goods_name'      => $data["goods_name_{$lang['lang_code']}"] ?? null,
                        'goods_desc'      => $data["goods_desc_{$lang['lang_code']}"] ?? null,
                        'goods_parameter' => $data["goods_parameter_{$lang['lang_code']}"] ?? null,

                    ]);
                }
                unset($lang, $langs, $goodsLangDb);

                // 同步增加店铺商品关联表
                Db::name('goods_shop')->insert([
                    'goods_id'                      => $goods['id'],
                    'shop_id'                       => $shopId,
                    'price'                         => $goods['shop_price'],
                    'status'                        => 2,
                    'type'                          => 2,
                    'free_delivery_opened'          => $data['free_delivery_opened'],
                    'free_delivery_threshold_price' => $data['free_delivery_threshold_price'],
                ]);
            } else {
                // 判断 WEB端数据变更审核机制优化；
                // web端商家后台，自营商品-产品列表，编辑状态“正常”的商品，除数字编辑，其他根据总后台审核内容需要，改变数据进行二次审核（原本上架商品改为审核中）
                // 商品名称、商品缩略图、参数、商品详情、商品图片
                // 0:待审核;1:正常;2:违规3:待送检;4:送检中;5:送检失败;6:后台下架;
                $recheck = false; // 重新审核
                if ($goods['checked'] === 1) {
                    if (
                        $goods['goods_name'] !== $data['goods_name']
                        || (isset($data['goods_thumb']) && $data['goods_thumb'] !== '' && $goods['thumb_url'] !== $data['goods_thumb'])
                        || $goods['parameter'] !== $data['parameter']
                        || $goods['goods_desc'] !== $data['goods_desc']
                        || count($data['goods_pics']) > 0
                    ) {
                        $recheck = true;
                    }
                }

                $goods['goods_name'] = $data['goods_name'];
                $goods['cate_id']    = $data['cate_id'];
                $goods['shcate_id']  = $data['shcate_id'];
                if (isset($data['brand_id'])) {
                    $goods['brand_id'] = (int) $data['brand_id'];
                }
                if (isset($data['goods_thumb']) && $data['goods_thumb'] !== '') {
                    $goods['thumb_url'] = $data['goods_thumb'];
                }
                $goods['can_cod']         = $data['can_cod'];
                $goods['market_price']    = $data['market_price'];
                $goods['shop_price']      = $data['shop_price'];
                $goods['cost_price']      = $data['cost_price'];
                $goods['sku']             = $data['sku'] ?? '';
                // $goods['tax_price']       = $data['tax_price'];
                // 税费 改为 税率
                $goods['tax_rate']        = (float)$data['tax_rate'];
                $goods['search_keywords'] = $data['search_keywords'];
                $goods['keywords']        = $data['keywords'];
                $goods['goods_brief']     = $data['goods_brief'];
                $goods['total']           = $data['total'];
                $goods['hasoption']       = $data['hasoption'];
                $goods['parameter']       = $data['parameter'];
                $goods['goods_desc']      = $data['goods_desc'];
                $goods['weight']      = $data['weight'];
                if ($recheck || $goods['checked'] == 6) {
                    $goods['checked'] = 0;
                }
                // 更新记录
                DB::name('goods')
                    ->where('id', $goods['id'])
                    ->update($goods);

                // 添加多语言商品名称和商品详情
                $langs = Db::name('lang')->alias('lang')
                    ->join('country country', 'lang.id=country.lang_id')
                    ->where(['country.checked' => 1])
                    ->field('lang.*')
                    ->order('country.id asc')
                    ->select();

                $goodsLangDb = db('goods_lang');
                // 判断商品多语言设置是否存在，没有就新增，存在就更新，暂时不需要删除
                foreach ($langs as $lang) {
                    $goods_lang = [
                        'goods_id'        => $goods['id'],
                        'lang_id'         => $lang['id'],
                        'goods_name'      => $data["goods_name_{$lang['lang_code']}"] ?? null,
                        'goods_desc'      => $data["goods_desc_{$lang['lang_code']}"] ?? null,
                        'goods_parameter' => $data["goods_parameter_{$lang['lang_code']}"] ?? null,
                    ];

                    ($goods_lang_id = (int) $goodsLangDb
                        ->where('lang_id', $goods_lang['lang_id'])
                        ->where('goods_id', $goods_lang['goods_id'])
                        ->value('id')) > 0
                        ? $goodsLangDb->where('id', $goods_lang_id)->update($goods_lang)
                        : $goodsLangDb->insert($goods_lang);
                    unset($goods_lang, $goods_lang_id);
                }
                unset($lang, $langs, $goodsLangDb);

                // 同步更新店铺商品关联表
                Db::name('goods_shop')
                    ->where('shop_id', $shopId)
                    ->where('goods_id', $goods['id'])
                    ->update(array_merge(
                        [
                            'price'                         => $data['shop_price'],
                            'free_delivery_opened'          => $data['free_delivery_opened'],
                            'free_delivery_threshold_price' => $data['free_delivery_threshold_price'],
                        ],
                        $recheck ? ['status' => 2] : [] // 下架商品
                    ));
            }

            // 设置展示价格 待优化进 goods 新增和修改
            $update=[
                'is_activity'      => 0,
                'min_market_price' => $goods['market_price'],
                'max_market_price' => $goods['market_price'],
                'min_price'        => $goods['shop_price'],
                'max_price'        => $goods['shop_price'],
                'zs_price'         => $data['shop_price'],
            ];
            if ($data['hasoption'] == 1) {
                $update['min_price'] = $data['min_price'];
                $update['max_price'] = $data['max_price'];
            }
            Db::name('goods')
                ->where('id', $goods['id'])
                ->update($update);

            // 编辑商品图片
            if (isset($data['ypic_id']) && is_array($data['ypic_id']) && count($data['ypic_id']) > 0) {
                foreach ($data['ypic_id'] as $i => $pic_id) {
                    Db::name('goods_pic')
                        ->where('goods_id', $goods['id'])
                        ->where('id', $pic_id)
                        ->update([
                            'sort' => isset($data['sort2'][$i]) ? (int) $data['sort2'][$i] : 0,
                        ]);
                }
                unset($i, $pic_id);
            }

            /* 商品icon TODO 删除 系统没有商品icon
            if (isset($data['icon']) && is_array($data['icon'])) {
                sort($data['icon']);
                Db::name('goods_shop')
                    ->where('shop_id', $shopId)
                    ->where('goods_id', $goods['id'])
                    ->update([
                        'icon' => implode(',', $data['icon'])
                    ]);
            }
            */

            // 新增商品图片
            if (isset($data['goods_pics']) && is_array($data['goods_pics']) && count($data['goods_pics']) > 0) {
                foreach ($data['goods_pics'] as $i => $pic) {
                    Db::name('goods_pic')
                        ->insert([
                            'goods_id' => $goods['id'],
                            'img_url'  => $pic,
                            'sort'     => isset($data['sort3'][$i]) ? (int) $data['sort3'][$i] : 0,
                        ]);
                }
                unset($i, $pic);
            }

            // TODO 商品类目处理 不存在就添加 存在可以添加不属于当前商家商品类目可以添加的 BUG
            if (Db::name('shop_management')->where('shop_id', $shopId)->where('cate_id',
                    $data['cate_id'])->count() === 0) {
                Db::name('shop_management')->insert([
                    'shop_id' => $shopId,
                    'cate_id' => $data['cate_id'],
                ]);
            }

            /* 商品参数处理 TODO 删除 商品参数处理
            // 商品参数处理 START
            $paramIds    = $_POST['param_id'];
            $paramTitles = $_POST['param_title'];
            $paramValues = $_POST['param_value'];
            $len         = count($paramIds);
            $paramids    = [];
            $k           = 0;

            while ($k < $len) {
                $paramId    = '';
                $getParamId = $paramIds[$k];
                $a          = [
                    'title' => $paramTitles[$k], 'value' => $paramValues[$k], 'sort' => $k, 'goods_id' => $goodsId,
                ];

                if (!is_numeric($getParamId)) {
                    $paramId = Db::name('goods_param')->insertGetId($a);
                } else {
                    Db::name('goods_param')->where('id', $getParamId)->update($a);
                    $paramId = $getParamId;
                }

                $paramids[] = $paramId;
                ++$k;
            }

            if (0 < count($paramids)) {
                $sql = 'delete from '.config('database.prefix').'goods_param where goods_id='.$goodsId.' and id not in ( '.implode(',',
                        $paramids).')';
                Db::execute($sql);
            } else {
                $sql = 'delete from '.config('database.prefix').'goods_param where goods_id='.$goodsId;
                Db::execute($sql);
            }
            // 商品参数处理 END
            */

            // 商品规格 处理 START 不进行删除 防止重新开启时需要重新设置规格
            if (isset($data['spec_id']) && is_array($data['spec_id']) && count($data['spec_id']) > 0) {
                $goods_speces     = []; // 商品规格列表
                $goods_spec_items = []; // 商品规格项列表

                foreach ($data['spec_id'] as $i => $spec_index) {
                    // 处理商品规格
                    $goods_spec = [
                        'goods_id' => $goods['id'],
                        'title'    => $data['spec_title'][$spec_index],
                        'sort'     => $i,
                    ];

                    if (
                        is_numeric($spec_index)
                        && Db::name('goods_spec')
                            ->where('goods_id', $goods['id'])
                            ->where('id', (int) $spec_index)
                            ->count() > 0
                    ) {
                        Db::name('goods_spec')->where('id', (int) $spec_index)->update($goods_spec);
                        $goods_spec['id'] = (int) $spec_index;
                    } else {
                        $goods_spec['id'] = (int) Db::name('goods_spec')->insertGetId($goods_spec);
                    }

                    // 处理商品规格项
                    if (isset($data["spec_item_id_{$spec_index}"]) && is_array($data["spec_item_id_{$spec_index}"]) && count($data["spec_item_id_{$spec_index}"]) > 0) {
                        foreach ($data["spec_item_id_{$spec_index}"] as $j => $spec_item_id) {
                            $goods_spec_item = [
                                'spec_id' => $goods_spec['id'],
                                'title'   => $data["spec_item_title_{$spec_index}"][$j] ?? '',
                                'thumb'   => $data["spec_item_thumb_{$spec_index}"][$j] ?? '',
                                'show'    => $data["spec_item_show_{$spec_index}"][$j] ?? 0,
                                'sort'    => $j,
                            ];
                            if (
                                is_numeric($spec_item_id)
                                && Db::name('goods_spec_item')
                                    ->where('spec_id', $goods_spec['id'])
                                    ->where('id', (int) $spec_item_id)
                                    ->count() > 0
                            ) {
                                Db::name('goods_spec_item')->where('id', (int) $spec_item_id)->update($goods_spec_item);
                                $goods_spec_item['id'] = (int) $spec_item_id;
                            } else {
                                $goods_spec_item['id'] = (int) Db::name('goods_spec_item')->insertGetId($goods_spec_item);
                            }

                            $goods_spec_items[$spec_item_id] = $goods_spec_item;
                        }
                        unset($goods_spec_item, $j, $spec_item_id);

                        // 删除剩余规格项
                        if (count($goods_spec_items) > 0) {
                            Db::name('goods_spec_item')
                                ->where('spec_id', $goods_spec['id'])
                                ->where('id', 'not in', array_column($goods_spec_items, 'id'))
                                ->delete();
                        } else {
                            Db::name('goods_spec_item')->where('spec_id', $goods_spec['id'])->delete();
                        }

                        // 更新 商品规格 content
                        Db::name('goods_spec')
                            ->where('id', $goods_spec['id'])
                            ->update([
                                'content' => serialize(array_column($goods_spec_items, 'id')),
                            ]);
                    }

                    $goods_speces[] = $goods_spec;
                }
                unset($goods_spec, $i, $spec_index);

                // 删除剩余规格
                $del_goods_spec_ids = count($goods_speces) > 0
                    ? Db::name('goods_spec')
                        ->where('goods_id', $goods['id'])
                        ->where('id', 'not in', array_column($goods_speces, 'id'))
                        ->column('id')
                    : Db::name('goods_spec')
                        ->where('goods_id', $goods['id'])
                        ->column('id');

                if (count($del_goods_spec_ids) > 0) {
                    Db::name('goods_spec_item')->where('spec_id', 'in', $del_goods_spec_ids)->delete();
                    Db::name('goods_spec')->where('id', 'in', $del_goods_spec_ids)->delete();
                }
                unset($del_goods_spec_ids);

                $goods_shop_id = Db::name('goods_shop')
                    ->where('shop_id', $shopId)
                    ->where('goods_id', $goods['id'])
                    ->value('id');


                // 处理 商品规格 options
                $goods_spec_options = [];
                if (isset($data['optionArray'])) {
                    $goods_spec_option_array = json_decode($data['optionArray'], true);
                    if (isset($goods_spec_option_array['option_id']) && is_array($goods_spec_option_array['option_id']) && count($goods_spec_option_array['option_id']) > 0) {
                        foreach ($goods_spec_option_array['option_id'] as $i => $option_id) {
                            $specs_ids = array_filter(array_map(
                                fn($v) => (int) $goods_spec_items[$v]['id'] ?? 0,
                                explode('_', $goods_spec_option_array['option_ids'][$i] ?? '')
                            ));
                            sort($specs_ids);

                            $goods_spec_option = [
                                'goods_id'     => $goods['id'],
                                'specs'        => implode('_', $specs_ids),
                                'title'        => $goods_spec_option_array['option_title'][$i] ?? '',
                                // 'title'        => implode('+', array_map(fn($v) => $goods_spec_items[$v]['title'], $specs_ids)),
                                'stock'        => $goods_spec_option_array['option_stock'][$i] ? (int)$goods_spec_option_array['option_stock'][$i] : 0,
                                'market_price' => $goods_spec_option_array['option_marketprice'][$i] ? (float)$goods_spec_option_array['option_marketprice'][$i] : 0,
                                'shop_price'   => $goods_spec_option_array['option_productprice'][$i] ? (float)$goods_spec_option_array['option_productprice'][$i] : 0,
                                'cost_price'   => $goods_spec_option_array['option_costprice'][$i] ? (float)$goods_spec_option_array['option_costprice'][$i] : 0,
                                'sku'          => $goods_spec_option_array['option_sku'][$i] ?? '',
                                'weight'       => $goods_spec_option_array['option_weight'][$i] ?? 0,
                            ];
                            unset($specs_ids);

                            if (
                                is_numeric($option_id)
                                && Db::name('goods_option')
                                    ->where('goods_id', $goods['id'])
                                    ->where('id', (int) $option_id)
                                    ->count() > 0
                            ) {
                                Db::name('goods_option')
                                    ->where('id', (int) $option_id)
                                    ->update($goods_spec_option);
                                $goods_spec_option['id'] = (int) $option_id;

                                // 同步新增店铺商品规格关联表
                                Db::name('goods_option_shop')
                                    ->where('shop_id', $shopId)
                                    ->where('goods_id', $goods['id'])
                                    ->where('option_id', $goods_spec_option['id'])
                                    ->update([
                                        'goods_shop_id' => $goods_shop_id,
                                        'price' => $goods_spec_option['shop_price'],
                                    ]);
                            } else {
                                $goods_spec_option['id'] = Db::name('goods_option')->insertGetId($goods_spec_option);
                                // 同步新增店铺商品规格关联表
                                Db::name('goods_option_shop')->insert([
                                    'goods_shop_id' => $goods_shop_id,
                                    'goods_id'  => $goods['id'],
                                    'option_id' => $goods_spec_option['id'],
                                    'shop_id'   => $shopId,
                                    'price'     => $goods_spec_option['shop_price'],
                                    'status'    => 1,
                                    'type'      => 2,
                                ]);
                            }

                            $goods_spec_options[] = $goods_spec_option;
                            unset($goods_spec_option);
                        }
                        unset($i, $option_id);
                    }
                    unset($goods_spec_option_array);
                }

                // 删除 商品规格 options
                if (count($goods_spec_options) > 0) {
                    Db::name('goods_option')
                        ->where('goods_id', $goods['id'])
                        ->where('id', 'not in', array_column($goods_spec_options, 'id'))
                        ->delete();
                    // 同步 删除店铺商品规格关联表
                    Db::name('goods_option_shop')
                        ->where('shop_id', $shopId)
                        ->where('goods_id', $goods['id'])
                        ->where('option_id', 'not in', array_column($goods_spec_options, 'id'))
                        ->delete();
                } else {
                    Db::name('goods_option')->where('goods_id', $goods['id'])->delete();
                    // 同步 删除店铺商品规格关联表
                    Db::name('goods_option_shop')
                        ->where('shop_id', $shopId)
                        ->where('goods_id', $goods['id'])
                        ->delete();
                }
            }

            // 处理商品库存, 处理商品价格
            if ((int) $goods['hasoption'] === 1) {
                $goods_options = Db::name('goods_option')
                    ->where('goods_id', (int) $goods['id'])
                    ->select();

                Db::name('goods')->where('id', (int) $goods['id'])->update([
                    'total'            => array_sum(array_column($goods_options, 'stock')),
                    'min_market_price' => min(array_column($goods_options, 'market_price')),
                    'max_market_price' => max(array_column($goods_options, 'market_price')),
                ]);
            }

            //计算最低价格
            (new GoodsService())->setMinPriceShow($goods['id']);

            //计算店铺最低价
            Db::name('goods_shop')
                ->where('goods_id',$goods['id'])
                ->where('shop_id',$shopId)
                ->update(['min_price_show'=>$data['shop_price']]);

            Db::commit();
            ys_admin_logs('编辑商品', 'goods', $goods['id']);

            return input('id/d', 0) !== 0
                ? json(['status' => 1, 'mess' => lang('编辑成功')])
                : json(['status' => 1, 'mess' => lang('添加成功')]);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            throw $e;

            return input('id/d', 0) !== 0
                ? json(['status' => 0, 'mess' => "编辑失败{$e->getMessage()}"])
                : json(['status' => 0, 'mess' => "新增失败{$e->getMessage()}"]);
        }
    }

    /**
     * @return \think\response\Json|void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @deprecated 弃用
     */
    public function postOldDelete()
    {
        if (request()->isPost()) {
            $shopId = session('shopsh_id');
            $data   = input('post.');
            $lang   = Db::name('lang')->alias('a')
                ->join('country b', 'a.id=b.lang_id')
                ->where(['b.checked' => 1])
                ->field('a.*')
                ->order('b.id asc')
                ->select();

            foreach ($lang as $k => $v) {
                if (!empty($data['goods_name_'.$v['lang_code']])) {
                    $data['goods_name'] = $data['goods_name_'.$v['lang_code']];
                    break;
                }
            }
            foreach ($lang as $k => $v) {
                if (!empty($data['goods_desc_'.$v['lang_code']])) {
                    $data['goods_desc'] = $data['goods_desc_'.$v['lang_code']];
                    break;
                }
            }
            foreach ($lang as $k => $v) {
                if (!empty($data['goods_parameter_'.$v['lang_code']])) {
                    $data['parameter'] = $data['goods_parameter_'.$v['lang_code']];
                    break;
                }
            }

            if (isset($data['id']) && $data['id'] > 0) {
                $goodsId = $data['id'];
                $isEdit  = 1;
            } else {
                $isEdit = 0;
            }
            $data['shop_id']   = $shopId;
            $data['hasoption'] = input('post.hasoption', 0);
            if (input('post.id')) {
                $result = $this->validate($data, 'Goods.edit');
            } else {
                $result = $this->validate($data, 'Goods');
            }

            if (true !== $result) {
                $value = ['status' => 0, 'mess' => $result];

                return json($value);
            }

            if ($isEdit) {
                $goodss = Db::name('goods')->where([
                    'id' => input('post.id'), 'shop_id' => $shopId, 'is_recycle' => 0,
                ])->find();
                if (!$goodss) {
                    $value = ['status' => 0, 'mess' => '找不到相关信息，编辑失败'];

                    return json($value);
                }
            }


            $categorys = Db::name('category')->where('id', $data['cate_id'])->find();
            if (!$categorys) {
                $value = ['status' => 0, 'mess' => '参数错误'];

                return json($value);
            }
            $child_cates = Db::name('category')->where('pid', $data['cate_id'])->find();
            if ($child_cates) {
                $value = ['status' => 0, 'mess' => '商品分类存在下级分类，编辑失败'];
            }

            $shcates = Db::name('shop_cate')->where('id', $data['shcate_id'])->where('shop_id', $shopId)->find();
            if (!$shcates) {
                $value = ['status' => 0, 'mess' => '店铺分类参数错误'];
            }
            $child_shcates = Db::name('shop_cate')->where('pid', $data['shcate_id'])->find();
            if ($child_shcates) {
                $value = ['status' => 0, 'mess' => '店铺分类存在下级分类，编辑失败'];
            }
            if (!empty($data['brand_id'])) {
                $brands = Db::name('brand')->where('id',
                    $data['brand_id'])->where('find_in_set('.$data['cate_id'].',cate_id_list)')->field('id')->find();
                if (!$brands) {
                    $value = ['status' => 0, 'mess' => '品牌参数错误，编辑失败'];

                    return json($value);
                }
            }

            if (!empty($data['goods_thumb'])) {
                $data['thumb_url'] = $data['goods_thumb'];
            } else {
                $data['thumb_url'] = $goodss['thumb_url'];
            }


            if (!empty($data['ypic_id'])) {
                $count1 = Db::name('goods_pic')->where('goods_id', $goodsId)->where('id', 'in',
                    $data['ypic_id'])->count();
            } else {
                $count1 = 0;
            }

            if (!empty($data['goods_pics'])) {
                $count2 = count($data['goods_pics']);
            } else {
                $count2 = 0;
            }
            $countnum  = $count1 + $count2;
            $webconfig = $this->webconfig;
            if ($countnum > $webconfig['goodsimg_maxnum']) {
                $value = ['status' => 0, 'mess' => '商品图片最多上传'.$webconfig['goodsimg_maxnum'].'张'];

                return json($value);
            }
            $data['search_keywords'] = str_replace('，', ',', $data['search_keywords']);
            // 启动事务
            Db::startTrans();
            try {
                if (input('post.id')) {
                    $info = Db::name('goods')->where('id', $goodsId)->find();
                    Db::name('goods')->update([
                        'id'              => $goodsId,
                        'goods_name'      => $data['goods_name'],
                        'thumb_url'       => $data['thumb_url'],
                        'market_price'    => $data['market_price'],
                        'shop_price'      => $data['shop_price'],
                        'cost_price'      => $data['cost_price'],
                        'cate_id'         => $data['cate_id'],
                        'brand_id'        => $data['brand_id'],
                        'goods_desc'      => $data['goods_desc'],
                        'search_keywords' => $data['search_keywords'],
                        'keywords'        => $data['keywords'],
                        'goods_brief'     => $data['goods_brief'],
                        'shcate_id'       => $data['shcate_id'],
                        'hasoption'       => $data['hasoption'],
                        'total'           => $data['total'],
                        'parameter'       => !empty($data['parameter']) ? $data['parameter'] : '',
                        'tax_price'       => !empty($data['tax_price']) ? $data['tax_price'] : '',
                        'sku'             => !empty($data['sku']) ? $data['sku'] : '',
                        'checked'         => $info['checked'] == 6 ? 0 : $info['checked'],
                    ]);
                    $goodsLangDb = db('goods_lang');
                    $langs       = Db::name('lang')->alias('a')
                        ->join('country b', 'a.id=b.lang_id')
                        ->where(['b.checked' => 1])
                        ->field('a.*')
                        ->order('b.id asc')
                        ->select();
                    foreach ($langs as $k => $v) {
                        $goodsLangData               = [];
                        $goodsLangData['goods_id']   = $goodsId;
                        $goodsLangData['lang_id']    = $v['id'];
                        $goodsLangData['goods_name'] = $data['goods_name_'.$v['lang_code']];
                        if (!empty($data['goods_desc_'.$v['lang_code']])) {
                            $goodsLangData['goods_desc'] = $data['goods_desc_'.$v['lang_code']];
                        }
                        $goodsLangData['goods_parameter'] = $data['goods_parameter_'.$v['lang_code']];
                        // 判断商品多语言设置是否存在，没有就新增，存在就更新
                        $hasGoodsLang = $goodsLangDb->where(['goods_id' => $goodsId, 'lang_id' => $v['id']])->find();
                        if ($hasGoodsLang) {
                            $goodsLangDb->where([
                                'goods_id' => $goodsId, 'lang_id' => $v['id'],
                            ])->update($goodsLangData);
                        } else {
                            $goodsLangDb->insertGetId($goodsLangData);
                        }
                    }
                    //同步更新店铺商品关联表
                    Db::name('goods_shop')
                        ->where(['goods_id' => $goodsId, 'shop_id' => $shopId])
                        ->update(['price' => $data['shop_price']]);
                } else {
                    $goodsId = Db::name('goods')->insertGetId([
                        'goods_name'      => $data['goods_name'],
                        'thumb_url'       => $data['thumb_url'],
                        'market_price'    => $data['market_price'],
                        'shop_price'      => $data['shop_price'],
                        'cost_price'      => $data['cost_price'],
                        'cate_id'         => $data['cate_id'],
                        'brand_id'        => intval($data['brand_id']),
                        'search_keywords' => $data['search_keywords'],
                        'goods_desc'      => $data['goods_desc'],
                        'keywords'        => $data['keywords'],
                        'goods_brief'     => $data['goods_brief'],
                        'addtime'         => time(),
                        'checked'         => 0,
                        'shcate_id'       => $data['shcate_id'],
                        'hasoption'       => $data['hasoption'],
                        'total'           => $data['total'],
                        'leixing'         => 2,
                        'shop_id'         => $shopId,
                        'parameter'       => !empty($data['parameter']) ? $data['parameter'] : '',
                        'tax_price'       => !empty($data['tax_price']) ? $data['tax_price'] : '',
                        'sku'             => !empty($data['sku']) ? $data['sku'] : '',
                    ]);

                    //添加多语言商品名称和商品详情
                    $goodsLangDb = db('goods_lang');
                    $langs       = Db::name('lang')->alias('a')
                        ->join('country b', 'a.id=b.lang_id')
                        ->where(['b.checked' => 1])
                        ->field('a.*')
                        ->order('b.id asc')
                        ->select();
                    foreach ($langs as $k => $v) {
                        $goodsLangData                    = [];
                        $goodsLangData['goods_id']        = $goodsId;
                        $goodsLangData['lang_id']         = $v['id'];
                        $goodsLangData['goods_name']      = $data['goods_name_'.$v['lang_code']];
                        $goodsLangData['goods_parameter'] = $data['goods_parameter_'.$v['lang_code']];
                        if (!empty($data['goods_desc_'.$v['lang_code']])) {
                            $goodsLangData['goods_desc'] = $data['goods_desc_'.$v['lang_code']];
                        }
                        $goodsLangDb->insertGetId($goodsLangData);
                    }

                    //同步增加店铺商品关联表
                    Db::name('goods_shop')->insert([
                        'goods_id' => $goodsId,
                        'shop_id'  => $shopId,
                        'price'    => $data['shop_price'],
                        'status'   => 2,
                        'type'     => 2,
                    ]);
                }

                //编辑商品图片
                if (!empty($data['ypic_id'])) {
                    $sort2 = $data['sort2'];
                    foreach ($data['ypic_id'] as $keypic => $valpic) {
                        if (empty($sort2[$keypic])) {
                            $sort2[$keypic] = 0;
                        }
                        $goodspics = Db::name('goods_pic')->where('id', $valpic)->where('goods_id', $goodsId)->find();
                        if ($goodspics) {
                            Db::name('goods_pic')->where('id', $valpic)->where('goods_id',
                                $goodsId)->update(['sort' => $sort2[$keypic]]);
                        }
                    }
                }

                //商品icon
                if (!empty($data['icon'])) {
                    sort($data['icon']);
                    $icon_str = implode(',', $data['icon']);
                    Db::name('goods_shop')->where([
                        'goods_id' => $goodsId, 'shop_id' => $shopId,
                    ])->update(['icon_id' => $icon_str]);
                }

                if (!empty($data['goods_pics'])) {
                    $sort3 = $data['sort3'];
                    foreach ($data['goods_pics'] as $key => $val) {
                        if (empty($sort3[$key])) {
                            $sort3[$key] = 0;
                        }
                        $img_url = $val;
                        Db::name('goods_pic')->insert([
                            'img_url' => $img_url, 'sort' => $sort3[$key], 'goods_id' => $goodsId,
                        ]);
                    }
                }

                $min_shop_price   = $data['shop_price'];
                $max_shop_price   = $data['shop_price'];
                $min_market_price = $data['market_price'];
                $max_market_price = $data['market_price'];

                $zs_price    = $min_shop_price;
                $is_activity = 0;

                Db::name('goods')->update([
                    'min_market_price' => $min_market_price, 'max_market_price' => $max_market_price,
                    'min_price'        => $min_shop_price, 'max_price' => $max_shop_price, 'zs_price' => $zs_price,
                    'is_activity'      => $is_activity, 'id' => $goodsId,
                ]);

                if ($data['cate_id'] != $goodss['cate_id']) {
                    $managements = Db::name('shop_management')->where('shop_id', $shopId)->where('cate_id',
                        $data['cate_id'])->find();
                    if (!$managements) {
                        Db::name('shop_management')->insert(['shop_id' => $shopId, 'cate_id' => $data['cate_id']]);
                    }

                    $ymanages = Db::name('shop_management')->where('shop_id', $shopId)->where('cate_id',
                        $goodss['cate_id'])->find();
                    if ($ymanages) {
                        $good_manages = Db::name('goods')->where('shop_id', $shopId)->where('cate_id',
                            $goodss['cate_id'])->where('onsale', 1)->where('is_recycle', 0)->field('id')->find();
                        if (!$good_manages) {
                            Db::name('shop_management')->where('id', $ymanages['id'])->delete();
                        }
                    }
                } else {
                    $ymanages = Db::name('shop_management')->where('shop_id', $shopId)->where('cate_id',
                        $goodss['cate_id'])->find();
                    if (!$ymanages) {
                        Db::name('shop_management')->insert(['shop_id' => $shopId, 'cate_id' => $goodss['cate_id']]);
                    }
                }

                // 商品参数处理 START
                $paramIds    = $_POST['param_id'];
                $paramTitles = $_POST['param_title'];
                $paramValues = $_POST['param_value'];
                $len         = count($paramIds);
                $paramids    = [];
                $k           = 0;

                while ($k < $len) {
                    $paramId    = '';
                    $getParamId = $paramIds[$k];
                    $a          = [
                        'title' => $paramTitles[$k], 'value' => $paramValues[$k], 'sort' => $k, 'goods_id' => $goodsId,
                    ];

                    if (!is_numeric($getParamId)) {
                        $paramId = Db::name('goods_param')->insertGetId($a);
                    } else {
                        Db::name('goods_param')->where('id', $getParamId)->update($a);
                        $paramId = $getParamId;
                    }

                    $paramids[] = $paramId;
                    ++$k;
                }

                if (0 < count($paramids)) {
                    $sql = 'delete from '.config('database.prefix').'goods_param where goods_id='.$goodsId.' and id not in ( '.implode(',',
                            $paramids).')';
                    Db::execute($sql);
                } else {
                    $sql = 'delete from '.config('database.prefix').'goods_param where goods_id='.$goodsId;
                    Db::execute($sql);
                }
                // 商品参数处理 END

                // 商品规格 处理 START
                $totalstocks = 0;
                $spec_ids    = $_POST['spec_id'];
                $spec_titles = $_POST['spec_title'];
                $specids     = [];
                $len         = count($spec_ids);
                $spec_items  = [];
                $k           = 0;

                while ($k < $len) {
                    $spec_id     = '';
                    $get_spec_id = $spec_ids[$k];
                    $a           = ['goods_id' => $goodsId, 'sort' => $k, 'title' => $spec_titles[$get_spec_id]];

                    if (is_numeric($get_spec_id)) {
                        Db::name('goods_spec')->where('id', $get_spec_id)->update($a);
                        $spec_id = $get_spec_id;
                    } else {
                        $spec_id = Db::name('goods_spec')->insertGetId($a);
                    }

                    $spec_item_ids    = $_POST['spec_item_id_'.$get_spec_id];
                    $spec_item_titles = $_POST['spec_item_title_'.$get_spec_id];
                    $spec_item_shows  = $_POST['spec_item_show_'.$get_spec_id];
                    $spec_item_thumbs = $_POST['spec_item_thumb_'.$get_spec_id];

                    $itemlen = count($spec_item_ids);
                    $itemids = [];
                    $n       = 0;

                    while ($n < $itemlen) {
                        $item_id     = '';
                        $get_item_id = $spec_item_ids[$n];
                        $d           = [
                            'spec_id' => $spec_id, 'sort' => $n, 'title' => $spec_item_titles[$n],
                            'show'    => $spec_item_shows[$n], 'thumb' => $spec_item_thumbs[$n],
                        ];
                        $f           = 'spec_item_thumb_'.$get_item_id;

                        if (is_numeric($get_item_id)) {
                            Db::name('goods_spec_item')->where('id', $get_item_id)->update($d);
                            $item_id = $get_item_id;
                        } else {
                            $item_id = Db::name('goods_spec_item')->insertGetId($d);
                        }

                        $itemids[]    = $item_id;
                        $d['get_id']  = $get_item_id;
                        $d['id']      = $item_id;
                        $spec_items[] = $d;
                        ++$n;
                    }

                    if (0 < count($itemids)) {
                        Db::name('goods_spec_item')->where([
                            'spec_id' => $spec_id, 'id' => ['not in', $itemids],
                        ])->delete();
                    } else {
                        Db::name('goods_spec_item')->where(['spec_id' => $spec_id])->delete();
                    }
                    Db::name('goods_spec')->where('id', $spec_id)->update(['content' => serialize($itemids)]);
                    $specids[] = $spec_id;
                    ++$k;
                }

                if (0 < count($specids)) {
                    Db::name('goods_spec')->where(['goods_id' => $goodsId, 'id' => ['not in', $specids]])->delete();
                } else {
                    Db::name('goods_spec')->where(['goods_id' => $goodsId])->delete();
                }

                $optionArray = json_decode($_POST['optionArray'], true);

                $option_idss = $optionArray['option_ids'];
                $len         = count($option_idss);
                $optionids   = [];

                $k = 0;

                while ($k < $len) {
                    $option_id     = '';
                    $ids           = $option_idss[$k];
                    $get_option_id = $optionArray['option_id'][$k];
                    $idsarr        = explode('_', $ids);
                    $newids        = [];

                    foreach ($idsarr as $key => $ida) {
                        foreach ($spec_items as $it) {
                            if ($it['get_id'] == $ida) {
                                $newids[] = $it['id'];
                                break;
                            }
                        }
                    }
                    arsort($newids);
                    $newids = implode('_', $newids);
                    $a      = [
                        'title'        => $optionArray['option_title'][$k],
                        'shop_price'   => $optionArray['option_productprice'][$k],
                        'market_price' => $optionArray['option_marketprice'][$k],
                        'cost_price'   => $optionArray['option_costprice'][$k],
                        'stock'        => $optionArray['option_stock'][$k], 'sku' => $optionArray['option_sku'][$k],
                        'goods_id'     => $goodsId, 'specs' => $newids,
                    ];

                    $totalstocks += $a['stock'];

                    if (empty($get_option_id)) {
                        $option_id = Db::name('goods_option')->insertGetId($a);

                        //同步新增店铺商品规格关联表
                        Db::name('goods_option_shop')->insert([
                            'goods_id'  => $goodsId,
                            'option_id' => $option_id,
                            'shop_id'   => $shopId,
                            'price'     => $optionArray['option_productprice'][$k],
                            'status'    => 1,
                            'type'      => 2,
                        ]);
                    } else {
                        Db::name('goods_option')->where('id', $get_option_id)->update($a);
                        $option_id = $get_option_id;

                        //同步更新店铺商品规格关联表
                        Db::name('goods_option_shop')
                            ->where(['goods_id' => $goodsId, 'option_id' => $option_id, 'shop_id' => $shopId])
                            ->update(['price' => $optionArray['option_productprice'][$k]]);
                    }

                    $optionids[] = $option_id;

                    ++$k;
                }

                if ((0 < count($optionids)) && ($data['hasoption'] !== 0)) {
                    Db::name('goods_option')->where(['goods_id' => $goodsId, 'id' => ['not in', $optionids]])->delete();

                    $minShopPrice   = Db::name('goods_option')->where('goods_id', $goodsId)->min('shop_price');
                    $minMarketPrice = Db::name('goods_option')->where('goods_id', $goodsId)->min('market_price');
                    $maxShopPrice   = Db::name('goods_option')->where('goods_id', $goodsId)->max('shop_price');
                    $maxMarketPrice = Db::name('goods_option')->where('goods_id', $goodsId)->max('market_price');

                    Db::name('goods')->where('id', $goodsId)->update([
                        'total'            => $totalstocks,
//                        'min_price'        => $minShopPrice,
                        'min_market_price' => $minMarketPrice,
//                        'max_price'        => $maxShopPrice,
                        'max_market_price' => $maxMarketPrice,
                    ]);

                } else {

                    Db::name('goods_option')->where('goods_id', $goodsId)->delete();
//                    $sql = 'update ' . config('database.prefix') . 'goods set min_price = shop_price,min_market_price =  market_price,max_price = shop_price, max_market_price = market_price where id = ' . $goodsId . ' and hasoption=0;';
//                    Db::execute($sql);

                    //同步删除店铺商品规格关联表
                    Db::name('goods_option_shop')
                        ->where(['goods_id' => $goodsId, 'shop_id' => $shopId])
                        ->delete();
                }

                // 商品规格处理 END
                //提交事务
                Db::commit();
                ys_admin_logs('编辑商品', 'goods', $goodsId);
                if ($isEdit) {
                    $mess = '编辑成功';
                } else {
                    $mess = '新增成功';
                }
                $value = ['status' => 1, 'mess' => $mess];
            } catch (\Exception $e) {
                // // 回滚事务
                // Db::rollback();
                if ($isEdit) {
                    $mess = '编辑失败';
                } else {
                    $mess = '新增失败';
                }
                $value = ['status' => 0, 'mess' => $mess.$e->getMessage()];
            }

            return json($value);
        }
    }


    /**
     * 一键铺货功能
     * 将产品库中的商品复制一份到商家商品中
     ****/
    public function copyGoods()
    {
        $shopId  = session('shopsh_id');
        $onsale  = input('onsale') ? input('onsale') : 0;
        $plugins = db('plugin')->where(['status' => 1, 'name' => 'through', 'isclose' => 1])->find();
        if ($plugins) {
            $type = input('type');
            $num  = input('num');
        }
        $where = [];
        if (!empty(input('post.goods_id'))) {
            $goodsIdss   = explode(',', input('post.goods_id'));
            $where['id'] = ['in', $goodsIdss];
        }
        if ($shopId == 1) {
            $value = ['status' => 0, 'mess' => '自营商铺无法铺货'];

            return json($value);
        }

        // $check = empty(input('param.check'))?1:0;
        // //检查是否已有商品
        // $chenkgoods = Db::name("goods")->where(['shop_id'=>$shopId])->select();
        // if($chenkgoods && $check == 1){
        //     $value = array('status'=>0,'mess'=>'已有商品,确认要铺货吗？');
        //     return json($value);
        // }

        Db::startTrans();
        try {
            $repeatGoodsName = [];
            $goodsDb         = db('goods');
            //取出一键铺货前商家商品ID集合
            $goodsIds = $goodsDb->where('shop_id', $shopId)->column('id');
            //取出产品库中商品
            $goodsData = $goodsDb->where($where)->where(['shop_id' => 1, 'is_recycle' => 0])->select();
            if ($goodsData) {
                $goodsIdata = [];
                foreach ($goodsData as $k => $v) {
                    //检查商品是否已经铺货
                    $goodsInfo = $goodsDb->where(['shop_id' => $shopId, 'related_goods_id' => $v['id']])->find();
                    if ($goodsInfo) {
                        $repeatGoodsName[] = $v['goods_name'];
                        continue;
                    }
                    $goodsIdata[$k]                     = $v;
                    $goodsIdata[$k]['shop_id']          = $shopId;
                    $goodsIdata[$k]['related_goods_id'] = $v['id'];
                    $goodsIdata[$k]['addtime']          = time();
                    if ($type == 0) {
                        $goodsIdata[$k]['shop_price']   = $v['shop_price'] + $num;
                        $goodsIdata[$k]['market_price'] = $v['market_price'] + $num + 1;
                    } elseif ($type == 1) {
                        $goodsIdata[$k]['shop_price']   = round($v['shop_price'] * ($num / 100 + 1), 2);
                        $goodsIdata[$k]['market_price'] = round($v['market_price'] * ($num / 100 + 1), 2) + 1;
                    }
                    $goodsIdata[$k]['onsale'] = $onsale;
                    unset($goodsIdata[$k]['id']);
                }

                $goodsModel    = new GoodsModel();
                $goodsArrChunk = array_chunk($goodsIdata, 1000);//将一个数组分割多个数组
                foreach ($goodsArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsModel->saveAll($v);
                }

                //取出一键铺货后商家商品ID集合
                $newGoodsIds = $goodsDb->where('shop_id', $shopId)->column('id');
                //取出差集
                $newGoodsIds     = array_diff($newGoodsIds, $goodsIds);
                $relatedGoodsIds = $goodsDb->where('id', 'in', $newGoodsIds)->column('related_goods_id');
                $newGoodsRes     = $goodsDb->where('id', 'in', $newGoodsIds)->select();

                //改些商品列表数组将产品库ID作为数组的key
                $goodsRes = [];
                foreach ($newGoodsRes as $k => $v) {
                    $goodsRes[$v['related_goods_id']] = $v;
                }

                //处理商品属性
                $goodsAttrDb   = Db::name('goods_attr');
                $goodsAttrData = $goodsAttrDb->where('goods_id', 'in', $relatedGoodsIds)->select();
                if ($goodsAttrData) {
                    $newGoodsAttrRes = [];
                    foreach ($goodsAttrData as $k => $v) {
                        $newGoodsAttrRes[$k]             = $v;
                        $newGoodsAttrRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsAttrRes[$k]['id']);
                    }
                    $goodsAttrModel    = new GoodsAttrModel();
                    $goodsAttrArrChunk = array_chunk($newGoodsAttrRes, 1000);//将一个数组分割多个数组
                    foreach ($goodsAttrArrChunk as $v) {
                        //此处批量插入数据操作
                        $goodsAttrModel->saveAll($v);
                    }
                }
                unset($goodsAttrData);
                unset($newGoodsAttrRes);
                unset($goodsAttrArrChunk);

                //处理商品可选参数信息表
                $goodsParamDb = Db::name('goods_param');
                $goodsParam   = $goodsParamDb->where('goods_id', 'in', $relatedGoodsIds)->select();
                if ($goodsParam) {
                    $newGoodsParamRes = [];
                    foreach ($goodsParam as $k => $v) {
                        $newGoodsParamRes[$k]             = $v;
                        $newGoodsParamRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsParamRes[$k]['id']);
                    }
                    $goodsParamModel    = new GoodsParamModel();
                    $goodsParamArrChunk = array_chunk($newGoodsParamRes, 1000);//将一个数组分割多个数组
                    foreach ($goodsParamArrChunk as $v) {
                        //此处批量插入数据操作
                        $goodsParamModel->saveAll($v);
                    }
                }
                unset($goodsParam);
                unset($newGoodsParamRes);
                unset($goodsParamArrChunk);

                //处理商品关联语言
                $goodsLangDb = Db::name('goods_lang');
                $goodsLang   = $goodsLangDb->where('goods_id', 'in', $relatedGoodsIds)->select();
                if ($goodsLang) {
                    $newGoodsLangRes = [];
                    foreach ($goodsLang as $k => $v) {
                        $newGoodsLangRes[$k]             = $v;
                        $newGoodsLangRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsLangRes[$k]['id']);
                    }
                    $goodsLangModel    = new GoodsLangModel();
                    $goodsLangArrChunk = array_chunk($newGoodsLangRes, 1000);//将一个数组分割多个数组
                    foreach ($goodsLangArrChunk as $v) {
                        //此处批量插入数据操作
                        $goodsLangModel->saveAll($v);
                    }
                }
                unset($goodsLang);
                unset($newGoodsLangRes);
                unset($goodsLangArrChunk);

                //处理商品图片
                $goodsPicDb     = Db::name('goods_pic');
                $goodsPic       = $goodsPicDb->where('goods_id', 'in', $relatedGoodsIds)->select();
                $newGoodsPicRes = [];
                foreach ($goodsPic as $k => $v) {
                    $newGoodsPicRes[$k]             = $v;
                    $newGoodsPicRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                    unset($newGoodsPicRes[$k]['id']);
                }
                $goodsPicModel    = new GoodsPicModel();
                $goodsPicArrChunk = array_chunk($newGoodsPicRes, 1000);//将一个数组分割多个数组
                foreach ($goodsPicArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsPicModel->saveAll($v);
                }
                unset($goodsPic);
                unset($newGoodsPicRes);
                unset($goodsPicArrChunk);

                //处理商品规格详情信息表
                $goodsOptionDb     = Db::name('goods_option');
                $goodsOption       = $goodsOptionDb->where('goods_id', 'in', $relatedGoodsIds)->select();
                $newGoodsOptionRes = [];
                if ($goodsOption) {
                    foreach ($goodsOption as $k => $v) {
                        $newGoodsOptionRes[$k]             = $v;
                        $newGoodsOptionRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        if ($type == 0) {
                            $newGoodsOptionRes[$k]['shop_price']   = $newGoodsOptionRes[$k]['shop_price'] + $num;
                            $newGoodsOptionRes[$k]['market_price'] = $newGoodsOptionRes[$k]['market_price'] + $num + 1;
                        } elseif ($type == 1) {
                            $newGoodsOptionRes[$k]['shop_price']   = round($newGoodsOptionRes[$k]['shop_price'] * ($num / 100 + 1),
                                2);
                            $newGoodsOptionRes[$k]['market_price'] = round($newGoodsOptionRes[$k]['market_price'] * ($num / 100 + 1),
                                2);
                        }

                        unset($newGoodsOptionRes[$k]['id']);
                    }
                }
                -
                $goodsOptionModel = new GoodsOptionModel();
                $goodsOptionArrChunk = array_chunk($newGoodsOptionRes, 1000);//将一个数组分割多个数组
                foreach ($goodsOptionArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsOptionModel->saveAll($v);
                }

                //处理商品规格
                $goodsSpecDb     = db('goods_spec');
                $goodsSpec       = $goodsSpecDb->where('goods_id', 'in', $relatedGoodsIds)->select();
                $newGoodsSpecRes = [];
                if ($goodsSpec) {
                    foreach ($goodsSpec as $k => $v) {
                        $newGoodsSpecRes[$k]             = $v;
                        $newGoodsSpecRes[$k]['goods_id'] = $goodsRes[$v['goods_id']]['id'];
                        unset($newGoodsSpecRes[$k]['id']);
                    }
                }
                $goodsSpecModel    = new GoodsSpecModel();
                $goodsSpecArrChunk = array_chunk($newGoodsSpecRes, 1000);//将一个数组分割多个数组
                foreach ($goodsSpecArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsSpecModel->saveAll($v);
                }
                unset($goodsSpec);
                unset($newGoodsSpecRes);
                unset($goodsSpecArrChunk);

                //处理商品规格项
                $goodsSpecItemDb          = db('goods_spec_item');
                $goodsSpecsIdsGoodsIds    = $goodsSpecDb->where('goods_id', 'in',
                    $relatedGoodsIds)->field('id,goods_id')->select();
                $newGoodsSpecsIdsGoodsIds = $goodsSpecDb->where('goods_id', 'in',
                    $newGoodsIds)->field('id,goods_id')->select();
                $goodsSpecsIds            = $goodsSpecDb->where('goods_id', 'in', $relatedGoodsIds)->column('id');

                $ids = [];
                foreach ($goodsSpecsIdsGoodsIds as $k => $v) {
                    $ids[$v['id']] = $newGoodsSpecsIdsGoodsIds[$k]['id'];
                }
                $newGoodsSpecItems = [];
                $goodsSpecItems    = $goodsSpecItemDb->where('spec_id', 'in', $goodsSpecsIds)->select();
                foreach ($goodsSpecItems as $k => $v) {
                    $newGoodsSpecItems[$k]            = $v;
                    $newGoodsSpecItems[$k]['spec_id'] = $ids[$v['spec_id']];
                    unset($newGoodsSpecItems[$k]['id']);
                }
                $goodsSpecItemModel    = new GoodsSpecItemModel();
                $goodsSpecItemArrChunk = array_chunk($newGoodsSpecItems, 1000);//将一个数组分割多个数组
                foreach ($goodsSpecItemArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsSpecItemModel->saveAll($v);
                    unset($v);
                }
                unset($goodsSpecItems);
                unset($newGoodsSpecItems);
                unset($goodsSpecItemArrChunk);


                //取出商品规格信息
                $spec   = [];
                $option = [];
                foreach ($newGoodsRes as $k => $v) {
                    $goodsSpecIds    = $goodsSpecDb->where('goods_id', $v['related_goods_id'])->column('id');
                    $newGoodsSpecIds = $goodsSpecDb->where('goods_id', $v['id'])->column('id');

                    $newGoodsSpecRes = $goodsSpecDb->where('goods_id', $v['id'])->select();

                    $itemIds    = $goodsSpecItemDb->where('spec_id', 'in', $goodsSpecIds)->column('id');
                    $newItemIds = $goodsSpecItemDb->where('spec_id', 'in', $newGoodsSpecIds)->column('id');

                    //取出规格详情信息
                    foreach ($newGoodsSpecRes as $k2 => $v2) {
                        $content = str_replace($itemIds, $newItemIds, $v2['content']);
                        $spec[]  = ['id' => $v2['id'], 'content' => $content];
//                        $goodsSpecDb->where('id',$v2['id'])->update(['content'=>$content]);
                        $goodsSpec = Db::name("goods_option")->where(['goods_id' => $v2['goods_id']])->select();
                        foreach ($goodsSpec as $k1 => $v1) {
                            $specs = str_replace($itemIds, $newItemIds, $v1['specs']);
//                            $goodsOptionDb->where('id',$v1['id'])->update(['specs'=>$specs]);
                            $option[] = ['id' => $v1['id'], 'specs' => $specs];
                        }
                    }
                }

                $specArrChunk = array_chunk($spec, 1000);//将一个数组分割多个数组
                foreach ($specArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsSpecModel->isUpdate()->saveAll($v);
                    unset($v);
                }

                $optionArrChunk = array_chunk($option, 1000);//将一个数组分割多个数组
                foreach ($optionArrChunk as $v) {
                    //此处批量插入数据操作
                    $goodsOptionModel->isUpdate()->saveAll($v);
                    unset($v);
                }
            }
            Db::commit();
            if (!empty($repeatGoodsName) && !empty(input('post.goods_id'))) {
                $value = [
                    'status' => 1,
                    'mess'   => '共'.(count($goodsIdss) - count($repeatGoodsName)).'件商品铺货成功'.count($repeatGoodsName).'件商品已存在、无法再次铺货！'.implode(' | ',
                            $repeatGoodsName),
                ];
            } else {
                $value = ['status' => 2, 'mess' => '铺货成功'];
            }

        } catch (\Exception $e) {
            echo $e->getMessage();
            Db::rollback();
            $value = ['status' => 0, 'mess' => '操作失败'];
            dump($e->getMessage());
            die;
        }

        return json($value);
    }

}
