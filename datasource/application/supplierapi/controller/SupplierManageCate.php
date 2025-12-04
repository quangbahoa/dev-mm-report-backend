<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class SupplierManageCate extends Common{

    //获取店铺经营类目信息
    public function getSupplierManageCateList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }
        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $list = Db::name('supplier_manage_cate')->alias('a')->field('a.*,b.cate_name')->join('sp_category b','a.cate_id = b.id','LEFT')->where('a.supplier_id',$supplierId)->order('a.apply_time desc')->limit($offset,$perpage)->select();

        datamsg(200, '获取店铺经营类目信息成功', $list);

    }
    //新增店铺经营类目信息
    public function setSupplierManageCate()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $supplierId = $tokenRes['supplier_id'];
        }
        $data = input('post.');
        $data['supplier_id'] = $supplierId;
        $result = $this->validate($data, 'SupplierManageCate');
        if (true !== $result) {
            datamsg(400, $result);
        }
        $categorys = Db::name('category')->where('id', $data['cate_id'])->find();
        if (!$categorys) {
            datamsg(400, '分类参数错误');
        }

        $manages = Db::name('supplier_manage_cate')->where('cate_id', $data['cate_id'])->where('supplier_id', $data['supplier_id'])->where('checked', 1)->find();
        if ($manages) {
            datamsg(400, '已拥有该经营类目，新增失败');
        }

        // 启动事务
        Db::startTrans();
        try{
            $lastId = Db::name('supplier_manage_cate')->insert(array(
                'supplier_id' => $data['supplier_id'],
                'cate_id' => $data['cate_id'],
                'checked' => 0,
                'apply_time' => time(),
            ));
            // 提交事务
            Db::commit();
            datamsg(200, '新增成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '新增失败');
        }
    }

    //删除店铺经营类目信息
    public function delete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }

        $id = input('id');
        $supplierId = session('shopsh_id');
        if(empty($id) && is_array($id)) {
            datamsg(400, '请选择删除项');
        }
        $manages = Db::name('supplier_manage_cate')->where('id',$id)->where('supplier_id',$supplierId)->find();
        if(!$manages){
            datamsg(400, '找不到相关信息');
        }

        $goods = Db::name('goods')->where('cate_id',$manages['cate_id'])->where('supplier_id',$supplierId)->where('is_recycle',0)->field('id')->find();
        if($goods){
            datamsg(400, '该经营类目下存在商品，删除失败');
        }
        // 启动事务
        Db::startTrans();
        try{
            $count = Db::name('supplier_manage_cate')->delete($id);
            // 提交事务
            Db::commit();
            datamsg(200, '删除成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '删除失败');
        }
    }

    //获取平台商品分类
    public function getCategory(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }

        $manageres = Db::name('supplier_manage_cate')->where('supplier_id',$supplierId)->where('checked','neq',2)->field('cate_id')->select();
        $cateidres = array();
        foreach ($manageres as $v){
            $cateidres[] = $v['cate_id'];
        }
        $cateidres = implode(',',$cateidres);
        $cateres = Db::name('category')->where('id','not in',$cateidres)->where('pid',0)->field('id,cate_name')->order('sort asc')->select();
        datamsg(200, '获取平台店铺分类信息成功', $cateres);
    }
}
