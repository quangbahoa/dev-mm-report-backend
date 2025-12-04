<?php

namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use app\common\model\CosFileUpload;
use app\common\Lookup;
use app\supplierapi\model\Video as VideoModel;
use app\supplierapi\model\Goods;
use think\Db;

class Video extends Common{
    public function postVideo() {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $data = input('post.');
        $newData = [];
        if(!empty($data['id'])){
            $newData['id'] = $data['id'];
            $newData['status'] = 0;
            $msg = '编辑';
        }else{
            $msg = '添加';
        }
        $newData['title'] = $data['videoInfo']['title'];
        $newData['video_path'] = $data['videoInfo']['videoData'];
        $newData['cover_img'] = $data['videoInfo']['cover_img'];
        $newData['goods_id'] = $data['goodsInfo']['id'];
        $newData['describe'] = $data['videoInfo']['describe'];
        $newData['shop_id'] = $supplierId;
        $result = $this->validate($newData, 'Video');
        if(true !== $result){
            datamsg(400, $result);
        }

        $newData['praise_num'] = $data['videoInfo']['praise_num'];
        // 启动事务
        Db::startTrans();
        try{
            $videoModel = new VideoModel();
            if(empty($data['id'])){
                $addResult = $videoModel->save($newData);
            }else{
                $addResult = $videoModel->isUpdate()->save($newData);
            }

            // 提交事务
            Db::commit();
            datamsg(200, $msg.'成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, $msg.'失败');
        }
    }

    public function getVideoInfo() {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $id = input('post.id');
        if(!$id){
            datamsg(400, '参数错误');
        }
        $webconfig = $this->webconfig;
        $videoModel = new VideoModel();
        $info = $videoModel->getVideoInfoById($id);
        $goodsModel = new Goods();
        $goods_info = $goodsModel->getGoodsInfoByGoodsId($info['goods_id']);
        $info['cover_img'] = url_format($info['cover_img'], $webconfig['weburl']);
        $info['video_path'] = url_format($info['video_path'], $webconfig['weburl']);
        $goods_info['thumb_url'] = url_format($goods_info['thumb_url'], $webconfig['weburl']);
        $list['videoInfo'] = $info;
        $list['goodsInfo'] = $goods_info;
        datamsg(200, '获取短视频列表信息成功',$list);
    }
    public function delete() {
        if (!request()->isAjax()) {
            return json(array('status' => Lookup::isClose, 'mess' => '请求方式错误'));
        }
        $id = input('id');
        if (!$id) {
            return json(array('status' => Lookup::isClose, 'mess' => '参数错误'));
        }
        $videoModel = new VideoModel();
        $delResult = $videoModel->destroy($id);
        if (!$delResult) {
            return json(array('status' => Lookup::isClose, 'mess' => '删除失败'));
        }
        return json(array('status' => Lookup::isOpen, 'mess' => '删除成功'));
    }

    public function getVideoList() {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $data = input('post.');
        $where = [];
        $where['a.shop_id'] = $supplierId;
        $where['a.title'] = array('like', "%{$data['keyword']}%");
        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }

        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $list = db('video')->alias('a')->join('goods b','a.goods_id = b.id')->field('a.*,b.goods_name')->where($where)->limit($offset,$perpage)->select();

        foreach ($list as $k => $v){
            $list[$k]['cover_img']= url_format($v['cover_img'], $webconfig['weburl']);
            if($v['status'] == 0){
                $list[$k]['status_name'] = '待审核';
            }elseif ($v['status'] === 1){
                $list[$k]['status_name'] = '审核通过';
            }else{
                $list[$k]['status_name'] = '审核拒绝';
            }
        }
        datamsg(200, '获取短视频列表信息成功',$list);
    }
    
}
