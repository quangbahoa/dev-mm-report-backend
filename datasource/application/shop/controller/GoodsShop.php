<?php

namespace app\shop\controller;

use app\Service\CategoryService;
use app\Service\GoodsDiscountService;
use app\Service\GoodsService;
use think\Db;
use think\Exception;
use think\Lang;
use think\Validate;

class GoodsShop extends Common
{

    public function lst()
    {
        $shopId = session('shopsh_id');
        $user   = Db::name('user')->where('shop_id', $shopId)->find();
        if (empty($user)) {
            return $this->fetch('purchase/power');
        }

        $query = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id = b.id')
            ->field('a.*,b.goods_name,b.thumb_url,b.hasoption')
            ->where('a.shop_id', $shopId)
            ->where('a.type', 1)
            ->order(['a.status' => 'asc', 'a.id' => 'desc']);

        $filter = (int)input('filter');
        if (!in_array($filter, [1, 2, 3])) {
            $filter = 3;
        }

        if ($filter !== 3) {

            $query->where('a.status', $filter);
        }

        if (($keyword = trim((string)input('keyword'))) !== '') {
            $query->where('b.goods_name', 'like', "%{$keyword}%");
        }
        $all_cate = Db::name('category')->field('id,cate_name,pid,level')->where(['is_show'=>1])->order('sort asc')->select();
        if (($cate_id = (int)input('cate_id')) !== 0) {
            //所有分类
            $this->assign('cate_id', $cate_id);
            $search_cid = get_all_child($all_cate, $cate_id);
            $query->where(function ($query) use ($search_cid, $cate_id) {
                $query->where('b.cate_id', 'in', $search_cid)
                    ->whereOr('b.cate_id', $cate_id);
            });
        }
        $GoodsService = new GoodsService();
        $list = $query->paginate(10, false, ['query' => request()->param()])
            ->each(function ($item)use ($GoodsService,$shopId) {
                $item['has_discount'] = GoodsDiscountService::hasDiscount($item['goods_id']);
                if ($item['hasoption'] == 1) {
                    $item = $GoodsService->showPriceMinAndMaxForShop($item,$shopId,true);
                }
                return $item;
            });
        $page = $list->render();
        //商家经营类目
        $cid     = Db::name('shop_management')->where('shop_id', '=', $shopId)->column('cate_id');
        $categoryService = new CategoryService();
        $cid = $categoryService->autoExtendData($all_cate, $cid); //如果bbcb增加新分类不会自动同步到这个店铺，解决这个问题
        $cateres = Db::name('category')
            ->field('id,cate_name,pid')
            ->where('id', 'in', $cid)
            ->order('sort asc')
            ->select();
        $cateres = array_map(function ($item) {
            $item['cate_name'] = getCateLangName($item['id'], lang::range());
            return $item;
        }, $cateres);
        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', (int)input('page') ?: 1);
        $this->assign('filter', $filter);
        $this->assign('keyword', $keyword ?: '');
        $this->assign('cateres', recursive($cateres));

        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }

