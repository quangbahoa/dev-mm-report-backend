<?php
namespace app\supplierapi\controller;
use app\admin\model\GoodsOption as GoodsOptionModel;
use app\common\model\Goods as GoodsCommonModel;
use app\supplierapi\controller\Common;
use app\admin\model\Common as CommonModel;
use think\Db;

class Assemble extends Common{

    public function getAssembleList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }

        $page = input('post.page', 1);
        if (!preg_match("/^\\+?[1-9][0-9]*$/", $page)) {
            datamsg(400, 'page参数错误');
        }

        $webconfig = $this->webconfig;
        $perpage = $webconfig['app_goodlst_num'];
        $offset = ($page - 1) * $perpage;

        $filter = input('filter');
        if (!$filter || !in_array($filter, array(1, 2, 3, 4, 5, 10))) {
            $filter = 10;
        }

        $where = array();
        $where['a.shop_id'] = $supplierId;
        $where['a.is_show'] = 1;
        switch ($filter) {
            //待审核
            case 1:
                $where['a.checked'] = 0;
                $where['a.finish_status'] = 0;
                break;
            //即将开始
            case 2:
                $where['a.start_time'] = array('gt', time());
                $where['a.finish_status'] = array('eq', 0);
                $where['a.checked'] = array('eq', 1);
                break;
            //团购中
            case 3:
                $where['a.start_time'] = array('elt', time());
                $where['a.end_time'] = array('gt', time());
                $where['a.finish_status'] = array('eq', 0);
                $where['a.checked'] = array('eq', 1);
                break;
            //已结束
            case 4:
                $where['a.finish_status'] = array('neq', 0);
                break;
            //平台关闭
            case 5:
                $where['a.checked'] = 2;
                break;
        }

        $list = Db::name('assemble')->alias('a')->field('a.*,b.goods_name,b.thumb_url')->join('sp_goods b', 'a.goods_id = b.id', 'LEFT')->where($where)->order('a.sort esc')->limit($offset, $perpage)->select();


        if ($list) {
            foreach ($list as $k => $v) {
                $list[$k]['thumb_url'] = url_format($v['thumb_url'], $webconfig['weburl']);
                if ($v['start_time'] > time() && $v['checked'] == 1 && $v['finish_status'] == 0) {
                    //即将开始
                    $list[$k]['zhuangtai'] = 1;
                    $list[$k]['zhuangtai_name'] = '即将开始';
                } elseif ($v['start_time'] <= time() && $v['end_time'] > time() && $v['checked'] == 1 && $v['finish_status'] == 0) {
                    //抢购中
                    $list[$k]['zhuangtai'] = 2;
                    $list[$k]['zhuangtai_name'] = '抢购中';
                } elseif ($v['finish_status'] == 1) {
                    //自动结束
                    $list[$k]['zhuangtai'] = 3;
                    $list[$k]['zhuangtai_name'] = '自动结束';
                } elseif ($v['finish_status'] == 2) {
                    //手动结束
                    $list[$k]['zhuangtai'] = 4;
                    $list[$k]['zhuangtai_name'] = '手动结束';
                } elseif ($v['checked'] == 0) {
                    //待审核
                    $list[$k]['zhuangtai'] = 5;
                    $list[$k]['zhuangtai_name'] = '待审核';
                } elseif ($v['checked'] == 2) {
                    //审核未通过
                    $list[$k]['zhuangtai'] = 6;
                    $list[$k]['zhuangtai_name'] = '审核未通过';
                }

                if ($v['goods_attr']) {
                    if ($v['goods_attr'] != '*') {
                        $list[$k]['goods_attr_str'] = '';
                        $gares = Db::name('goods_attr')->alias('a')->field('a.*,b.attr_name')->join('sp_attr b', 'a.attr_id = b.id', 'INNER')->where('a.id', 'in', $v['goods_attr'])->where('a.goods_id', $v['goods_id'])->where('b.attr_type', 1)->select();
                        if ($gares) {
                            foreach ($gares as $key => $val) {
                                if ($key == 0) {
                                    $list[$k]['goods_attr_str'] = $val['attr_name'] . ':' . $val['attr_value'];
                                } else {
                                    $list[$k]['goods_attr_str'] = $list[$k]['goods_attr_str'] . ' ' . $val['attr_name'] . ':' . $val['attr_value'];
                                }
                            }
                        }
                    } else {
                        $gares = array();
                        $list[$k]['goods_attr_str'] = '';
                    }
                } else {
                    $gares = array();
                    $list[$k]['goods_attr_str'] = '';
                }
            }
        }
        datamsg(200, '获取秒杀活动信息成功',$list);
    }

    //获取商品信息
    public function getGoodsInfo(){
        if(request()->isPost()){
            $supplierId = session('shopsh_id');

            if(input('post.id')){
                $goods_id = input('post.id');
                $goods = Db::name('goods')->where('id',$goods_id)->where('onsale',1)->where('shop_id',$supplierId)->field('id,max_price,min_price,hasoption')->find();
                if(!$goods){
                    datamsg(0,'商品信息错误');
                }
                if($goods['hasoption'] == 1){
                    $goodsCommonModel = new GoodsCommonModel();
                    $goods['option'] = $goodsCommonModel->getAssembleGoodsOptionHtml($goods_id);
                }
                datamsg(1,'获取商品信息',$goods);
            }else{
                datamsg(0,'缺少商品id参数');
            }

        }
    }

    //根据商品单选属性计算价格调用对应库存
    public function get_goods_price(){
        if(request()->isPost()){
            $supplierId = session('shopsh_id');
            $data = input('post.');
            if(!empty($data['goods_id']) && !empty($data['goods_attr'])){
                $goods_id = $data['goods_id'];

                $goods = Db::name('goods')->where('id',$goods_id)->where('onsale',1)->where('shop_id',$supplierId)->field('id,shop_price,min_price,max_price')->find();
                if($goods){
                    $radiores = Db::name('goods_attr')->alias('a')->field('a.id,a.attr_id')->join('sp_attr b','a.attr_id = b.id','INNER')->where('a.goods_id',$goods_id)->where('b.attr_type',1)->select();
                    if($radiores){
                        if($data['goods_attr'] != '*'){
                            $data['goods_attr'] = trim($data['goods_attr']);
                            $data['goods_attr'] = str_replace('，', ',', $data['goods_attr']);
                            $data['goods_attr'] = rtrim($data['goods_attr'],',');
                            $goods_attr = $data['goods_attr'];

                            $gattr = explode(',', $goods_attr);
                            if($gattr && is_array($gattr)){
                                $radioattr = array();
                                foreach ($radiores as $va){
                                    $radioattr[$va['attr_id']][] = $va['id'];
                                }

                                $gattres = array();
                                foreach ($gattr as $ga){
                                    if(!empty($ga)){
                                        $goodsxs = Db::name('goods_attr')->alias('a')->field('a.id,a.attr_id')->join('sp_attr b','a.attr_id = b.id','INNER')->where('a.id',$ga)->where('a.goods_id',$goods_id)->where('b.attr_type',1)->find();
                                        if($goodsxs){
                                            $gattres[$goodsxs['attr_id']] = $goodsxs['id'];
                                        }else{
                                            $value = array('status'=>0,'mess'=>'商品属性参数错误');
                                            return json($value);
                                        }
                                    }else{
                                        $value = array('status'=>0,'mess'=>'商品属性参数错误');
                                        return json($value);
                                    }
                                }

                                foreach ($radioattr as $key => $val){
                                    if(empty($gattres[$key]) || !in_array($gattres[$key],$val)){
                                        $value = array('status'=>0,'mess'=>'请选择商品属性');
                                        return json($value);
                                    }
                                }

                                foreach ($gattres as $key2 => $val2){
                                    if(empty($radioattr[$key2]) || !in_array($val2, $radioattr[$key2]) ){
                                        $value = array('status'=>0,'mess'=>'商品属性参数错误');
                                        return json($value);
                                    }
                                }
                            }else{
                                $value = array('status'=>0,'mess'=>'商品属性参数错误');
                                return json($value);
                            }

                            $gares = Db::name('goods_attr')->where('id','in',$goods_attr)->where('goods_id',$goods_id)->field('id,attr_price')->select();
                            if($gares){
                                $shop_price = $goods['shop_price'];
                                foreach ($gares as $v){
                                    $shop_price+=$v['attr_price'];
                                }
                                $shop_price=sprintf("%.2f", $shop_price);
                                $prores = Db::name('product')->where('goods_attr',$goods_attr)->where('goods_id',$goods_id)->field('goods_number')->find();
                                if($prores){
                                    $goods_number = $prores['goods_number'];
                                }else{
                                    $goods_number = 0;
                                }
                                $value = array('status'=>1,'mess'=>'获取信息成功','shop_price'=>$shop_price,'goods_number'=>$goods_number);
                            }else{
                                $value = array('status'=>0,'mess'=>'参数错误');
                            }
                        }else{
                            $goods_attr = $data['goods_attr'];

                            if($goods['min_price'] != $goods['max_price']){
                                $value = array('status'=>0,'mess'=>'商品存在价格区间，不能选择全部规格');
                                return json($value);
                            }else{
                                $shop_price = $goods['min_price'];
                                $prores = Db::name('product')->where('goods_id',$goods_id)->field('goods_number')->select();
                                if($prores){
                                    $goods_number = 0;
                                    foreach ($prores as $v){
                                        $goods_number+=$v['goods_number'];
                                    }
                                }else{
                                    $goods_number = 0;
                                }
                                $value = array('status'=>1,'mess'=>'获取信息成功','shop_price'=>$shop_price,'goods_number'=>$goods_number);
                            }
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'参数错误');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'商品已下架或不存在');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少参数');
            }
        }
        return json($value);
    }

    public function postAssemble(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }

        $data = input('post.');
        $data['assembleInfo']['shop_id'] = $supplierId;
        $data['assembleInfo']['apply_time'] = time();
        $data['assembleInfo']['goods_id'] = $data['goodsInfo']['id'];


        $goods = Db::name('goods')->where('id',$data['assembleInfo']['goods_id'])->where('onsale',1)->where('shop_id',$supplierId)->field('id,shop_price,min_price,max_price,hasoption')->find();
        if(!$goods){
            datamsg(0,'商品已下架或不存在');
        }
        if($goods['hasoption'] == 1){
            $scene = 'Assemble.hasoption';
        }else{
            $scene = 'Assemble.nooption';
        }
        $result = $this->validate($data,$scene);
        if(true !== $result){
            datamsg(0,$result);
        }

        $start_time = $data['assembleInfo']['start_time'];
        $end_time = $data['assembleInfo']['end_time'];

        if($start_time >= $end_time){
            datamsg(0,'开始时间需小于结束时间');
        }

        //判断商品活动区间内是否参与活动
        $CommonModel = new CommonModel();
        $activity = $CommonModel->getActivityInfo($data['seckillInfo']['goods_id'],$start_time,$end_time,$supplierId);
        switch ($activity) {
            case 1:
                datamsg(0,'活动时间区间内该商品参与了秒杀活动，新增失败');
                break;
            case 2:
                datamsg(0,'活动时间区间内该商品参与了拼团活动，新增失败');
                break;
            case 3:
                datamsg(0,'活动时间区间内该商品参与了积分换购，新增失败');
                break;
        }

        if($data['goodsInfo']['hasoption'] == 1){
            $optionIdCheckedArr = [];
            foreach ($data['goodsInfo']['option'] as $k => $v){
                if($v['is_assemble'] == 1){
                    $newData = [];
                    $newData['assemble_price'] = $v['assemble_price'];
                    $newData['assemble_stock'] = $v['assemble_stock'];
                    $result = $this->validate($newData,'Assemble.option');
                    if(true !== $result){
                        datamsg(400,$result);
                    }
                    $optionIdCheckedArr[] = $v['id'];
                }else{
                    unset($data['goodsInfo']['option'][$k]);
                }
            }

            $goodsAttr = implode(',',$optionIdCheckedArr);

            if(count($data['goodsInfo']['option']) < 1){
                datamsg(400,'请选择商品规格');
            };


        }

        // 启动事务
        Db::startTrans();
        try{
            foreach ($data['goodsInfo']['option'] as $k=>$v){

                Db::name('goods_option')->where('id',$v['id'])->update([
                    'is_seckill' => 0,
                    'is_assemble' => 1,
                    'is_integral' => 0,
                    'assemble_price' => trim($v['seckill_price']),
                    'assemble_stock' => trim($v['seckill_stock']),
                ]);
            }
            Db::name('assemble')->insert(array(
                'pin_name'=>$data['assembleInfo']['pin_name'],
                'goods_id'=>$data['assembleInfo']['goods_id'],
                'goods_attr'=>$goodsAttr,
                'price'=>empty($data['assembleInfo']['price'])?0:$data['assembleInfo']['price'],
                'stock'=>empty($data['assembleInfo']['stock'])?0:$data['assembleInfo']['stock'],
                'pin_num'=>$data['assembleInfo']['pin_num'],
                'start_time'=>$start_time,
                'end_time'=>$end_time,
                'remark'=>$data['assembleInfo']['remark'],
                'checked'=>0,
                'apply_time'=>$data['assembleInfo']['apply_time'],
                'is_show'=>1,
                'shop_id'=>$data['assembleInfo']['shop_id']
            )); // 提交事务
            Db::commit();
            datamsg(200, '新增拼团活动成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '新增拼团活动失败');
        }

    }

    public function getAssembleInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }
        $id = input('post.id');

        if(!$id){
            datamsg(400, '缺少参数');
        }

        $assembles = Db::name('assemble')->alias('a')->field('a.*,b.hasoption,b.goods_name,b.shop_price,b.total,b.min_price,b.max_price,b.thumb_url,c.shop_name')->join('sp_goods b','a.goods_id = b.id','LEFT')->join('sp_shops c','a.shop_id = c.id','LEFT')->where('a.id',input('id'))->where('a.shop_id',$supplierId)->find();

        if(!$assembles){
            datamsg(400, '缺少参数');
        }
        $webconfig = $this->webconfig;
        $assembles['thumb_url'] = url_format($assembles['thumb_url'], $webconfig['weburl']);

        if($assembles['hasoption'] == 1) {

            $assembles['option'] = Db::name('goods_option')->where('goods_id', $assembles['goods_id'])->order('id asc')->select();
            $goodsSpecs = db('goods_spec')->where('goods_id', $assembles['goods_id'])->column('title');

            foreach ($assembles['option'] as $k => $v) {
                if($v['is_assemble'] == 0){
                    unset($assembles['option'][$k]);
                    continue;
                }
                $assembles['option'][$k]['new_title'] = explode(',', $v['title']);
                $assembles['option'][$k]['new_goods_specs'] = $goodsSpecs;
            }
        }
        if($assembles['checked'] == 0){
            //待审核
            $assembles['zhuangtai'] = 1;
        }elseif($assembles['checked'] == 1 && $assembles['start_time'] > time()){
            //即将开始
            $assembles['zhuangtai'] = 2;
        }elseif($assembles['checked'] == 1 && $assembles['start_time'] <= time() && $assembles['end_time'] > time()){
            //拼团中
            $assembles['zhuangtai'] = 3;
        }elseif($assembles['checked'] == 1 && $assembles['end_time'] <= time()){
            //已结束
            $assembles['zhuangtai'] = 4;
        }elseif($assembles['checked'] == 2){
            //平台关闭
            $assembles['zhuangtai'] = 5;
        }

        datamsg(200, '获取拼团活动详情成功',$assembles);

    }

    public function delete(){
        $supplierId = session('shopsh_id');
        $id = input('id');
        if(!empty($id)){
            $assembles = Db::name('assemble')->where('id',$id)->where('shop_id',$supplierId)->where('is_show',1)->find();
            if($assembles){
                if($assembles['checked'] == 1 && $assembles['finish_status'] == 0){
                    //拼团活动进行中
                    $value = array('status'=>0,'mess'=>'拼团活动进行中，不允许删除');
                    return json($value);
                }

                // 启动事务
                Db::startTrans();
                try{
                    $goodsOptionModel = new GoodsOptionModel();
                    $goodsOptionModel->unSetGoodsOptionAssembleData($assembles['goods_id']);
                    Db::name('assemble')->update(array('is_show'=>0,'id'=>$id));
                    if($assembles['checked'] == 1 && $assembles['end_time'] <= time()){
                        $goods = Db::name('goods')->where('id',$assembles['goods_id'])->field('min_price,zs_price,is_activity')->find();
                        if($goods['min_price'] != $goods['zs_price']){
                            Db::name('goods')->update(array('id'=>$assembles['goods_id'],'zs_price'=>$goods['min_price']));
                        }
                        if($goods['is_activity'] == 1){
                            Db::name('goods')->update(array('id'=>$assembles['goods_id'],'is_activity'=>0));
                        }
                    }
                    // 提交事务
                    Db::commit();
                    $value = array('status'=>1,'mess'=>'删除成功');
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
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
        $supplierId = session('shopsh_id');

        if(input('post.keyword') != ''){
            cookie('pin_keyword',input('post.keyword'),7200);
        }else{
            cookie('pin_keyword',null);
        }

        if(input('post.checked') != ''){
            cookie('pin_checked',input('post.checked'),7200);
        }

        if(input('post.recommend') != ''){
            cookie('pin_recommend',input('post.recommend'),7200);
        }

        if(input('post.starttime') != ''){
            $pinstarttime = strtotime(input('post.starttime'));
            cookie('pinstarttime',$pinstarttime,7200);
        }

        if(input('post.endtime') != ''){
            $pinendtime = strtotime(input('post.endtime'));
            cookie('pinendtime',$pinendtime,7200);
        }

        $where = array();

        $where['a.shop_id'] = $supplierId;
        $where['a.is_show'] = 1;

        if(cookie('pin_keyword')){
            $where['a.pin_name'] = cookie('pin_keyword');
        }

        if(cookie('pin_checked') != ''){
            $pin_checked = (int)cookie('pin_checked');
            if(!empty($pin_checked)){
                switch ($pin_checked){
                    //待审核
                    case 1:
                        $where['a.checked'] = 0;
                        $where['a.finish_status'] = 0;
                        break;
                    //即将开始
                    case 2:
                        $where['a.start_time'] = array('gt',time());
                        $where['a.finish_status'] = array('eq',0);
                        $where['a.checked'] = array('eq',1);
                        break;
                    //拼团中
                    case 3:
                        $where['a.start_time'] = array('elt',time());
                        $where['a.end_time'] = array('gt',time());
                        $where['a.finish_status'] = array('eq',0);
                        $where['a.checked'] = array('eq',1);
                        break;
                    //已结束
                    case 4:
                        $where['a.finish_status'] = array('neq',0);
                        break;
                    //平台关闭
                    case 5:
                        $where['a.checked'] = 2;
                        break;
                }
            }
        }

        if(cookie('pin_recommend') != ''){
            $pin_recommend = (int)cookie('pin_recommend');
            if(!empty($pin_recommend)){
                switch ($pin_recommend){
                    //推荐
                    case 1:
                        $where['a.recommend'] = 1;
                        break;
                    //未推荐
                    case 2:
                        $where['a.recommend'] = 0;
                        break;
                }
            }
        }

        if(cookie('pinendtime') && cookie('pinstarttime')){
            $where['a.apply_time'] = array(array('egt',cookie('pinstarttime')), array('elt',cookie('pinendtime')));
        }

        if(cookie('pinstarttime') && !cookie('pinendtime')){
            $where['a.apply_time'] = array('egt',cookie('pinstarttime'));
        }

        if(cookie('pinendtime') && !cookie('pinstarttime')){
            $where['a.apply_time'] = array('elt',cookie('pinendtime'));
        }


        $list = Db::name('assemble')->alias('a')->field('a.*,b.goods_name')->join('sp_goods b','a.goods_id = b.id','LEFT')->where($where)->order('a.sort esc')->paginate(25);
        $page = $list->render();

        $listres = $list->toArray();
        $list = $listres['data'];

        if($list){
            foreach ($list as $k => $v){
                if($v['start_time'] > time() && $v['checked'] == 1 && $v['finish_status'] == 0){
                    //即将开始
                    $list[$k]['zhuangtai'] = 1;
                }elseif($v['start_time'] <= time() && $v['end_time'] > time() && $v['checked'] == 1 && $v['finish_status'] == 0){
                    //抢购中
                    $list[$k]['zhuangtai'] = 2;
                }elseif($v['finish_status'] == 1){
                    //自动结束
                    $list[$k]['zhuangtai'] = 3;
                }elseif($v['finish_status'] == 2){
                    //手动结束
                    $list[$k]['zhuangtai'] = 4;
                }elseif($v['checked'] == 0){
                    //待审核
                    $list[$k]['zhuangtai'] = 5;
                }elseif($v['checked'] == 2){
                    //审核未通过
                    $list[$k]['zhuangtai'] = 6;
                }

                if($v['goods_attr']){
                    $list[$k]['goods_attr_str'] = '';
                    $gares = Db::name('goods_attr')->alias('a')->field('a.*,b.attr_name')->join('sp_attr b','a.attr_id = b.id','INNER')->where('a.id','in',$v['goods_attr'])->where('a.goods_id',$v['goods_id'])->where('b.attr_type',1)->select();
                    if($gares){
                        foreach ($gares as $key => $val){
                            if($key == 0){
                                $list[$k]['goods_attr_str'] = $val['attr_name'].':'.$val['attr_value'];
                            }else{
                                $list[$k]['goods_attr_str'] = $list[$k]['goods_attr_str'].' '.$val['attr_name'].':'.$val['attr_value'];
                            }
                        }
                    }
                }else{
                    $gares = array();
                    $list[$k]['goods_attr_str'] = '';
                }
            }
        }


        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $search = 1;

        if(cookie('pinstarttime')){
            $this->assign('starttime',cookie('pinstarttime'));
        }

        if(cookie('pinendtime')){
            $this->assign('endtime',cookie('pinendtime'));
        }

        if(cookie('pin_recommend')){
            $this->assign('recommend',cookie('pin_recommend'));
        }

        if(cookie('pin_checked')){
            $this->assign('checked',cookie('pin_checked'));
        }

        if(cookie('pin_keyword')){
            $this->assign('keyword',cookie('pin_keyword'));
        }

        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('filter',10);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //手动结束活动
    public function finishStatus(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $supplierId = $tokenRes['supplier_id'];
            $supplierAdminId = $tokenRes['supplier_admin_id'];
        }

        $id = input('post.id');

        $rushs = Db::name('assemble')->where('id',$id)->where('shop_id',$supplierId)->find();
        if(!$rushs){
            datamsg(400,'参数错误');
        }
        // 启动事务
        Db::startTrans();
        try{
            $data['id'] = $id;
            $data['finish_status'] = 2;
            $data['hd_bs'] = 2;
            $data['finish_time'] = time();
            Db::name('assemble')->update($data);

            // 提交事务
            Db::commit();
            ys_admin_logs('手动结束拼团活动','assemble',$id);
            datamsg(200, '操作成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '操作失败');
        }

    }

//拼团活动列表
    public function orderAssemble(){
        $supplierId = session('shopsh_id');

        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3,10))){
            $filter = 10;
        }

        $where = array();
        $where['a.shop_id'] = $supplierId;
        switch($filter){
            //拼团中
            case 1:
                $where['a.pin_status'] = 0;
                break;
            //拼团成功
            case 2:
                $where['a.pin_status'] = 1;
                break;
            //拼团失败
            case 3:
                $where['a.pin_status'] = 2;
                break;
            //平台关闭
            case 10:
                break;
        }

        $list = db('pintuan')
            ->alias('a')
            ->join('shops b','a.shop_id = b.id','LEFT')
            ->join('goods c','a.goods_id = c.id','LEFT')
            ->join('member d','a.tz_id = d.id','LEFT')
            ->field('a.*,b.shop_name,d.user_name,c.goods_name,c.thumb_url')
            ->where($where)
            ->order('a.time desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign('pnum',$pnum);
        $this->assign('page',$page);
        $this->assign('filter',$filter);
        $this->assign('list',$list);// 赋值数据集

        if(request()->isAjax()){
            return $this->fetch('order_assemble_ajaxpage');
        }else{
            return $this->fetch('order_assemble');
        }
    }

    public function orderAssembleInfo(){
        if(input('id')) {
            $where = [];
            $where['a.pin_id'] = input('id');
            $list = db('order_assemble')
                ->alias('a')
                ->join('order b','a.order_id = b.id','LEFT')
                ->join('member c','a.user_id = c.id','LEFT')
                ->where($where)
                ->field('a.*,b.ordernumber,b.total_price,b.fh_status,b.order_status,b.user_dakuan_status,c.user_name,c.headimgurl')
                ->order('a.addtime esc')
                ->paginate(25)
                ->each(function ($item, $key) {
                    //未支付
                    if($item['state'] == 0){
                        $item['zhuangtai'] = 1;
                        //已取消
                    }elseif(($item['state'] == 1 && $item['user_dakuan_status'] == 1 && $item['order_status'] == 3 ) ||($item['state'] == 0 && $item['order_status'] == 3)){
                        $item['zhuangtai'] = 2;
                        //申请退款
                    }elseif ($item['state'] == 1 && $item['tui_status'] == 1 && $item['dakuan_status'] == 0){
                        $item['zhuangtai'] = 3;
                        //完成退款
                    }elseif($item['state'] == 1 && $item['tui_status'] == 1 && $item['dakuan_status'] == 1){
                        $item['zhuangtai'] = 4;
                        //待发货
                    }elseif($item['state'] == 1 && $item['fh_status'] == 0 && $item['order_status'] == 0 && $item['tui_status'] == 0 && $item['dakuan_status'] == 0){
                        $item['zhuangtai'] = 5;
                        //已发货
                    }elseif($item['state'] == 1 && $item['fh_status'] == 1 && $item['order_status'] == 0 && $item['tui_status'] == 0 && $item['dakuan_status'] == 0){
                        $item['zhuangtai'] = 6;
                        //已完成
                    }elseif($item['state'] == 1 && $item['fh_status'] == 1 && $item['order_status'] == 1 && $item['tui_status'] == 0 && $item['dakuan_status'] == 0){
                        $item['zhuangtai'] = 7;
                    }
                    return $item;
                });
            $page = $list->render();
            if(input('page')){
                $pnum = input('page');
            }else{
                $pnum = 1;
            }

            $this->assign('pnum',$pnum);
            $this->assign('page',$page);
            $this->assign('list',$list);// 赋值数据集
            return $this->fetch();
        }
    }

    //处理排序
    public function order(){
        $data = input('post.');
        if(!empty($data['sort'])){
            foreach ($data['sort'] as $key => $v){
                $data2['sort'] = $v;
                $data2['id'] = $key;
                Db::name('assemble')->update($data2);
            }
            $value = array('status'=>1,'mess'=>'更新排序成功');
        }else{
            $value = array('status'=>0,'mess'=>'未修改任何排序');
        }
        return json($value);
    }
}