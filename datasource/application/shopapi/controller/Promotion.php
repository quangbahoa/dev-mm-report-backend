<?php
namespace app\shopapi\controller;
use app\shopapi\controller\Common;
use think\Db;

class Promotion extends Common{
    
    public function getPromotionList(){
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

        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3,5))){
            $filter = 5;
        }
        
        $where = array();
        $where['shop_id'] = $shopId;
        $where['is_show'] = 1;
        switch($filter){
            //即将开始
            case 1:
                $where['start_time'] = array('gt',time());
                break;
            //活动中
            case 2:
                $where['start_time'] = array('elt',time());
                $where['end_time'] = array('gt',time());
                break;
            //已结束
            case 3:
                $where['end_time'] = array('elt',time());
                break;
        }
        
        $list = Db::name('promotion')->where($where)->field('id,activity_name,type,start_time,end_time,pic_url,info_id,recommend')->order('addtime desc')->limit($offset,$perpage)->select();

        
        if($list){
            foreach ($list as $k => $v){
                $list[$k]['pic_url'] = url_format($v['pic_url'],$webconfig['weburl']);
                $list[$k]['goods_list'] = db('goods')->where('id','in',$v['info_id'])->select();
                foreach ($list[$k]['goods_list'] as $k1 => $v1){
                    $list[$k]['goods_list'][$k1]['thumb_url'] = url_format($v1['thumb_url'],$webconfig['weburl']);
                }
                if($v['start_time'] > time()){
                    //即将开始
                    $list[$k]['zhuangtai'] = 1;
                    $list[$k]['zhuangtai_name'] = '即将开始';
                }elseif($v['start_time'] <= time() && $v['end_time'] > time()){
                    //活动中
                    $list[$k]['zhuangtai'] = 2;
                    $list[$k]['zhuangtai_name'] = '抢购中';
                }elseif($v['end_time'] <= time()){
                    //已结束
                    $list[$k]['zhuangtai'] = 3;
                    $list[$k]['zhuangtai_name'] = '已结束';
                }
            }
        }

        datamsg(200, '获取促销活动信息成功',set_lang($list));
    }
    
    public function postPromotionList(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $data = input('post.');

        if(count($data['promTypeRes']) < 1){
            datamsg(400, '请填写促销数量和折扣信息');
        }
        if(count($data['promTypeRes']) > 3){
            datamsg(400, '最多允许添加三种满减方式');

        }
        if(!empty($data['promotionInfo']['id'])){
            $msg = '编辑';
        }else{
            $msg = '新增';
        }
        $newManNum =[];
        $newDiscount =[];
        foreach ($data['promTypeRes'] as $k => $v){
            if(count($v) != count(array_filter($v))){
                datamsg(400, '请填写促销数量和折扣信息');
            }
            if(in_array($v['man_num'],$newManNum)){
                datamsg(400, '存在相同的满数量，'.$msg.'失败');
            }
            if(in_array($v['discount'],$newDiscount)){
                datamsg(400, '存在相同的满数量，'.$msg.'失败');
            }

            array_push($newManNum,$v['man_num']);
            array_push($newDiscount,$v['discount']);

            if(empty($v['man_num']) || !preg_match("/^\\+?[1-9][0-9]*$/", $v['man_num'])){
                datamsg(400, '存在满数量格式错误');
            }
            if(!empty($v['discount']) && preg_match("/^\\+?[1-9][0-9]*$/", $v['discount'])){
                if($v['discount'] < 10 || $v['discount'] > 100){
                    datamsg(400, '折扣值在10到100区间内');
                }
            }else{
                datamsg(400, '存在折扣信息格式错误');
            }
        }


        $data['shop_id'] = $shopId;
        $data['addtime'] = time();
        $newData = [];
        $newData['shop_id'] = $shopId;
        $newData['addtime'] = time();
        $newData['activity_name'] = $data['promotionInfo']['activity_name'];
        $newData['start_time'] = $data['promotionInfo']['start_time'];
        $newData['end_time'] = $data['promotionInfo']['end_time'];
        $newData['type'] = $data['type'];
        $newData['pic_url'] = $data['promotionInfo']['pic_url'];

        foreach ($data['goodsList'] as $k=>$v){
            $goodsId[] = $v['id'];
        }
        $newData['info_id'] = implode(',',$goodsId);


        $result = $this->validate($newData,'Promotion');
        if(true !== $result){
            datamsg(400, $result);
        }

        $start_time = $newData['start_time'];
        $end_time = $newData['end_time'];

        if($start_time < time()){
            datamsg(400, '开始时间需大于当前时间');
        }
        if($start_time > $end_time){
            datamsg(400, '开始时间需小于结束时间');
        }

        foreach ($goodsId as $v){

            $goods = Db::name('goods')->where('id',$v)->where('shop_id',$shopId)->where('onsale',1)->field('id,shop_price')->find();

            if(!$goods){
                datamsg(400, '商品信息有误，增加失败');
            }
            if(empty($data['promotionInfo']['id'])){
                $promhds = Db::name('promotion')->where(function ($query) use ($v,$start_time,$end_time,$shopId){
                    $query->where('find_in_set('.$v.',info_id)')->where('is_show',1)->where('start_time','elt',$start_time)->where('end_time','egt',$start_time)->where('shop_id',$shopId);
                })->whereOr(function ($query) use ($v,$start_time,$end_time,$shopId){
                    $query->where('find_in_set('.$v.',info_id)')->where('is_show',1)->where('start_time','egt',$start_time)->where('start_time','elt',$end_time)->where('shop_id',$shopId);
                })->field('id')->find();

                if($promhds){
                    datamsg(400, '相同时间段内存在商品已参加促销活动');
                }
            }
        }


        // 启动事务
        Db::startTrans();
        try{
            unset($newData['man_num']);
            unset($newData['discount']);
            if(empty($data['promotionInfo']['id'])){
                $prom_id = Db::name('promotion')->insertGetId($newData);
                foreach ($data['promTypeRes'] as $k => $v){
                    Db::name('prom_type')->insert(array('man_num'=>$v['man_num'],'discount'=>$v['discount'],'prom_id'=>$prom_id));
                }
            }else{
                Db::name('promotion')->update($data['promotionInfo']);
                Db::name('prom_type')->where('prom_id',$data['promotionInfo']['id'])->delete();
                foreach ($data['promTypeRes'] as $k => $v){
                    if(empty($v['id'])){
                        Db::name('prom_type')->insert(array('man_num'=>$v['man_num'],'discount'=>$v['discount'],'prom_id'=>$data['promotionInfo']['id']));
                    }else{
                        Db::name('prom_type')->insert($v);
                    }

                }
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
    
    public function getPromotionInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }
        $id = input('post.id');

        if(!$id){
            datamsg(400, '缺少参数');
        }
        $webconfig = $this->webconfig;
        $promos = Db::name('promotion')->where('id',$id)->where('shop_id',$shopId)->where('is_show',1)->find();
        $promos['pic_url'] = url_format($promos['pic_url'], $webconfig['weburl']);
        if(!$promos){
            datamsg(400, '缺少参数');
        }

        $prom_typeres = Db::name('prom_type')->where('prom_id',$promos['id'])->select();

        $goodsList = Db::name('goods')->alias('a')->field('a.id,a.goods_name,a.thumb_url,a.shop_price,b.cate_name')->join('sp_shop_cate b','a.shcate_id = b.id','LEFT')->where('a.id','in',$promos['info_id'])->where('a.shop_id',$shopId)->where('a.onsale',1)->order('a.addtime desc')->select();

        foreach ($goodsList as $k => $v){
            $goodsList[$k]['thumb_url'] = url_format($v['thumb_url'], $webconfig['weburl']);
        }


        $info =[];
        $info['promotionInfo'] = $promos;
        $info['goodsList'] = $goodsList;
        $info['promTypeRes'] = $prom_typeres;

        datamsg(200, '获取拼团活动详情成功',$info);
    }
    
    public function deleteprom(){
        if(request()->isPost()){
            if(input('post.id') && input('post.prom_id')){
                $shopId = session('shopsh_id');
                $id = input('post.id');
                $prom_id = input('post.prom_id');
                $proms = Db::name('promotion')->where('id',$prom_id)->where('shop_id',$shopId)->where('is_show',1)->find();
                if($proms){
                    $prom_types = Db::name('prom_type')->where('id',$id)->where('prom_id',$prom_id)->find();
                    if($prom_types){
                        $count = Db::name('prom_type')->delete($id);
                        if($count > 0){
                            $value = array('status'=>1,'mess'=>'删除成功');
                        }else{
                            $value = array('status'=>0,'mess'=>'删除失败');
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'找不到相关促销活动方式信息，删除失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'找不到相关促销活动信息，删除失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少参数，删除失败');
            }
            return json($value);
        }        
    }
    
    public function delete(){
        $shopId = session('shopsh_id');
        $id = input('id');
        if(!empty($id)){
            $promos = Db::name('promotion')->where('id',$id)->where('shop_id',$shopId)->where('is_show',1)->field('id,pic_url')->find();
            if($promos){
                $count = Db::name('promotion')->update(array('id'=>$id,'is_show'=>0));
                if($count > 0){
                    $value = array('status'=>1,'mess'=>'删除成功');
                }else{
                    $value = array('status'=>0,'mess'=>'删除失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'找不到相关信息');
            }
        }else{
            $value = array('status'=>0,'mess'=>'未选中任何数据');
        }
        return json($value);
    }
    
    public function search(){
        $shopId = session('shopsh_id');
        
        if(input('post.keyword') != ''){
            cookie('promo_keyword',input('post.keyword'),7200);
        }else{
            cookie('promo_keyword',null);
        }
        
        if(input('post.status') != ''){
            cookie('promo_status',input('post.status'),7200);
        }
        
        if(input('post.starttime') != ''){
            $promostarttime = strtotime(input('post.starttime'));
            cookie('promostarttime',$promostarttime,7200);
        }
        
        if(input('post.endtime') != ''){
            $promoendtime = strtotime(input('post.endtime'));
            cookie('promoendtime',$promoendtime,7200);
        }
        
        if(input('post.recommend') != ''){
            cookie('promo_recommend',input('post.recommend'),7200);
        }
        
        $where = array();
        
        $where['shop_id'] = $shopId;
        $where['is_show'] = 1;
        
        
        if(cookie('promo_keyword')){
            $where['activity_name'] = cookie('promo_keyword');
        }
        
        if(cookie('promo_status') != ''){
            $promo_status = (int)cookie('promo_status');
            if(!empty($promo_status)){
                switch ($promo_status){
                        //即将开始
                    case 1:
                        $where['start_time'] = array('gt',time());
                        break;
                        //抢购中
                    case 2:
                        $where['start_time'] = array('elt',time());
                        $where['end_time'] = array('gt',time());
                        break;
                        //已结束
                    case 3:
                        $where['end_time'] = array('elt',time());
                        break;
                }
            }
        }
        
        if(cookie('promoendtime') && cookie('promostarttime')){
            $where['addtime'] = array(array('egt',cookie('promostarttime')), array('elt',cookie('promoendtime')));
        }
        
        if(cookie('promostarttime') && !cookie('promoendtime')){
            $where['addtime'] = array('egt',cookie('promostarttime'));
        }
        
        if(cookie('promoendtime') && !cookie('promostarttime')){
            $where['addtime'] = array('elt',cookie('promoendtime'));
        }
        
        if(cookie('promo_recommend') != ''){
            $promo_recommend = (int)cookie('promo_recommend');
            if(!empty($promo_recommend)){
                switch ($promo_recommend){
                    //推荐
                    case 1:
                        $where['recommend'] = 1;
                        break;
                        //未推荐
                    case 2:
                        $where['recommend'] = 0;
                        break;
                }
            }
        }

        $list = Db::name('promotion')->where($where)->field('id,activity_name,type,start_time,end_time,pic_url,recommend')->order('addtime desc')->paginate(25);
        $page = $list->render();
        
        $listres = $list->toArray();
        $list = $listres['data'];
        
        if($list){
            foreach ($list as $k => $v){
                if($v['start_time'] > time()){
                    //即将开始
                    $list[$k]['zhuangtai'] = 1;
                }elseif($v['start_time'] <= time() && $v['end_time'] > time()){
                    //活动中
                    $list[$k]['zhuangtai'] = 2;
                }elseif($v['end_time'] <= time()){
                    //已结束
                    $list[$k]['zhuangtai'] = 3;
                }
            }
        }
        
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        
        $search = 1;
        
        if(cookie('promostarttime')){
            $this->assign('starttime',cookie('promostarttime'));
        }
        
        if(cookie('promoendtime')){
            $this->assign('endtime',cookie('promoendtime'));
        }
        
        if(cookie('promo_recommend')){
            $this->assign('recommend',cookie('promo_recommend'));
        }
        
        if(cookie('promo_status')){
            $this->assign('status',cookie('promo_status'));
        }
        
        if(cookie('promo_keyword')){
            $this->assign('keyword',cookie('promo_keyword'));
        }
        
        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('filter',5);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }        
    }
    
    
}
