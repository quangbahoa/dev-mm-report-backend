<?php

namespace app\shop\controller;

use think\Db;

class ShopService extends Common{

    //列表
    public function lst(){
        $shopId = session('shopsh_id');

        $list = Db::name('shop_service')->alias('a')
            ->join('sertion b','b.id = a.ser_id')
            ->field('a.*,b.ser_name')
            ->where('b.is_show',1)
            ->where('a.shop_id',$shopId)
            ->order(['a.sort'=>'asc','a.id'=>'desc'])
            ->paginate(10);
        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);
        $this->assign('page', $page);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch();
        }
    }

    public function add(){
        if (request()->isAjax()) {
            $shopId = session('shopsh_id');
            if (!input('post.id')){
                datamsg(0,'服务不能为空');
            }

            if (input('post.sort')){
                $sort = input('post.sort');
            }else{
                $sort = Db::name('shop_service')->where('shop_id',$shopId)->max('sort') + 1;
            }
            $is_set = Db::name('shop_service')->where('shop_id',$shopId)->where('ser_id',input('post.id'))->find();
            if ($is_set){
                datamsg(2,'服务项已存在');
            }
            $add = Db::name('shop_service')->insertGetId([
                'shop_id'=>$shopId,
                'ser_id'=>input('post.id'),
                'sort'=>$sort,
                'status'=>input('post.status'),
            ]);
            if($add){
                datamsg(1,'成功');
                ys_admin_logs('新增商家服务项','shop_service',$add);
            }else{
                datamsg(0,'新增失败');
            }
        } else {
            $list = Db::name('sertion')->where('is_show',1)->select();
            $this->assign('list', $list);
            return $this->fetch();
        }
    }

    //修改广告状态
    public function gaibian(){
        $id = input('post.id');
        $name = input('post.name');
        $value = input('post.value');
        $data[$name] = $value;
        $data['id'] = $id;
        $ads = Db::name('shop_service')->where('id', $data['id'])->find();
        if ($ads) {
            $count = Db::name('shop_service')->update($data);
            if ($count > 0) {
                if ($value == 1) {
                    // Db::name('ad')->where('cate_id',$ads['cate_id'])->where('id','neq',$ads['id'])->update(array('is_on'=>0));
                    ys_admin_logs('显示商家服务项', 'shop_service', $id);
                } elseif ($value == 0) {
                    ys_admin_logs('隐藏商家服务项', 'shop_service', $id);
                }
                $result = 1;
            } else {
                $result = 0;
            }
        } else {
            $result = 0;
        }
        return $result;
    }

    //处理排序
    public function order(){
        $data = input('post.');
        if(!empty($data['sort'])){
            foreach ($data['sort'] as $key => $v){
                $data2['sort'] = $v;
                $data2['id'] = $key;
                Db::name('shop_service')->update($data2);
            }
            ys_admin_logs('更改商家服务项','shop_service',1);
            $value = array('status'=>1,'mess'=>'更新排序成功');
        }else{
            $value = array('status'=>0,'mess'=>'未修改任何排序');
        }
        return json($value);
    }

    //批量删除
    public function delete(){
        if (input('post.id')) {
            $id = array_filter(explode(',', input('post.id')));
        } else {
            $id = input('id');
        }
        if (!empty($id)) {
            $count = Db::name('shop_service')->delete($id);
            if ($count > 0) {
                $value = array('status' => 1, 'mess' => '删除成功');
            } else {
                $value = array('status' => 0, 'mess' => '删除失败');
            }
        } else {
            $value = array('status' => 0, 'mess' => '请选择删除项');
        }
        return json($value);
    }
}