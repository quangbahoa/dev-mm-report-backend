<?php
namespace app\shopapi\controller;
use app\admin\model\GoodsOption as GoodsOptionModel;
use app\api\model\DistributionUser;
use app\common\model\Goods as GoodsCommonModel;
use app\shopapi\controller\Common;
use app\admin\model\Common as CommonModel;
use think\Db;

class Seckill extends Common{

    //获取秒杀活动列表
    public function getSeckillList(){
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
        if(!$filter || !in_array($filter, array(1,2,3,4,5,10))){
            $filter = 10;
        }

        $where = array();
        $where['a.shop_id'] = $shopId;
        $where['a.is_show'] = 1;
        switch($filter){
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
            //抢购中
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

        $list = Db::name('seckill')->alias('a')->field('a.*,b.goods_name,b.thumb_url')->join('sp_goods b','a.goods_id = b.id','LEFT')->where($where)->order('a.sort esc')->limit($offset,$perpage)->select();

        if($list){
            foreach ($list as $k => $v){
                $list[$k]['thumb_url'] = url_format($v['thumb_url'],$webconfig['weburl']);
                if($v['start_time'] > time() && $v['checked'] == 1 && $v['finish_status'] == 0){
                    //即将开始
                    $list[$k]['zhuangtai'] = 1;
                    $list[$k]['zhuangtai_name'] = '即将开始';
                }elseif($v['start_time'] <= time() && $v['end_time'] > time() && $v['checked'] == 1 && $v['finish_status'] == 0){
                    //抢购中
                    $list[$k]['zhuangtai'] = 2;
                    $list[$k]['zhuangtai_name'] = '抢购中';
                }elseif($v['finish_status'] == 1){
                    //自动结束
                    $list[$k]['zhuangtai'] = 3;
                    $list[$k]['zhuangtai_name'] = '自动结束';
                }elseif($v['finish_status'] == 2){
                    //手动结束
                    $list[$k]['zhuangtai'] = 4;
                    $list[$k]['zhuangtai_name'] = '手动结束';
                }elseif($v['checked'] == 0){
                    //待审核
                    $list[$k]['zhuangtai'] = 5;
                    $list[$k]['zhuangtai_name'] = '待审核';
                }elseif($v['checked'] == 2){
                    //审核未通过
                    $list[$k]['zhuangtai'] = 6;
                    $list[$k]['zhuangtai_name'] = '审核未通过';
                }

                if($v['goods_attr']){
                    if($v['goods_attr'] != '*'){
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
                }else{
                    $gares = array();
                    $list[$k]['goods_attr_str'] = '';
                }
            }
        }
        datamsg(200, '获取秒杀活动信息成功',set_lang($list));
    }

    //获取商品信息
    public function getGoodsInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        if(!input('post.id')){
            datamsg(400,'缺少商品id参数');
        }
        $goods_id = input('post.id');
        $goods = Db::name('goods')->where('id',$goods_id)->where('onsale',1)->where('shop_id',$shopId)->field('id,max_price,min_price,hasoption')->find();
        if(!$goods){
            datamsg(0,'商品信息错误');
        }
        if($goods['hasoption'] == 1){
            $goodsCommonModel = new GoodsCommonModel();
            $goods['option'] = $goodsCommonModel->getSeckillGoodsOptionHtml($goods_id);
        }
        datamsg(200,'获取商品信息',$goods);
    }

    //根据商品单选属性计算价格调用对应库存
    public function get_goods_price(){
        if(request()->isPost()){
            $shopId = session('shopsh_id');
            $data = input('post.');
            if(!empty($data['goods_id']) && !empty($data['goods_attr'])){
                $goods_id = $data['goods_id'];

                $goods = Db::name('goods')->where('id',$goods_id)->where('onsale',1)->where('shop_id',$shopId)->field('id,shop_price,min_price,max_price')->find();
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

    //新增秒杀活动
    public function postSeckill(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $data = input('post.');
        $data['seckillInfo']['shop_id'] = $shopId;
        $data['seckillInfo']['apply_time'] = time();
        $data['seckillInfo']['goods_id'] = $data['goodsInfo']['id'];

        $goods = Db::name('goods')->where('id',$data['seckillInfo']['goods_id'])->where('onsale',1)->where('shop_id',$shopId)->field('id,shop_price,min_price,max_price,hasoption')->find();
        if(!$goods){
            datamsg(0,'商品已下架或不存在');
        }

        if($goods['seckillInfo']['hasoption'] == 1){
            $scene = 'Seckill.hasoption';
        }else{
            $scene = 'Seckill.nooption';
        }

        $result = $this->validate($data['seckillInfo'],$scene);
        if(true !== $result){
            datamsg(400,$result);
        }

        $startTime = $data['seckillInfo']['start_time'];
        $endTime = $data['seckillInfo']['end_time'];
        if($startTime <= time()){
//                datamsg(0,'开始时间需大于当前时间');
        }
        if($startTime >= $endTime){
            datamsg(400,'开始时间需小于结束时间');
        }

        //判断商品活动区间内是否参与活动
        $CommonModel = new CommonModel();
        $activity = $CommonModel->getActivityInfo($data['seckillInfo']['goods_id'],$startTime,$endTime,$shopId);
        switch ($activity) {
            case 1:
                datamsg(400,'活动时间区间内该商品参与了秒杀活动，新增失败');
                break;
            case 2:
                datamsg(400,'活动时间区间内该商品参与了拼团活动，新增失败');
                break;
            case 3:
                datamsg(400,'活动时间区间内该商品参与了积分换购，新增失败');
                break;
        }
        if($data['goodsInfo']['hasoption'] == 1){
            $optionIdCheckedArr = [];
            foreach ($data['goodsInfo']['option'] as $k => $v){
                if($v['is_seckill'] == 1){
                    $newData = [];
                    $newData['seckill_price'] = $v['seckill_price'];
                    $newData['seckill_stock'] = $v['seckill_stock'];
                    $result = $this->validate($newData,'Seckill.option');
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
        }else{
            $goodsAttr = '';
        }
        // 启动事务
        Db::startTrans();
        try{
            foreach ($data['goodsInfo']['option'] as $k=>$v){

                Db::name('goods_option')->where('id',$v['id'])->update([
                    'is_seckill' => 1,
                    'is_assemble' => 0,
                    'is_integral' => 0,
                    'seckill_price' => trim($v['seckill_price']),
                    'seckill_stock' => trim($v['seckill_stock'])
                ]);
            }
             Db::name('seckill')->insert(array(
                'activity_name'=>$data['seckillInfo']['activity_name'],
                'goods_id'=>$data['seckillInfo']['goods_id'],
                'goods_attr'=>$goodsAttr,
                'price'=>empty($data['seckillInfo']['price'])?0:$data['seckillInfo']['price'],
                'stock'=>empty($data['seckillInfo']['stock'])?0:$data['seckillInfo']['stock'],
                'xznum'=>$data['seckillInfo']['xznum'],
                'start_time'=>$startTime,
                'end_time'=>$endTime,
                'remark'=>$data['seckillInfo']['remark'],
                'apply_time'=>$data['seckillInfo']['apply_time'],
                'is_show'=>1,
                'shop_id'=>$data['seckillInfo']['shop_id']
            ));
            // 提交事务
            Db::commit();
            datamsg(200, '新增秒杀活动成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '新增秒杀活动失败');
        }
    }

    //获取秒杀活动详情
    public function getSeckillInfo(){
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
        $rushs = Db::name('seckill')->alias('a')->field('a.*,b.hasoption,b.goods_name,b.shop_price,b.min_price,b.max_price,b.thumb_url,c.shop_name')->join('sp_goods b','a.goods_id = b.id','LEFT')->join('sp_shops c','a.shop_id = c.id','LEFT')->where('a.id',$id)->where('a.shop_id',$shopId)->find();
        if(!$rushs){
            datamsg(400, '找不到相关信息');
        }
        $webconfig = $this->webconfig;
        $rushs['thumb_url'] = url_format($rushs['thumb_url'], $webconfig['weburl']);

        if($rushs['hasoption'] == 1){
            $rushs['option'] = Db::name('goods_option')->where('goods_id', $rushs['goods_id'])->order('id asc')->select();
            $goodsSpecs = db('goods_spec')->where('goods_id',$rushs['goods_id'])->column('title');
            foreach ($rushs['option'] as $k => $v){
                if($v['is_seckill'] == 0){
                    unset($rushs['option'][$k]);
                    continue;
                }
                $rushs['option'][$k]['new_title'] = explode(',', $v['title']);
                $rushs['option'][$k]['new_goods_specs'] = $goodsSpecs;
            }
        }



        if($rushs['checked'] == 0){
            //待审核
            $rushs['zhuangtai'] = 1;
        }elseif($rushs['checked'] == 1 && $rushs['start_time'] > time()){
            //即将开始
            $rushs['zhuangtai'] = 2;
        }elseif($rushs['checked'] == 1 && $rushs['start_time'] <= time() && $rushs['end_time'] > time()){
            //抢购中
            $rushs['zhuangtai'] = 3;
        }elseif($rushs['checked'] == 1 && $rushs['end_time'] <= time()){
            //已结束
            $rushs['zhuangtai'] = 4;
        }elseif($rushs['checked'] == 2){
            //平台关闭
            $rushs['zhuangtai'] = 5;
        }

        datamsg(200, '获取秒杀活动详情成功',$rushs);

    }

    public function delete(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $id = input('id');
        if(empty($id)){
            datamsg(400, '未选中任何数据');
        }
        $rushs = Db::name('seckill')->where('id',$id)->where('shop_id',$shopId)->where('is_show',1)->find();
        if(!$rushs){
            datamsg(400, '找不到相关信息');
        }
        if($rushs['checked'] == 1 && $rushs['finish_status'] == 0){
            //秒杀活动进行中
            datamsg(400, '秒杀活动进行中，不允许删除');
        }

        // 启动事务
        Db::startTrans();
        try{
            $goodsOptionModel = new GoodsOptionModel();
            $goodsOptionModel->unSetGoodsOptionSeckillData($rushs['goods_id']);
            Db::name('seckill')->update(array('is_show'=>0,'id'=>$id));
            if($rushs['checked'] == 1 && $rushs['end_time'] <= time()){
                $goods = Db::name('goods')->where('id',$rushs['goods_id'])->field('min_price,zs_price,is_activity')->find();
                if($goods['min_price'] != $goods['zs_price']){
                    Db::name('goods')->update(array('id'=>$rushs['goods_id'],'zs_price'=>$goods['min_price']));
                }
                if($goods['is_activity'] == 1){
                    Db::name('goods')->update(array('id'=>$rushs['goods_id'],'is_activity'=>0));
                }
            }
            // 提交事务
            Db::commit();
            datamsg(200, '删除成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(200, '删除失败');
        }
    }


    public function ceshi(){
        $goodres = Db::name('goods')->field('id,shop_price')->select();

        foreach($goodres as $v){
            $radiores = Db::name('goods_attr')->alias('a')->field('a.id,a.attr_id,a.attr_value,a.attr_price')->join('sp_attr b','a.attr_id = b.id','INNER')->where('a.goods_id',$v['id'])->where('b.attr_type',1)->select();
            if($radiores){
                $radioattr = array();
                foreach ($radiores as $cv){
                    $radioattr[$cv['attr_id']][] = $cv;
                }

                $radioprice = array();
                foreach ($radioattr as $zk =>$zv){
                    foreach ($zv as $zval){
                        $radioprice[$zk][] = $zval['attr_price'];
                    }
                }

                $min_attr_price = 0;
                $max_attr_price = 0;

                foreach ($radioprice as $rv){
                    $min_attr_price+=min($rv);
                    $max_attr_price+=max($rv);
                }

                $min_shop_price = $v['shop_price']+$min_attr_price;
                $max_shop_price = $v['shop_price']+$max_attr_price;
            }else{
                $min_shop_price = $v['shop_price'];
                $max_shop_price = $v['shop_price'];
            }
            Db::name('goods')->update(array('min_price'=>$min_shop_price,'max_price'=>$max_shop_price,'id'=>$v['id']));
        }

    }

    public function search(){
        $shopId = session('shopsh_id');

        if(input('post.keyword') != ''){
            cookie('rush_keyword',input('post.keyword'),7200);
        }else{
            cookie('rush_keyword',null);
        }

        if(input('post.checked') != ''){
            cookie('rush_checked',input('post.checked'),7200);
        }

        if(input('post.recommend') != ''){
            cookie('rush_recommend',input('post.recommend'),7200);
        }

        if(input('post.starttime') != ''){
            $rushstarttime = strtotime(input('post.starttime'));
            cookie('rushstarttime',$rushstarttime,7200);
        }

        if(input('post.endtime') != ''){
            $rushendtime = strtotime(input('post.endtime'));
            cookie('rushendtime',$rushendtime,7200);
        }

        $where = array();

        $where['a.shop_id'] = $shopId;
        $where['a.is_show'] = 1;

        if(cookie('rush_keyword')){
            $where['a.activity_name'] = cookie('rush_keyword');
        }

        if(cookie('rush_checked') != ''){
            $rush_checked = (int)cookie('rush_checked');
            if(!empty($rush_checked)){
                switch ($rush_checked){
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
                    //抢购中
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

        if(cookie('rush_recommend') != ''){
            $rush_recommend = (int)cookie('rush_recommend');
            if(!empty($rush_recommend)){
                switch ($rush_recommend){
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

        if(cookie('rushendtime') && cookie('rushstarttime')){
            $where['a.apply_time'] = array(array('egt',cookie('rushstarttime')), array('elt',cookie('rushendtime')));
        }

        if(cookie('rushstarttime') && !cookie('rushendtime')){
            $where['a.apply_time'] = array('egt',cookie('rushstarttime'));
        }

        if(cookie('rushendtime') && !cookie('rushstarttime')){
            $where['a.apply_time'] = array('elt',cookie('rushendtime'));
        }


        $list = Db::name('seckill')->alias('a')->field('a.*,b.goods_name')->join('sp_goods b','a.goods_id = b.id','LEFT')->where($where)->order('a.sort esc')->paginate(25);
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

        if(cookie('rushstarttime')){
            $this->assign('starttime',cookie('rushstarttime'));
        }

        if(cookie('rushendtime')){
            $this->assign('endtime',cookie('rushendtime'));
        }

        if(cookie('rush_recommend')){
            $this->assign('recommend',cookie('rush_recommend'));
        }

        if(cookie('rush_checked')){
            $this->assign('checked',cookie('rush_checked'));
        }

        if(cookie('rush_keyword')){
            $this->assign('keyword',cookie('rush_keyword'));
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
            $shopId = $tokenRes['shop_id'];
            $adminId = $tokenRes['shop_admin_id'];
        }

        $id = input('post.id');

        $rushs = Db::name('seckill')->where('id',$id)->where('shop_id',$shopId)->find();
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
            Db::name('seckill')->update($data);

            // 提交事务
            Db::commit();
            ys_admin_logs('手动结束秒杀活动','seckill',$id);
            datamsg(200, '操作成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '操作失败');
        }
    }

    //处理排序
    public function order(){
        $data = input('post.');
        if(!empty($data['sort'])){
            foreach ($data['sort'] as $key => $v){
                $data2['sort'] = $v;
                $data2['id'] = $key;
                Db::name('seckill')->update($data2);
            }
            $value = array('status'=>1,'mess'=>'更新排序成功');
        }else{
            $value = array('status'=>0,'mess'=>'未修改任何排序');
        }
        return json($value);
    }

}