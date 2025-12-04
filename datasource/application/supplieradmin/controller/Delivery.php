<?php

namespace app\supplieradmin\controller;

use app\Service\CategoryService;
use app\supplieradmin\model\Delivery as DeliveryModel;
use phpseclib3\Math\BigInteger\Engines\PHP\Reductions\Barrett;
use think\Db;
use think\Lang;

class Delivery extends Common
{
    public function lst()
    {
        $keyword = input('keyword/s', '', 'trim');

        $query = Db::name('delivery')
            ->where('shop_id', 0)
            ->order(['sort' => 'desc', 'id'=>'desc']);

        if ($keyword !== '') {
            $cid = Db::name('country')->where('country_cname','like','%'.$keyword.'%')->column('id');
            $query->whereIn('cid', $cid);
        }
        $cate_id = input('cate_id');
        if(!empty($cate_id)){
            $query = $query->where('cate',$cate_id);
            $this->assign('cate_id', $cate_id);
        }
        $lang_id = $this->getLangId();
        $list = $query->paginate(self::DEFAULT_PAGE_SIZE, false, ['query' => input()])
            ->each(function ($v)use($lang_id){
                $v['cname'] = Db::name('country')->where('id',$v['cid'])->value('country_cname');
                $v['shop_name'] = Db::name('shops')->where('id',$v['shop_id'])->value('shop_name');
                $v['province_name'] = Db::name('province')->where('id',$v['pid'])->value('pro_name');
//                $v['cate_name'] = Db::name('category')->where('id',$v['cate_id'])->value('cate_name');
                $v['pathShow'] = (new CategoryService())->pathShow($v['cate'], $lang_id);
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
        $this->assign('cateres', recursive($cateres));

        $this->assign('list', $list);
        $this->assign('page', $list->render());
        $this->assign('pnum', input('page/d', 1));
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        }
        return $this->fetch('lst');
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
                        'shop_id' => 0, 'cid' => $data['cid'], 'pid' => $pid, 'cate' => 0
                    ])->find();
                    if ($delivery) {
                        return json(array('status' => 0, 'mess' => lang('该地区不区分分类已经添加过运费了')));
                    }
                } else {
                    $delivery = Db::name('delivery')->where([
                        'shop_id' => 0, 'cid' => $data['cid'], 'pid' => $pid, 'cate' => $data['cate']
                    ])->find();

                    if ($delivery) {
                        return json(array('status' => 0, 'mess' => '该地区和分类已经添加过运费了'));
                    }
                }
            }
            $deliveryModel = new DeliveryModel();
            $deliveryModel->shop_id = 0;
            if ($deliveryModel->where(['shop_id' => 0, 'cid' => $data['cid'], 'pid' => $data['pid'], 'cate_id' => $data['cate_id'], 'second_cate_id' => $data['second_cate_id']])->find()) {
                return json(['status' => 0, 'mess' => '该地区和分类已经添加过运费了']);
            }
            try {
                Db::startTrans();
                $add = ['first_price' => $data['first_price'], 'next_price' => $data['next_price'], 'shop_id' => 0, 'cid' => $data['cid']];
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
                return json(array('status' => 0, 'mess' => '添加失败'));
            }
            return json(array('status' => 1, 'mess' => '添加成功'));
        }
        $country = Db::name('country')->field('id,country_cname')->select();

        $categoryService=new CategoryService();
        $lang_id = $this->getLangId();
        $cateres=$categoryService->all($lang_id);
        $this->assign('country', $country);
        $this->assign('cateres', recursive($cateres));
//        $this->assign('shopCate', $shopCate);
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
                'shop_id' => 0, 'cid' => $data['cid'], 'pid' => $data['pid'],
                'cate' => $data['cate']
                , 'id' => ['neq', $data['id']]
            ])->find();
            if ($delivery) {
                return json(array('status' => 0, 'mess' => '该地区和分类已经添加过运费了'));
            }

            $delivery = Db::name('delivery')->where([
                'shop_id' => 0, 'cid' => $data['cid'], 'pid' => $data['pid'],
                'cate' => 0
                , 'id' => ['neq', $data['id']]
            ])->find();
            if ($delivery) {
                return json(array('status' => 0, 'mess' => '该地区不区分分类已经添加过运费了'));
            }

            $deliveryModel->where(['shop_id' => 0, 'id' => $data['id']])->update($data);
            return json(array('status' => 1, 'mess' => '编辑成功'));
        }

        $country = Db::name('country')->field('id,country_cname')->select();
        $id = input('id');
        $info = $deliveryModel->where('shop_id', 0)->where('id', $id)->find();
        $info->shop_name = Db::name('shops')->where('id',$info->shop_id)->value('shop_name');
        $province = Db::name('province')->where('cid',$info->cid)->field('id,pro_name')->select();
//        $cateres = Db::name('category')->field('id,cate_name,tjgd,pid')->where('pid',0)->order('sort asc')->select();
//        $secondCateres = Db::name('category')->field('id,cate_name,tjgd,pid')->where('pid',$info->cate_id)->order('sort asc')->select();


        $categoryService=new CategoryService();
        $lang_id = $this->getLangId();
        $cateres=$categoryService->all($lang_id);


        $this->assign(['info' => $info, 'country' => $country,'province'=>$province,'cateres'=>recursive($cateres)]);
        return $this->fetch();
    }

    public function delete() {
        if (!request()->isAjax()) {
            return json(array('status' => 0, 'mess' => '请求方式错误'));
        }
        $id = input('id');
        if (!is_numeric($id)) {
            return json(array('status' => 0, 'mess' => '参数错误'));
        }
        $deliveryModel = new DeliveryModel();
        $delResult = $deliveryModel->destroy(['id' => $id, 'shop_id' => 0]);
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

    public function getSecondCategory(){
        if(request()->isPost()){
            $cate_id = input('post.cate_id');
            if($cate_id != 0){
                $list = Db::name('category')->where('pid',$cate_id)->field('id,cate_name,pid')->order('sort asc')->select();
                if(empty($list)){
                    $list = 0;
                }
                return $list;
            }
        }
    }
}
