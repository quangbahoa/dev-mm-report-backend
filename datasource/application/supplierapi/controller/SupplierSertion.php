<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;
use app\supplierapi\model\SupplierSertion as SupplierSertionMx;

class SupplierSertion extends Common{

    //获取服务信息列表
    public function getSupplierSertionList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $supplierId = $tokenRes['supplier_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }
        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;
        $list = Db::name('supplier_sertion')->where('supplier_id',$supplierId)->order('sort asc')->limit($offset,$perpage)->select();
        datamsg(200, '获取服务信息列表成功',$list);
    }

    public function checkSername(){
        if(request()->isAjax()){
            $supplierId = session('shopsh_id');
            $arr = Db::name('supplier_sertion')->where('supplier_id',$supplierId)->where('ser_name',input('post.ser_name'))->find();
            if($arr){
                echo 'false';
            }else{
                echo 'true';
            }
        }
    }

    //修改服务信息状态
    public function changeStatus(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }

        $data = input('post.');
        // 启动事务
        Db::startTrans();
        try{
            Db::name('supplier_sertion')->where('id',$data['id'])->update(['is_show'=>$data['is_show']]);
             // 提交事务
            Db::commit();
            if($data['is_show'] == 1){
                ys_admin_logs('开启服务项','supplier_sertion',$data['id']);
                datamsg(200, '开启服务项');
            }elseif($data['is_show'] == 0){
                ys_admin_logs('关闭服务项','supplier_sertion',$data['id']);
                datamsg(200, '关闭服务项');
            }
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            dump($e->getMessage());die;
            datamsg(400, '修改服务状态失败1');
        }

    }

    //新增服务项
    public function setSupplierSertionInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }
        $data = input('post.');
        $result = $this->validate($data,'Sertion');
        if(true !== $result){
            datamsg(400, $result);
        }

        // 启动事务
        Db::startTrans();
        try{
            $sertion = new SupplierSertionMx();
            $data['shop_id'] = $supplierId;
            $sertion->data($data);
            $lastId = $sertion->allowField(true)->save();
            // 提交事务
            Db::commit();
            ys_admin_logs('新增服务项','sertion',$sertion->id);
            datamsg(200, '新增服务项成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '新增服务项失败');
        }
    }

    //根据id获取服务项信息
    public function getIdSertionInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
        }
        $id = input('post.id');
        if(empty($id)){
            datamsg(400,'参数错误');
        }
        $sers = Db::name('supplier_sertion')->find($id);
        datamsg(200, '新增服务项信息成功',$sers);

    }

    //编辑服务项
    public function editSupplierSertionInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }
        $data = htmlspecialchars_decode(input('post.sertion_info'));
        $data = json_decode($data,true);
        $newData = [];
        $newData['ser_name'] = $data['id'];
        $newData['ser_name'] = $data['ser_name'];
        $newData['ser_remark'] = $data['ser_remark'];
        $newData['sort'] = $data['sort'];
        $newData['is_show'] = $data['is_show'];
        $newData['supplier_id'] = $supplierId;

        $result = $this->validate($newData,'SupplierSertion');
        if(true !== $result){
            datamsg(400, $result);
        }
        // 启动事务
        Db::startTrans();
        try{
            $sertion = new SupplierSertionMx();
            if($data['id']){
                $sertion->allowField(true)->save($data,array('id'=>$data['id']));
            }else{
                $id = $sertion->insertGetId($newData);
            }
            // 提交事务
            Db::commit();
            if($data['id']){
                ys_admin_logs('编辑服务项','sertion',$data['id']);
                datamsg(200, '编辑服务项成功');
            }else{
                ys_admin_logs('新增服务项','sertion',$id);
                datamsg(200, '新增服务项成功');
            }
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            dump($e->getMessage());
            if($data['id']){
                datamsg(200, '编辑服务项失败');
            }else{
                datamsg(200, '新增服务项失败');
            }
        }



    }

    //根据Id删除服务项
    public function delSertion(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }
        $data = input('post.');
        if(empty($data['id'])){
            datamsg(400,'参数错误');
        }

        // 启动事务
        Db::startTrans();
        try{
            $count = SupplierSertionMx::destroy($data['id']);
            // 提交事务
            Db::commit();
            ys_admin_logs('删除服务项','sertion',$data['id']);
            datamsg(200, '删除服务项成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '删除服务项失败');
        }
    }



    public function paixu(){
        if(request()->isAjax()){
            if(input('post.ids') && input('post.sort')){
                $ids = input('post.ids');
                $sort = input('post.sort');
                $ids = explode(',', $ids);
                $sort = explode(',', $sort);
                $supplierId = session('shopsh_id');
                foreach ($ids as $k => $v){
                    Db::name('sertion')->where('shop_id',$supplierId)->where('id',$v)->update(array('sort'=>$sort[$k]));
                }
            }
            $value = array('status'=>1,'mess'=>'排序成功');
            return json($value);
        }
    }

}