        return $this->fetch('lst');
    }

    //选品库挑选商品列表
    public function goods()
    {
        $shopId = session('shopsh_id');
        $user   = Db::name('user')->where('shop_id', $shopId)->find();
        if (empty($user)) {
            return $this->fetch('purchase/power');
        }

        $query = Db::name('goods')->alias('a')
            ->join('sp_category b', 'a.cate_id = b.id', 'LEFT')
            ->field('a.id,a.goods_name,a.thumb_url,a.market_price,a.shop_price,a.min_price,a.max_price,b.cate_name,b.id as cate_id')
            ->where('a.shop_id', 0)
            ->where('a.is_recycle', 0)
            ->order('a.id desc');

        // 过滤已经选择商品
        $goodsShopIds = Db::name('goods_shop')->where('shop_id', $shopId)->column('goods_id');
        $query->where('a.id', 'not in', $goodsShopIds);

        // 关键字
        if (input('keyword') != '') {
            $this->assign('keyword', input('keyword'));
            $query->where('a.goods_name', 'like', '%' . trim(input('keyword')) . '%');
        }
        //所有分类
        $all_cate = Db::name('category')->where(['is_show'=>1])->field('id,cate_name,pid,level')->order('sort asc')->select();

        //商家经营类目
        $cid = Db::name('shop_management')->where('shop_id', '=', $shopId)->column('cate_id');
        $categoryService = new CategoryService();
        $cid = $categoryService->autoExtendData($all_cate, $cid); //如果bbcb增加新分类不会自动同步到这个店铺，解决这个问题

        if (input('cate_id') > 0) {

            $this->assign('cate_id', input('cate_id'));
            $search_cid = get_all_child($all_cate, input('cate_id'));
            $query->where(function ($query) use ($search_cid) {
                $query->where('a.cate_id', 'in', $search_cid)
                    ->whereOr('a.cate_id', (int)input('cate_id'));
            });
            // $where['a.cate_id'] = ['in',$search_cid];
        } else {
            $query->where('a.cate_id', 'in', $cid);
            // $where['a.cate_id'] = ['in',$cid];
        }
        $GoodsService = new GoodsService();
        $list = $query->paginate(25, false, ['query' => request()->param()])->each(function ($item) {
            $item['cate_name'] = getCateLangName($item['cate_id'], lang::range());
            return $item;
        })->each(function ($v) use ($GoodsService) {
            if ($v['hasoption'] == 1) {
                $v = $GoodsService->onlyBbcbPrice($v);
            }
            return $v;
        });
        $page = $list->render();

        $cateres = Db::name('category')
            ->field('id,cate_name,pid')
            ->where('id', 'in', $cid)
            ->order('sort asc')
            ->select();

        $cateres = array_map(function ($item) {
            $item['cate_name'] = getCateLangName($item['id'], lang::range());
            return $item;
        }, $cateres);

        $this->assign('list', $list);
        $this->assign('page', $page);
        $this->assign('pnum', (int)input('page') ?: 1);
        $this->assign('cateres', recursive($cateres));

        if (request()->isAjax()) {
            return $this->fetch('goods_shop/goods/ajaxpage');
        }

        return $this->fetch('goods_shop/goods/lst');
    }

    //增加挑选商品
    public function add()
    {
        $shopId = session('shopsh_id');
        $id     = request()->post()['id'];

        if (!is_array($id)) {
            $ids[] = $id;
        } else {
            $ids = $id;
        }
        // 启动事务
        Db::startTrans();
        try {
            foreach ($ids as $v) {
                if (empty($v)) {
                    continue;
                }
                $goods_shop = Db::name('goods_shop')->where(['goods_id' => $v, 'shop_id' => $shopId])->find();
                if (!$goods_shop) {
                    $goods_info = Db::name('goods')->where('id', $v)->find();
                    Db::name('goods_shop')->insert([
                        'goods_id'                      => $v,
                        'shop_id'                       => $shopId,
                        'price'                         => $goods_info['max_price'],
                        // 'status'                        => 2,
                        'status'                        => 1, // 默认上架
                        'type'                          => 1,
                        'free_delivery_opened'          => 0,
                        'free_delivery_threshold_price' => null,
                    ]);

                    $goods_shop_id = Db::getLastInsID();

                    //是否多规格商品
                    if ($goods_info['hasoption'] > 0) {
                        $option = Db::name('goods_option')->where('goods_id', $v)->select();
                        if (count($option) > 0) {
                            $arr = [];
                            foreach ($option as $vv) {
                                $arr[] = [
                                    'goods_shop_id' => $goods_shop_id,
                                    'goods_id'      => $v,
                                    'option_id'     => $vv['id'],
                                    'shop_id'       => $shopId,
                                    'price'         => $vv['max_price'],
                                    'status'        => 1, // 默认上架
                                    'type'          => 1,
                                ];
                            }
                            Db::name('goods_option_shop')->insertAll($arr);
                        }
                    }
                } else {
                    throw new Exception('该商品已经添加【' . $v . '】');
                }
            }
            //提交事务
            Db::commit();
            return ['code' => 1, 'msg' => lang('添加成功')];
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            return ['code' => 0, 'msg' => $e->getMessage()];
        }
    }

    public function edit()
    {
        if (input('id')) {
            $goodss = Db::name('goods')->where('id', input('id'))->find();
            if ($goodss) {
                // $goodss['shop_price'] = Db::name('goods_shop')
                //     ->where(['goods_id'=>input('id'),'shop_id'=>session('shopsh_id')])
                //     ->value('price');
                // 获取 分类名称
                // 获取 分类名称
                $goodss['cate_name'] = (string)(function($cate_id) {
                    $cate_name = (string)Db::name('category')->where('id', $cate_id)->value('cate_name');
                    switch (Lang::range()) {
                        case 'zh-cn':
                            $cate_name = (string)Db::name('category_lang')->where('cate_id', $cate_id)->where('lang_id', 1)->value('cate_name') ?: $cate_name;
                            break;
                        case 'en-us':
                            $cate_name = (string)Db::name('category_lang')->where('cate_id', $cate_id)->where('lang_id', 2)->value('cate_name') ?: $cate_name;
                            break;
                        case 'vnm':
                            $cate_name = (string)Db::name('category_lang')->where('cate_id', $cate_id)->where('lang_id', 12)->value('cate_name') ?: $cate_name;
                            break;
                    }
                    return $cate_name;
                })($goodss['cate_id']);
                // 获取 品牌名称
                $goodss['brand_name'] = (string)Db::name('brand')->where('id', $goodss['brand_id'])->value('brand_name');

                // 获取goods_shop表数据
                $goodsShop = Db::name('goods_shop')
                    ->where('goods_id', $goodss['id'])
                    ->where('shop_id', session('shopsh_id'))
                    ->find();
                if ($goodsShop !== null) {
                    $goodss['shop_price']                    = $goodsShop['price'];
                    $goodss['free_delivery_opened']          = $goodsShop['free_delivery_opened'] ?? 0;
                    $goodss['free_delivery_threshold_price'] = $goodsShop['free_delivery_threshold_price'] ?? 0.00;
                } else {
                    $goodss['shop_price']                    = null;
                    $goodss['free_delivery_opened']          = 0;
                    $goodss['free_delivery_threshold_price'] = 0.00;
                }
                $langs      = Db::name('lang')->alias('a')
                    ->join('country b', 'a.id=b.lang_id')
                    ->where(['b.checked' => 1])
                    ->field('a.*')
                    ->order('b.id asc')
                    ->select();
                $goodsLangs = Db::name('goods_lang')->where('goods_id', $goodss['id'])->select();
                $cateres    = Db::name('category')->field('id,cate_name,tjgd,pid')->order('sort asc')->select();
                $brandres   = Db::name('brand')->where('find_in_set(' . $goodss['cate_id'] . ',cate_id_list)')->field('id,brand_name')->select();
                $goodpicres = Db::name('goods_pic')->where('goods_id', input('id'))->order('sort asc')->select();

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
                        $html    .= '<th>' . $specs[$i]['title'] . '</th>';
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

                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">' . lang('库存') . '</div><div class="input-group"><input type="text" class="form-control input-sm option_marketprice_all" disabled  VALUE=""/></div></div></th>';
                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">' . lang('市场价格') . '</div><div class="input-group"><input type="text" class="form-control input-sm option_marketprice_all" disabled  VALUE=""/></div></div></th>';
                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">' . lang('最低售价') . '</div><div class="input-group"><input type="text" class="form-control input-sm option_minprice_all" disabled VALUE=""/></div></div></th>';
                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">'. lang('最高售价') . '</div><div class="input-group"><input type="text" class="form-control input-sm option_maxprice_all" disabled VALUE=""/></div></div></th>';
                    $html .= '<th><div class=""><div style="padding-bottom:10px;text-align:center;">'. lang('销售价格'). '</div><div class="input-group"><input type="text" class="form-control input-sm option_productprice_all"  VALUE=""/><span class="input-group-addon"><a href="javascript:;" class="fa fa-angle-double-down" title="'. lang('批量设置') . '" onclick="setCol(\'option_productprice\');"></a></span></div></div></th>';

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
                                $h[$m][$j] = ['html' => '<td class=\'full\' rowspan=\'' . $rowspan . '\'>' . htmlspecialchars($specs[$m]['items'][$kid]['title']) . '</td>', 'id' => htmlspecialchars($specs[$m]['items'][$kid]['id'])];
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
                        $val = ['id' => '', 'title' => '', 'stock' => '', 'productprice' => '', 'marketprice' => '', 'weight' => '', 'virtual' => ''];

                        foreach ($options as $o) {
                            if ($ids === $o['specs']) {
                                $val['productprice'] = Db::name('goods_option_shop')->where('shop_id', session('shopsh_id'))->where('option_id', $o['id'])->value('price');
                                unset($temp);
                                break;
                            }
                        }

                        $hh .= '<input data-name="option_id_' . htmlspecialchars($ids) . '"  type="hidden" class="form-control option_id option_id_' . htmlspecialchars($ids) . '" value="' . htmlspecialchars($o['id']) . '"/>';
                        $hh .= '<td><input disabled data-name="option_stock_' . htmlspecialchars($ids) . '" type="text" class="form-control option_stock option_stock_' . htmlspecialchars($ids) . '" " value="' . htmlspecialchars($o['stock']) . '"/></td>';
                        $hh .= '<td><div class="input-group"><div class="input-group-addon">₫</div><input   disabled data-name="option_marketprice_' . htmlspecialchars($ids) . '" type="text" class="form-control option_marketprice option_marketprice_' . htmlspecialchars($ids) . '" " value="' . htmlspecialchars($o['market_price']) . '"/></div></td>';
                        $hh .= '<td><div class="input-group"><div class="input-group-addon">₫</div><input   disabled data-name="option_minprice_' . htmlspecialchars($ids) . '" type="text" class="form-control option_minprice option_minprice_' . htmlspecialchars($ids) . '" " value="' . htmlspecialchars($o['min_price']) . '"/></div></td>';
                        $hh .= '<td><div class="input-group"><div class="input-group-addon">₫</div><input   disabled data-name="option_maxprice_' . htmlspecialchars($ids) . '" type="text" class="form-control option_maxprice option_maxprice_' . htmlspecialchars($ids) . '" " value="' . htmlspecialchars($o['max_price']) . '"/></div></td>';
                        $hh .= '<td><div class="input-group"><div class="input-group-addon">₫</div><input  data-name="option_productprice_' . htmlspecialchars($ids) . '" type="text" class="form-control option_productprice option_productprice_' . htmlspecialchars($ids) . '" " value="' . htmlspecialchars($val['productprice']) . '"/></div></td>';
                        $hh .= '</tr>';

                        ++$i;
                    }

                    $html .= $hh;
                    $html .= '</table>';

                }
                $this->assign('html', $html);
                $this->assign('allspecs', $allspecs);

                if (input('s')) {
                    $this->assign('search', input('s'));
                }

                $this->assign('pnum', input('page'));
                $this->assign('filter', input('filter'));

                $icon       = Db::name('goods_icon')->where('status', 1)->select();
                $goods_icon = Db::name('goods_shop')
                    ->where(['shop_id' => session('shopsh_id'), 'goods_id' => input('id')])
                    ->find();

                if (input('cate_id')) {
                    $this->assign('cate_id', input('cate_id'));
                }
                $GoodsService = new GoodsService();
                $goodss['goods_id'] = $goodss['id'];
                $goodss = $GoodsService->showBbcbShopPriceByShop($goodss, session('shopsh_id'));

                $this->assign('langs', $langs);
                $this->assign('goodsLangs', $goodsLangs);
                $this->assign('cateres', recursive($cateres));
                $this->assign('brandres', $brandres);
                $this->assign('icon', $icon);
                $this->assign('goods_icon', $goods_icon);
                $this->assign('goodpicres', $goodpicres);
                $this->assign('goodss', $goodss);
                $this->assign('item', $goodss);
                return $this->fetch('post');
            } else {
                $this->error(lang('找不到相关信息'));
            }
        } else {
            $this->error(lang('缺少参数'));
        }
    }

    //批量上下架
    public function batchOnsale()
    {
        $data   = input('get.');
        $shopId = session('shopsh_id');
        if ($data['type'] == 1) {
            $typeMess = lang('上架');
            $status   = 1;
        } else {
            $typeMess = lang('下架');
            $status   = 2;
        }
        if (!empty($data['ids']) && is_array($data['ids'])) {
            $goods       = Db::name('goods_shop')
                ->where('id', 'in', $data['ids'])
                ->where('shop_id', $shopId)
                ->select();
            $data['ids'] = array_filter($data['ids']);

            if ($status == 2) {
                //最小上架数量
                $min = get_config_value('shop_min_goods');
                //商家当前上架数量
                $count_goods = Db::name('goods_shop')->whereNotIn('id', $data['ids'])->where(['shop_id' => $shopId, 'status' => 1, 'type' => 1])->count();
                if ($count_goods < $min) {
                    return json(['status' => 0, 'mess' => lang('商品上架数量不能低于') . $min]);
                }
            }
            if (count($data['ids']) == count($goods)) {
                // 启动事务
                Db::startTrans();
                try {
                    Db::name('goods_shop')->whereIn('id', $data['ids'])->update(['status' => $status]);
                    // 提交事务
                    Db::commit();
                    ys_admin_logs('商品批量' . $typeMess, 'goods_shop', $data['ids']);
                    $value = ['status' => 1, 'mess' => lang('批量') . $typeMess . lang('成功')];
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    $value = ['status' => 0, 'mess' => $typeMess . lang('失败')];
                }
            } else {
                $value = ['status' => 0, 'mess' => lang('找不到相关信息')];
            }
        } else {
            $value = ['status' => 0, 'mess' => lang('未选中任何数据')];
        }
        return json($value);
    }

    public function post()
    {
        if (request()->isPost()) {
            $validate = new Validate([
                'free_delivery_opened'          => 'in:0,1',
                'free_delivery_threshold_price' => 'requireIf:free_delivery_opened,1|number',
            ], [
                'free_delivery_opened.in'                 => lang('免费配送开关参数错误'),
                'free_delivery_threshold_price.requireIf' => lang('请填写免费配送金额'),
                'free_delivery_threshold_price.number'    => lang('免费配送金额必须为数字'),
                // 'free_delivery_threshold_price.egt' => '免费配送金额需大于0',
            ]);
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);
            // 验证免费配送金额
            if (input('post.free_delivery_opened') == 1 && input('post.free_delivery_threshold_price') <= 0) {
                return json(['status' => 0, 'mess' => lang('免费配送金额需大于0')]);
            }

            $where['goods_id'] = input('post.id');
            $where['shop_id']  = session('shopsh_id');

            $option = json_decode(input('post.optionArray'), true);
            if (empty($option['option_productprice'])) {//单规格
                //价格必须在平台设置范围内
                $price = Db::name('goods')->field('min_price,max_price')
                    ->where('id', input('post.id'))->find();
                if (input('post.shop_price') < $price['min_price'] || input('post.shop_price') > $price['max_price']) {
                    return json(['status' => 0, 'mess' => lang('价格设置范围需在') . $price['min_price'] . '~' . $price['max_price']]);
                }

                Db::name('goods_shop')->where($where)->update(['price' => input('post.shop_price')]);
            } else {//多规格
                $goods_shop_id = Db::name('goods_shop')
                    ->where('shop_id', session('shopsh_id'))
                    ->where('goods_id', input('post.id'))
                    ->value('id');

                foreach ($option['option_productprice'] as $k => $v) {
                    //价格必须在平台设置范围内
                    $price = Db::name('goods_option')->field('min_price,max_price')
                        ->where('id', $option['option_id'][$k])->find();
                    if ($v < $price['min_price'] || $v > $price['max_price']) {
                        return json(['status' => 0, 'mess' => lang('价格设置范围需在') . $price['min_price'] . '~' . $price['max_price']]);
                    }

                    $re = Db::name('goods_option_shop')
                        ->where($where)
                        ->where('option_id', $option['option_id'][$k])
                        ->find();
                    if ($re) {
                        Db::name('goods_option_shop')
//                            ->where($where)
//                            ->where('option_id',$option['option_id'][$k])
                            ->where('id', $re['id'])
                            ->update(['price' => $v]);
                    } else {
                        Db::name('goods_option_shop')->insert([
                            'goods_shop_id' => $goods_shop_id,
                            'goods_id'      => input('post.id'),
                            'option_id'     => $option['option_id'][$k],
                            'shop_id'       => session('shopsh_id'),
                            'price'         => $v,
                            'status'        => 1,
                            'type'          => 1,
                        ]);
                    }
                }
            }

            // 更新商品免运费
            Db::name('goods_shop')
                ->where($where)
                ->update([
                    'free_delivery_opened'          => input('post.free_delivery_opened'),
                    'free_delivery_threshold_price' => input('post.free_delivery_threshold_price'),
                ]);

            //商品icon
            if (input('post.')['icon']) {
                $icon = input('post.')['icon'];
                sort($icon);
                $icon_str = implode(',', $icon);
                Db::name('goods_shop')->where($where)->update(['icon_id' => $icon_str]);
            }

            //更新商品最低价
            (new GoodsService())->setMinPriceShow(input('post.id'));

            //更新店铺的商品最低价
            $goods = Db::name('goods')->where("id", input('post.id'))->find();
            if ($goods['hasoption'] == 1) { //多规格
                $minPrice = Db::name('goods_option_shop')
                    ->where('shop_id', session('shopsh_id'))
                    ->where("goods_id", input('post.id'))
                    ->min("price");
                if (!empty($minPrice) && $minPrice > 0) {
                    Db::name('goods_shop')
                        ->where($where)->update(['min_price_show' => $minPrice]);
                }
            } else {
                Db::name('goods_shop')
                    ->where($where)->update(['min_price_show' => input('post.shop_price')]);
            }

            return json(['status' => 1, 'mess' => lang('修改成功')]);
        }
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
                $goodsShop = Db::name('goods_shop')
                    ->where('id', $id)
                    ->where('shop_id', $shopId)
                    ->find();
                if ($goodsShop) {
                    if ($name == 'status') {
                        $status = 2;
                        if ($value == 1) {
                            $status = 1;
                        }
                        if ($status == 2) {
                            //最小上架数量
                            $min = get_config_value('shop_min_goods');
                            //商家当前上架数量
                            $count_goods = Db::name('goods_shop')->where('id', '<>', $id)->where(['shop_id' => $shopId, 'status' => 1, 'type' => 1])->count();
                            if ($count_goods < $min) {
                                return json(['status' => 0, 'mess' => lang('商品上架数量不能低于') . $min]);
                            }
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
                                return json(['status' => 0, 'mess' => lang('未设置分销比例')]);
                            }
                        }
                    }

                    $data[$name]     = $status;
                    $data['shop_id'] = $shopId;
                    $data['id']      = $id;
                    Db::name('goods_shop')->update($data);
                    if ($name == 'status') {
                        $good=Db::name('goods')->where('id',$goodsShop['goods_id'])->find();

                        if($good['hasoption']==1){
                            $good['goods_id']=$good['id'];
                            $GoodsService = new GoodsService();
                            $showPriceMinAndMaxByShop = $GoodsService->showPriceMinAndMaxByShopNoStatus($good, $shopId,true);

                            if(!empty($showPriceMinAndMaxByShop['shop_price']) && $showPriceMinAndMaxByShop['shop_price']>0){
                                Db::name('goods_shop')->where(['shop_id' => $shopId, 'goods_id' => $good['id']])->update(['min_price_show' => $showPriceMinAndMaxByShop['shop_price']]);
                            }
                        }
                        Db::name('goods_option_shop')->where(['shop_id' => $shopId, 'goods_id' => $good['id']])->update(['status' => $status]);

                    }
                    $result = ['status' => 1, 'mess' => lang('操作成功')];
                } else {
                    $result = ['status' => 0, 'mess' => lang('找不到该商品')];
                }
            } else {
                $result = ['status' => 0, 'mess' => lang('参数错误')];
            }
        } else {
            $result = ['status' => 0, 'mess' => lang('参数错误')];
        }
        return json($result);
    }

    public function del()
    {
        //最小上架数量
        $min = get_config_value('shop_min_goods');
                                                                                                                                                                                                                                                                                                                                                                          //商家当前上架数量
        $count_goods = Db::name('goods_shop')->where('goods_id', '<>', input('get.id'))->where(['shop_id' => session('shopsh_id'), 'status' => 1, 'type' => 1])->count();
        if ($count_goods < $min) {
            return json(['status' => 0, 'mess' => lang('商品上架数量不能低于') . $min]);
        }


        $where = [
            'goods_id' => input('get.id'),
            'shop_id'  => session('shopsh_id'),
        ];
        Db::name('goods_shop')->where($where)->delete();
        Db::name('goods_option_shop')->where($where)->delete();
        //购物车一并删除
        Db::name('cart')->where($where)->delete();
        return json(['status' => 1, 'mess' => lang('删除成功')]);
    }

    public function stockUp()
    {
        $shopId  = session('shopsh_id');
        // $lang_id = 12;
        // if (input('get.lang') == 'english') {
        //     $lang_id = 2;
        // }
        $lang_id = Lang::range() == 'en-us' ? 2 : 12;

        if (!request()->isPost()) {
            $goods_id  = input('goods_id');
            $discount  = GoodsDiscountService::getGoodsDiscountByGoodsId($goods_id);
            $goodsLang = Db::name('goods_lang')->where('goods_id', $goods_id)->where('lang_id', $lang_id)->find();
            $goods     = Db::name('goods')->where('id', $goods_id)->find();
            $option    = Db::name('goods_option')->where('goods_id', $goods_id)->select();
            if (count($option) == 0) {
                $option[] = [
                    'id'         => 0,
                    'shop_price' => $goods['shop_price'],
                    'title'      => lang('默认'),
                    'stock'      => $goods['total'],
                ];
            }

            // 商家余额
            $shop_balance = Db::name('shop_wallet')->where('shop_id', $shopId)->value('total_balance');
            // 是否设置商家支付密码
            $has_shop_pay_pwd = (string)Db::name('shop_admin')->where('shop_id', $shopId)->value('paypwd') !== '';
            ['balance' => $user_balance, 'paypwd' => $user_pay_pwd] = Db::name('user')->where('shop_id', $shopId)->field(['balance', 'paypwd'])->find();
            $has_user_pay_pwd = (string)$user_pay_pwd !== '';
            unset($user_pay_pwd);

            $recovery_time = GoodsDiscountService::getRecoveryTimeConfig();

            $this->assign([
                'goods_id'         => $goods_id,
                'discount'         => $discount,
                'goods_lang'       => $goodsLang,
                'goods'            => $goods,
                'option'           => $option,
                'shop_balance'     => $shop_balance,
                'has_shop_pay_pwd' => $has_shop_pay_pwd,
                'user_balance'     => $user_balance,
                'has_user_pay_pwd' => $has_user_pay_pwd,
                'recovery_time'    => $recovery_time,
            ]);
            return $this->fetch();
        }
    }

    public function getGoodsDiscount()
    {
        $goodsId  = input('goods_id');
        $discount = GoodsDiscountService::getGoodsDiscountByGoodsId($goodsId);
        return api_return($discount);
    }
}
