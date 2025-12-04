<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;
use app\shopapi\model\ShopCate as ShopCateMx;

class ShopCate extends Common{
    //获取栏目列表
    public function getShopCateList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }

        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $list = Db::name('shop_cate')->where('shop_id',$shopId)->field('id,cate_name,pid,sort,is_show')->order('sort asc')->limit($offset,$perpage)->select();

        datamsg(200, '获取获取栏目列表信息成功',recursive($list));
    }
    
    //修改状态
    public function getByIdStatus(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $data = input('post.');
        $cates = Db::name('shop_cate')->where('id',$data['id'])->where('shop_id',$shopId)->field('id')->find();
        if(!$cates){
            datamsg(200, '参数错误');
        }
        $newData['is_show'] = $data['is_show'];
        $newData['id'] = $data['id'];
        // 启动事务
        Db::startTrans();
        try{
            Db::name('shop_cate')->where('id',$data['id'])->where('shop_id',$shopId)->update($newData);
            // 提交事务
            Db::commit();
            datamsg(200, '修改状态成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '修改状态失败');
        }

    }


    //添加分类
    public function postShopCategory(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $data = input('post.');
        unset($data['api_token']);
        unset($data['client_id']);
        unset($data['token']);
        unset($data['device_token']);
        if(empty($data['id'])){
            unset($data['id']);
            $msg = '新增';
        }else{
            $msg = '编辑';
        }
        $data['shop_id'] = $shopId;
        $result = $this->validate($data,'ShopCate');
        if(true !== $result){
            datamsg(400, $result);
        }
        // 启动事务
        Db::startTrans();
        try{
            $cate = new ShopCateMx();
            $cate->data($data);
            if(!$data['id']){
                $cate->allowField(true)->save();
            }else{
                $cate->isUpdate()->save();
            }

            // 提交事务
            Db::commit();
            datamsg(200, $msg.'分类成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, $msg.'分类失败');
        }
    }

    //根据ID获取分类信息
    public function getByIdShopCate(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        if(empty(input('id'))){
            datamsg(400, '缺少参数');
        }
        $webconfig = $this->webconfig;
        $id = input('id');
        $cates = Db::name('shop_cate')->where('id',$id)->where('shop_id',$shopId)->find();
        $cates['cate_pic'] = url_format($cates['cate_pic'],$webconfig['weburl']);
        if(!$cates){
            datamsg(400, '找不到相关信息');
        }

        datamsg(200, '根据ID获取分类信息成功',$cates);
    }

    /*
     * 编辑分类
     */
    public function editShopCate(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(empty(input('post.id'))) {
            datamsg(400, '缺少参数，编辑失败');
        }

        $adminId = session('shopadmin_id');
        $shopId = session('shopsh_id');
        $data = input('post.');
        $data['shop_id'] = $shopId;

        $result = $this->validate($data,'ShopCate');
        if(true !== $result){
            datamsg(400, $result);
        }
        $cateinfos = Db::name('shop_cate')->where('id',$data['id'])->where('shop_id',$shopId)->find();

        if($cateinfos){
            datamsg(400, '找不到相关信息，编辑失败');
        }
        // 启动事务
        Db::startTrans();
        try{
            if(!empty($data['pic_id'])){
                $data['cate_pic'] = $data['pic_id'];
            }else{
                if(!empty($cateinfos['cate_pic'])){
                    $data['cate_pic'] = $cateinfos['cate_pic'];
                }
            }

            $cate = new ShopCateMx();
            $count = $cate->allowField(true)->save($data,array('id'=>$data['id']));
            // 提交事务
            Db::commit();
            datamsg(200, '编辑分类成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '编辑分类失败');
        }
    }    
    
    //处理删除分类
    public function delShopCate(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $id = input('post.id');
        if(empty($id)){
            datamsg(400, '未选中任何数据');
        }
        $cates = Db::name('shop_cate')->where('id',$id)->where('shop_id',$shopId)->field('id')->find();
        if(!$cates) {
            datamsg(400, '找不到相关信息');
        }
        $child = Db::name('shop_cate')->where('pid',$id)->where('shop_id',$shopId)->field('id')->find();
        if(!empty($child)){
            datamsg(400, '该分类下存在子分类，删除失败');
        }

        $goods = Db::name('goods')->where('shcate_id',$id)->where('shop_id',$shopId)->where('is_recycle',0)->field('id')->find();
        if(!empty($goods)){
            datamsg(400, '该分类存在商品，删除失败');
        }

        // 启动事务
        Db::startTrans();
        try{
            $cate_pic = Db::name('shop_cate')->where('id',$id)->value('cate_pic');
            $count = ShopCateMX::destroy($id);
            // 提交事务
            Db::commit();
            if(!empty($cate_pic) && file_exists('./'.$cate_pic)){
                @unlink('./'.$cate_pic);
            }
            datamsg(200, '删除分类成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '删除分类失败');
        }
    }
    
    //处理排序
    public function order(){
        $shopId = session('shopsh_id');
        $cate = new ShopCateMx();
        $data = input('post.');
        if(!empty($data['sort'])){
            foreach ($data['sort'] as $key => $v){
                $data2['sort'] = $v;
                $data2['id'] = $key;
                $cateinfos = Db::name('shop_cate')->where('id',$data2['id'])->where('shop_id',$shopId)->find();
                if($cateinfos){
                    $cate->save($data2,array('id'=>$data2['id']));
                }
            }
            $value = array('status'=>1,'mess'=>'更新排序成功');
        }else{
            $value = array('status'=>0,'mess'=>'未修改任何排序');
        }
        return json($value);
    }

    //获取店铺商品分类
    public function getCategory(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $cateres = Db::name('shop_cate')->where('shop_id',$shopId)->field('id,cate_name,pid')->order('sort asc')->select();

        datamsg(200, '获取栏目列表无限极分类信息成功',recursive($cateres));
    }


    //获取平台商品分类
    public function getPtCategory(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $cateres = Db::name('category')->field('id,cate_name,pid')->order('sort asc')->select();

        datamsg(200, '获取平台商品分类成功',set_lang($cateres));
    }
}