<?php

namespace app\shop\controller;

use app\shop\model\Delivery as DeliveryModel;
use app\Service\CategoryService;
use think\Db;
use think\Lang;

class Delivery extends Common
{
    public function lst()
    {
        $deliveryModel = new DeliveryModel();
        $list = $deliveryModel;

        $keyword = input('keyword');
        if (!empty($keyword)){
            $cid = Db::name('country')->where('country_bname','like','%'.$keyword.'%')->column('id');
            if (!empty($cid)){
                $list = $list->where('cid','in',$cid);
            }
        }

        $cate_id = input('cate_id');
        if(!empty($cate_id)){
            $list = $list->where('cate',$cate_id);
        }

        // $lang_id = 12;
        // if(input('get.lang')=='english')
        //     $lang_id = 2;

        $lang_id = $this->getLangId();

        $list = $list->where('shop_id',session('shopsh_id'))
            ->order('sort DESC,id DESC')
            ->paginate(10, false, ['query' => request()->param()])
            ->each(function ($v) use ($lang_id){
                $v->cname = Db::name('country')->where('id',$v->cid)->value('country_bname');
                $v->province_name = Db::name('province')->where('id',$v->pid)->value('pro_name');
//                $v->cate_name = Db::name('category')->alias('a')
//                    ->join('category_lang c','a.id=c.cate_id and c.lang_id='.$lang_id)
//                    ->where('a.id',$v->cate_id)
//                    ->value('c.cate_name');
//                $v->cate_name_second = Db::name('category')->alias('a')
//                    ->join('category_lang c','a.id=c.cate_id and c.lang_id='.$lang_id)
//                    ->where('a.id',$v->second_cate_id)
//                    ->value('c.cate_name');
                $v->pathShow = (int)$v->cate === 0 ?
                    \lang('所有分类')
                    : (new CategoryService())->pathShow($v->cate, $lang_id);
                return $v;
            });
        $cateres = Db::name('category')
            ->field('id,cate_name,pid')
            ->order('sort asc')
            ->select();
        $cateres = array_map(function ($item) {
            $item['cate_name'] = getCateLangName($item['id'], lang::range());
            return $item;
        }, $cateres);
        $return =[
            'pnum'    => (int)input('pnum')?:1,
            'page'    => $list->render(),
            'list'    => $list,
            'keyword' => $keyword,
            'cateres' => recursive($cateres),
        ];
        if (!empty($cate_id)) {
            $return['cate_id'] = $cate_id;
        }
        $this->assign($return);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch('lst');
        }
    }


    public function add()
    {
        if (request()->isPost()) {
            $data = input('post.');
            $result = $this->validate($data, 'Delivery');
            if (true !== $result) {
                return json(array('status' => 0, 'mess' => $result));
            }
            if (empty($data['pid'])) {
                return json(array('status' => 0, 'mess' => lang('请选择省份')));
            }
            $pids = array_filter(explode(',', $data['pid']));
            foreach ($pids as $pid) {
                if (empty($data['cate'])) {
                    $delivery = Db::name('delivery')->where([
                        'shop_id' => session('shopsh_id'), 'cid' => $data['cid'], 'pid' => $pid, 'cate' => 0
                    ])->find();
                    if ($delivery) {
                        return json(array('status' => 0, 'mess' => lang('该地区不区分分类已经添加过运费了')));
                    }
                } else {
                    $delivery = Db::name('delivery')->where([
                        'shop_id' => session('shopsh_id'), 'cid' => $data['cid'], 'pid' => $pid, 'cate' => $data['cate']
                    ])->find();

                    if ($delivery) {
                        return json(array('status' => 0, 'mess' => '该地区和分类已经添加过运费了'));
                    }
                }
            }

            try {
                Db::startTrans();
                $add = ['first_price' => $data['first_price'], 'next_price' => $data['next_price'], 'shop_id' => session('shopsh_id'), 'cid' => $data['cid']];
                if (empty($data['cate'])) {
                    $add['cate'] = 0;
                }else{
                    $add['cate'] = $data['cate'];
                }
                foreach ($pids as $pid) {
                    $add['pid'] = $pid;
                    Db::name('delivery')->insertGetId($add);
                }
                Db::commit();
            } catch (\Exception $e) {
                log::info($e->getTraceAsString());
                return json(array('status' => 0, 'mess' => lang('添加失败')));
            }
            return json(array('status' => 1, 'mess' => lang('添加成功')));
        }

        $country = Db::name('country')->where(['checked'=>1])->field('id,country_cname,country_bname')->select();

        $lang_id = $this->getLangId();
//        if ($lang_id > 0) {
//            $cateres = Db::name('category category')
//                ->join('category_lang lang', 'category.id=lang.cate_id', 'LEFT')
//                ->join('manage_cate manage', 'category.id=manage.cate_id', 'LEFT')
//                ->field('category.id,lang.cate_name,category.tjgd,category.pid')
//                ->where('category.pid', 0)
//                ->where('lang.lang_id', $lang_id)
//                ->where('manage.shop_id', session('shopsh_id'))
//                ->where('manage.checked', 1)
//                ->order('category.sort asc')
//                ->select();
//        } else {
//            $cateres = Db::name('category category')
//                ->join('manage_cate manage', 'category.id=manage.cate_id', 'LEFT')
//                ->field('category.id,category.cate_name,category.tjgd,category.pid')
//                ->where('category.pid', 0)
//                ->where('manage.shop_id', session('shopsh_id'))
//                ->where('manage.checked', 1)
//                ->order('category.sort asc')
//                ->select();
//        }

        $categoryService=New CategoryService();
        $shopCate = $categoryService->shopCate(session('shopsh_id'), $lang_id);

        $this->assign('country', $country);
        //$this->assign('cateres', recursive($cateres));
        $this->assign('shopCate', $shopCate);
        return $this->fetch();
    }

    public function edit()
    {
        $deliveryModel = new DeliveryModel();
        if (request()->isPost()) {
            $data = input('post.');
            $result = $this->validate($data, 'Delivery');
            if (true !== $result) {
                return json(array('status' => 0, 'mess' => $result));
            }

            if (empty($data['pid'])){
                return json(array('status' => 0, 'mess' => '请选择省份'));
            }

            $delivery = Db::name('delivery')->where([
                'shop_id' => session('shopsh_id'), 'cid' => $data['cid'], 'pid' => $data['pid'],
                'cate' => $data['cate']
                , 'id' => ['neq', $data['id']]
            ])->find();
            if ($delivery) {
                return json(array('status' => 0, 'mess' => '该地区和分类已经添加过运费了'));
            }

            $delivery = Db::name('delivery')->where([
                'shop_id' => session('shopsh_id'), 'cid' => $data['cid'], 'pid' => $data['pid'],
                'cate' => 0
                , 'id' => ['neq', $data['id']]
            ])->find();
            if ($delivery) {
                return json(array('status' => 0, 'mess' => '该地区不区分分类已经添加过运费了'));
            }

            $deliveryModel
                ->where('shop_id', session('shopsh_id'))
                ->where('id', $data['id'])
                ->update($data);

            return json(array('status' => 1, 'mess' => '编辑成功'));
        }
        $country = Db::name('country')->where(['checked'=>1])->field('id,country_cname,country_bname')->select();

        $id = input('id');
        $info = $deliveryModel->where('id', $id)->find();
        $province = Db::name('province')->where('cid',$info->cid)->field('id,pro_name')->select();
        // $lang_id = 12;
        // if(input('get.lang')=='english')
        //     $lang_id = 2;
        $lang_id = $this->getLangId();

//        $cateres = Db::name('category')->alias('a')
//            ->join('manage_cate b','a.id=b.cate_id and b.shop_id='.session('shopsh_id'))
//            ->join('category_lang c','a.id=c.cate_id and c.lang_id='.$lang_id)
//            ->field('a.id,c.cate_name,a.tjgd,a.pid')
//            ->where('a.pid',0)
//            ->where('b.checked',1)
//            ->order('a.sort asc')
//            ->select();
//        $cateres_second = Db::name('category')->alias('a')
//            ->join('category_lang c','a.id=c.cate_id and c.lang_id='.$lang_id)
//            ->field('a.id,c.cate_name,a.tjgd,a.pid')
//            ->where('a.pid',$info['cate_id'])
//            ->order('a.sort asc')
//            ->select();
        $categoryService=New CategoryService();
        $shopCate=$categoryService->shopCate(session('shopsh_id'),$lang_id);
        $this->assign([
            'info' => $info,
            'country' => $country,
            'province'=>$province,
//            'cateres'=>recursive($cateres),
//            'cateres_second'=>$cateres_second
            'shopCate'=>$shopCate
        ]);
        return $this->fetch();
    }

    public function delete() {
        if (!request()->isAjax()) {
            return json(array('status' => 0, 'mess' => '请求方式错误'));
        }
        $ids = explode(',', input('id'));
        $deliveryModel = new DeliveryModel();
        foreach ($ids as $id){
            $delResult = $deliveryModel->destroy($id);
        }

        if (!$delResult) {
            return json(array('status' =>0, 'mess' => '删除失败'));
        }
        return json(array('status' => 1, 'mess' => '删除成功'));
    }

    public function get_province_list(){
        if(request()->isPost()){
            $cid = input('post.cid');
            if($cid != 0){
                $list = Db::name('province')->where('cid',$cid)->where('checked',1)->field('id,pro_name,zm')->order('sort asc')->select();
                if(empty($list)){
                    $list = 0;
                }
                return $list;
            }
        }
    }

    public function get_city_list(){
        if(request()->isPost()){
            $pro_id = input('post.pro_id');
            if($pro_id != 0){
                $list = Db::name('city')->where('pro_id',$pro_id)->where('checked',1)->field('id,city_name,zm')->order('sort asc')->select();
                if(empty($list)){
                    $list = 0;
                }
                return $list;
            }
        }
    }

    public function get_area_list(){
        if(request()->isPost()){
            $city_id = input('post.city_id');
            if($city_id != 0){
                $list = Db::name('area')->where('city_id',$city_id)->where('checked',1)->field('id,area_name,zm')->order('sort asc')->select();
                if(empty($list)){
                    $list = 0;
                }
                return $list;
            }
        }
    }

    public function getSecondCategory()
    {
        if (request()->isPost()) {
            $cate_id = input('post.cate_id');
            $lang_id = $this->getLangId();
            if ($cate_id != 0) {
                if($lang_id>0){
                    $list = Db::name('category')->alias('a')
                        ->join('category_lang c', 'a.id=c.cate_id and c.lang_id=' . $lang_id)
                        ->where('a.pid', $cate_id)
                        ->field('a.id,c.cate_name,a.pid')
                        ->order('a.sort asc')
                        ->select();
                }else{
                    $list = Db::name('category')->alias('a')
//                        ->join('category_lang c', 'a.id=c.cate_id and c.lang_id=' . $lang_id)
                        ->where('a.pid', $cate_id)
                        ->field('a.id,a.cate_name,a.pid')
                        ->order('a.sort asc')
                        ->select();
                }
                if (empty($list)) {
                    $list = 0;
                }
                return $list;
            }
        }
    }
}
