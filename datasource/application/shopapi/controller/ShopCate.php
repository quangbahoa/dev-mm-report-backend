<?php

namespace app\shopapi\controller;

use think\Db;

class ShopCate extends Common{

    //店铺分类列表
    public function lst(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $list = Db::name('shop_cate')
            ->field('id,cate_name,is_show,sort')
            ->where(['shop_id'=>$shopId,'pid'=>0])
            ->order(['sort'=>'asc','id'=>'desc'])
            ->paginate($size)
            ->each(function ($v){
                $v['child_level'] = Db::name('shop_cate')
                    ->field('id,cate_name,is_show,sort')
                    ->where('pid',$v['id'])
                    ->select();
                return $v;
            });

        datamsg(200,'成功',$list);
    }

    //分类详情
    public function info(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.id')){
            datamsg(400,'参数错误');
        }
        $id = input('post.id');

        $info = Db::name('shop_cate')
            ->field('id,cate_name,cate_pic,cate_desc,is_show,pid,sort,cate_pic')
            ->where(['id'=>$id,'shop_id'=>$shopId])
            ->find();
        if (empty($info)){
            datamsg(400,'找不到相关信息');
        }
        $info['p_name'] = Db::name('shop_cate')->where('id',$info['pid'])->value('cate_name');
        datamsg(200,'成功',$info);
    }

    //一级分类列表
    public function cate(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        $list = Db::name('shop_cate')->field('id,cate_name')->where(['pid'=>0,'shop_id'=>$shopId])->select();
        datamsg(200,'成功',$list);
    }

    //新增/编辑一级分类
    public function add(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        $data = [
            'cate_name'=>input('post.cate_name'),
            'cate_desc'=>input('post.cate_desc') ? input('post.cate_desc') : '',
            'is_show'=>input('post.is_show'),
            'sort'=>input('post.sort'),
            'shop_id'=>$shopId,
        ];
        if (!input('post.cate_name') || !input('post.sort')){
            datamsg(400,'参数错误');
        }
        if (!in_array(input('post.is_show'),[0,1])){
            datamsg(400,'参数错误');
        }


        if ((int)input('post.pid') !== 0) {
            $parent_cate = Db::name('shop_cate')
                ->where('shop_id', $shopId)
                ->where('id', input('post.pid'))
                ->find();
            if ($parent_cate == null) {
                datamsg(400,'上级分类不存在');
            }
            if ($parent_cate['pid'] !== 0) {
                datamsg(400,'上级分类错误');
            }
            $data['pid'] = input('post.pid');
        }

        $id = input('post.id/d');


        if ($id){
            // 编辑
            $re = Db::name('shop_cate')->where(['id'=>$id,'shop_id'=>$shopId])->find();

            if ((int)input('post.pid') !== 0) {
                // 判断是否有子分类
                if (Db::name('shop_cate')->where('shop_id', $shopId)->where('pid', $id)->count() > 0) {
                    datamsg(400,'请先删除子分类');
                }
            }

            if ((int)input('post.pid') === $re['id']) {
                datamsg(400,'上级分类不能是自己');
            }

            if (empty($re)){
                datamsg(400,'找不到相关信息');
            }

            if ($re['cate_name'] != $data['cate_name']) {
                if (Db::name('shop_cate')->where('shop_id', $shopId)->where('cate_name', $data['cate_name'])->count() > 0) {
                    datamsg(400, '分类名称已存在');
                }
            }

            Db::name('shop_cate')->where('id',$id)->update($data);
        }else{
            if (Db::name('shop_cate')->where('shop_id', $shopId)->where('cate_name', $data['cate_name'])->count() > 0) {
                datamsg(400, '分类名称已存在');
            }
            //新增
            Db::name('shop_cate')->where('id',$id)->insert($data);
        }
        datamsg(200,'成功');
    }

    //新增/编辑子分类
    public function child(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.cate_name') || !input('post.pid') || !input('post.sort')){
            datamsg(400,'参数错误');
        }
        if (!in_array(input('post.is_show'),[0,1])){
            datamsg(400,'参数错误');
        }

        $id = input('post.id');

        $re = Db::name('shop_cate')->where(['id'=>input('post.pid'),'shop_id'=>$shopId,'pid'=>0])->find();
        if (empty($re)){
            datamsg(400,'找不到相关信息');
        }

        $data = [
            'cate_name'=>input('post.cate_name'),
            'cate_pic'=>input('post.cate_pic') ? input('post.cate_pic') : '',
            'cate_desc'=>input('post.cate_desc') ? input('post.cate_desc') : '',
            'is_show'=>input('post.is_show'),
            'pid'=>input('post.pid'),
            'sort'=>input('post.sort'),
            'shop_id'=>$shopId
        ];

        if ($id){
            //编辑
            $re = Db::name('shop_cate')->where(['id'=>$id,'shop_id'=>$shopId])->find();
            if (empty($re)){
                datamsg(400,'找不到相关信息');
            }
            if ($re['pid'] != $data['pid']) {
                datamsg(400,'找不到相关信息');
            }

            if ($re['cate_name'] != $data['cate_name']) {
                if (Db::name('shop_cate')->where('shop_id', $shopId)->where('cate_name', $data['cate_name'])->count() > 0) {
                    datamsg(400, '分类已经存在');
                }
            }

            Db::name('shop_cate')->where('id',$id)->update($data);
        }else{
            //新增
            if (Db::name('shop_cate')->where('shop_id', $shopId)->where('cate_name', $data['cate_name'])->count() > 0) {
                datamsg(400, '分类已经存在');
            }
            Db::name('shop_cate')->where('id',$id)->insert($data);
        }
        datamsg(200,'成功');
    }

    //删除分类
    public function delete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.id')){
            datamsg(400,'参数错误');
        }
        $id = input('post.id/d');
        $shop_cate = Db::name('shop_cate')
            ->where('shop_id', $shopId)
            ->where('id', $id)
            ->find();
        if (empty($shop_cate)){
            datamsg(400,'找不到相关信息');
        }
        if (Db::name('shop_cate')->where('shop_id', $shopId)->where('pid', $shop_cate['id'])->count() > 0) {
            datamsg(400,'该分类下存在子分类，删除失败');
        }
        if (Db::name('goods')->where('shop_id', $shopId)->where('cate_id', $shop_cate['id'])->count() > 0) {
            datamsg(400,'该分类下存在商品，删除失败');
        }
        Db::name('shop_cate')->where(['id'=>$id,'shop_id'=>$shopId])->delete();

        datamsg(200,'成功');
    }

    public function changeStatus(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        if (!input('post.id')){
            datamsg(400,'参数错误');
        }
        $id = input('post.id');
        $is_show = Db::name('shop_cate')->where(['id'=>$id,'shop_id'=>$shopId])->value('is_show');
        Db::name('shop_cate')->where(['id'=>$id,'shop_id'=>$shopId])->update(['is_show'=>($is_show==1?0:1)]);
        datamsg(200,'成功');
    }
}
