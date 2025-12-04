<?php

namespace app\shopapi\controller;

use app\Service\ShopService;
use think\Db;
use think\Loader;

class Info extends Common{

    //店铺信息
    public function shop(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }
        $type = input('post.type');

        if ($type == 1){
            $info = Db::name('shops')
                ->field('shop_name,logo,contacts,telephone,shop_desc,search_keywords,fenxiao,fenxiao_ratio')
                ->where('id',$shopId)
                ->find();
            datamsg(200,'成功',$info);
        }else{
            $data = [];


            $validate = ShopService::shopInfoValidate(input('post.'), $shopId);
            if ($validate !== true){
                datamsg(400, $validate);
            }

            if (empty(input('post.fenxiao'))) {
                $data['fenxiao'] = 0;
                $data['fenxiao_ratio'] = 0;
            } else {
                $data['fenxiao']=input('post.fenxiao');
                $data['fenxiao_ratio'] = input('post.fenxiao_ratio');
            }
            if (input('post.shop_name')) $data['shop_name'] = input('post.shop_name');
            if (input('post.logo')) $data['logo'] = input('post.logo');
            if (input('post.contacts')) $data['contacts'] = input('post.contacts');
            if (input('post.telephone')) $data['telephone'] = input('post.telephone');
            if (input('post.shop_desc')) $data['shop_desc'] = input('post.shop_desc');
            if (input('post.search_keywords')) $data['search_keywords'] = input('post.search_keywords');

            if (vnPhoneCheck($data['telephone']) == false){
                datamsg(400,'手机格式不正确');
            }
            $re = Db::name('shops')->where('id',$shopId)->update($data);
            datamsg(200,'成功');
        }
    }

    //经营类目
    public function cate(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        $list = Db::name('manage_cate')->alias('a')
//            ->join('category b','b.id = a.cate_id')
            ->field('a.cate_id,a.checked,a.apply_time,a.checked_time,a.refuse')
            ->where('a.shop_id',$shopId)
            ->order('apply_time','DESC')
            // ->order(['checked'=>'asc','apply_time'=>'ASC'])
            ->select();
        foreach ($list as &$item){
            $item['cate_name'] = getCateLangName($item['cate_id'],$this->langCode);
        }
        datamsg(200,'成功',$list);
    }

    //新增经营类目/保存提交
    public function category(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];

        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }
        $type = input('post.type');

        if ($type == 1){//新增类目列表
            //已经添加的类目
            $is_cate = Db::name('manage_cate')
                ->where('shop_id',$shopId)
                ->where('checked','neq',2)
                ->column('cate_id');

            $list = Db::name('category')
                ->field('id,cate_name')
                ->where(['pid'=>0,'is_show'=>1])
                ->where('id','not in',$is_cate)
                ->order(['sort'=>'asc','id'=>'asc'])
                ->select();
            foreach ($list as &$item){
                $item['cate_name'] = getCateLangName($item['id'],$this->langCode);
            }
            datamsg(200, '成功',$list);
        }else{
            //新增提交
            if (!input('post.id')){
                datamsg(400,'参数错误');
            }
            $id = input('post.id');
            $is_set = Db::name('manage_cate')
                    ->where('shop_id', $shopId)
                    ->where('cate_id', $id)
                    ->where('checked', 'neq', 2)
                    ->count() > 0;
            if ($is_set) {
                datamsg(400, '已存在');
            }

            $re = Db::name('manage_cate')->insert([
                'shop_id'=>$shopId,
                'cate_id'=>$id,
                'apply_time'=>time(),
            ]);

            if ($re){
                datamsg(200,'成功');
            }else{
                datamsg(200,'失败');
            }
        }
    }

    //入驻资料
    public function apply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shop_admin_id = $tokenRes['shop_admin_id'];

        $info = Db::name('apply_info')->alias('a')
            ->join('manage_apply b','b.apply_id = a.id')
            ->field('a.*,b.cate_id')
            ->where(['a.shop_admin_id'=>$shop_admin_id,'a.checked'=>1])
            ->order('a.id','DESC')
            ->find();
        $info['cate_name'] = getCateLangName($info['cate_id'],$this->langCode);;

        datamsg(200, '成功',$info);
    }

    //服务信息
    public function service(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
            $shop_admin_id = $tokenRes['shop_admin_id'];
        }

        $list = Db::name('shop_service')->alias('a')
            ->join('sertion b','b.id = a.ser_id')
            ->field('a.id,a.status,a.sort,b.ser_name')
            ->where('a.shop_id',$shopId)
            ->order(['a.sort'=>'asc','a.id'=>'desc'])
            ->select();
        datamsg(200, '成功',$list);
    }

    //获取/新增服务
    public function get_service(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if (!input('post.type') || !in_array(input('post.type'),[1,2])){
            datamsg(400,'参数错误');
        }
        $type = input('post.type');

        if ($type == 1){
            //获取所有服务项
            $list = Db::name('sertion')->where('is_show',1)->field('id,ser_name')->select();
            datamsg(200, '成功',$list);
        }else{
            //保存服务项
            if (input('post.sort')){
                $data['sort'] = input('post.sort');
            }
            if (input('post.status')){
                $data['status'] = input('post.status');
            }
            if (input('post.id')){//编辑
                if (input('post.del') && input('post.del') == 1){
                    Db::name('shop_service')->where(['shop_id'=>$shopId,'id'=>input('post.id')])->delete();
                }else{
                    if (!input('post.ser_id')){
                        datamsg(400,'参数错误');
                    }
                    $data['ser_id'] = input('post.ser_id');
                    $is_set = Db::name('shop_service')->where(['shop_id'=>$shopId,'ser_id'=>input('post.ser_id')])->where('id','<>',input('post.id'))->find();
                    if ($is_set){
                        datamsg(400,'服务项已存在');
                    }
                    Db::name('shop_service')->where('id',input('post.id'))->update($data);
                }
            }else{//新增
                if (!input('post.ser_id')){
                    datamsg(400,'参数错误');
                }
                $is_set = Db::name('shop_service')->where(['shop_id'=>$shopId,'ser_id'=>input('post.ser_id')])->find();
                if ($is_set){
                    datamsg(400,'服务项已存在');
                }
                $data['ser_id'] = input('post.ser_id');
                $data['shop_id'] = $shopId;
                Db::name('shop_service')->insert($data);//ser_id
            }
            datamsg(200, '成功');
        }
    }

    //假期列表
    public function holiday(){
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

        $list = Db::name('shop_vacation')
            ->field('id,start,end,day,is_end')
            ->where('shop_id',$shopId)
            ->order(['start'=>'desc','id'=>'asc'])
            ->paginate($size)
            ->each(function ($v){
                if ($v['is_end'] == 1){
                    $v['status'] = 3;//提前结束
                }else{
                    if ($v['start'] > time()){
                        $v['status'] = 1;//未开始
                    } elseif ($v['start'] < time() && ($v['end'] + 86399) > time()) {
                        $v['status'] = 2;//假期中
                    }else{
                        $v['status'] = 3;//已结束
                    }
                }
                return $v;
            });

        //本月剩余假期
        $year = date('Y');
        $month = date('m');
        $count = Db::name('shop_date')->where(['shop_id'=>$shopId,'year'=>$year,'month'=>$month])->count();
        //后台设置每月最大天数
        $day_config = Db::name('config')->where('ename','shop_vacation')->value('value');
        if (empty($day_config)) $day_config = 5;
        $day = $day_config - $count;

        datamsg(200,'获取订单信息成功',['date'=>set_lang($list),'surplus_day'=>$day]);
    }

    //新增/编辑假期
    public function vacation(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }

        if(!input('post.start') || !input('post.end')){
            datamsg(400,'参数错误');
        }

        $start = strtotime(input('post.start'));
        $end = strtotime(input('post.end'));

        $id = !input('post.id') ? 0 : input('post.id');

        //验证
        $check = $this->check($start,$end,$shopId,$id);
        if ($check['status'] == 0){
            datamsg(0,$check['msg']);
        }

        // 启动事务
        Db::startTrans();
        try {
            if ($id > 0){
                //编辑
                Db::name('shop_vacation')->where(['id'=>$id,'shop_id'=>$shopId])->update([
                    'start'=>$start,
                    'end'=>$end,
                    'day'=>$check['day_total'],
                ]);
                //删除之前的关联记录
                Db::name('shop_date')->where(['vacation_id'=>$id,'shop_id'=>$shopId])->delete();
                $vacation_id = $id;
            }else{
                //新增
                $add = Db::name('shop_vacation')->insertGetId([
                    'shop_id'=>$shopId,
                    'start'=>$start,
                    'end'=>$end,
                    'day'=>$check['day_total'],
                ]);
                $vacation_id = $add;
            }

            //增加假期日期关联
            while ($start <= $end){
                $data[] = [
                    'shop_id'=>$shopId,
                    'vacation_id'=>$vacation_id,
                    'date'=>date('Y-m-d',$start),
                    'year'=>date('Y',$start),
                    'month'=>date('n',$start),
                    'day'=>date('j',$start),
                ];
                $start = strtotime('+1 day',$start);
            }
            Db::name('shop_date')->insertAll($data);

            //提交事务
            Db::commit();
            datamsg(1,'成功');
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(0,'失败',$e->getMessage());
        }
    }

    //留言列表
    public function message(){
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

        $list = Db::name('leave_message')->alias('a')
            ->join('member b','a.user_id=b.id')
            ->field('a.id,a.content,a.reply,a.add_time,a.reply_time,b.user_name,b.headimgurl')
            ->where('a.shop_id',$shopId)
            ->order('a.add_time desc')
            ->paginate($size);
        datamsg(200, '成功', $list);
    }

    //留言详情
    public function messageInfo(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $id = input('param.id') ;
        if(!is_numeric($id)){
            datamsg(400,'参数错误');
        }
        $info = Db::name('leave_message')->where('id',$id)->find();
        $goodsInfo = Db::name('goods')->alias('a')
            ->join('goods_shop b','a.id=b.goods_id')
            ->where(['a.id'=>$info['goods_id'],'b.id'=>$info['goods_shop_id']])
            ->field('b.price,a.thumb_url')
            ->find();
        $info['price'] = $goodsInfo['price'];
        $info['thumb_url'] = $goodsInfo['thumb_url'];
        $info['goods_name'] = getGoodsLangName($info['goods_id'],$this->langCode);

        datamsg(200, '成功', $info);
    }

    //回复留言
    public function messageReply(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        }
        $shopId = $tokenRes['shop_id'];
        $id = input('param.id') ;
        $reply = input('param.reply') ;
        if(!is_numeric($id)||!$reply){
            datamsg(400,'参数错误');
        }
        $res = Db::name('leave_message')->where('id',$id)->update(['reply'=>$reply,'reply_time'=>time()]);
        if($res){
            datamsg(200, '成功');
        }else{
            datamsg(200, '失败');
        }
    }

    //验证假期
    public function check($start,$end,$shopId,$id=0){
        if ($start > $end){
            return ['status'=>0,'msg'=>'开始日期不能大于结束日期'];
        }
        if ($start < strtotime(date('Y-m-d 00:00:00'))){
            return ['status'=>0,'msg'=>'开始日期错误'];
        }

        $res = Db::name('shop_vacation')
            ->where(function ($q) use ($shopId,$start,$end,$id){
                $where = ['shop_id'=>['=',$shopId],'start'=>['between',[$start,$end]]];
                if ($id > 0) $where['id'] = ['neq',$id];
                $q->where($where);
            })->whereOr(function ($q) use ($shopId,$start,$end,$id){
                $where = ['shop_id'=>['=',$shopId],'end'=>['between',[$start,$end]]];
                if ($id > 0) $where['id'] = ['neq',$id];
                $q->where($where);
            })->whereOr(function ($q) use ($shopId,$start,$end,$id){
                $where = ['shop_id'=>['=',$shopId],'start'=>['<',$start],'end'=>['>',$end]];
                if ($id > 0) $where['id'] = ['neq',$id];
                $q->where($where);
            })->select();
        if (!empty($res)){
            return ['status'=>0,'msg'=>'假期已存在'];
        }

        //后台设置每月最大天数
        $day_config = Db::name('config')->where('ename','shop_vacation')->value('value');
        if (empty($day_config)) $day_config = 5;

        $day_total = (($end - $start) / 86400) + 1;//本次设置的假期总天数
        if ($day_total > $day_config){
            return ['status'=>0,'msg'=>'超过剩余可休假天数'];
        }

        $year_start = date('Y',$start);//设置的开始年份
        $month_start = date('n',$start);//设置的开始月份
        $year_end = date('Y',$end);//设置的结束年份
        $month_end = date('n',$end);//设置的结束月份

        //开始月份已添加假期天数
        $start_have = Db::name('shop_date')->where(['shop_id'=>$shopId,'year'=>$year_start,'month'=>$month_start]);
        if ($id > 0){
            $start_have = $start_have->where('vacation_id','neq',$id);
        }
        $start_have = $start_have->count();

        //结束月份已添加假期天数
        $end_have = Db::name('shop_date')->where(['shop_id'=>$shopId,'year'=>$year_end,'month'=>$month_end]);
        if ($id > 0){
            $end_have = $end_have->where('vacation_id','neq',$id);
        }
        $end_have = $end_have->count();

        //设置的日期在同年且同月
        if (date('Y',$start) == date('Y',$end) && date('n',$start) == date('n',$end)){
            if ($day_total > ($day_config - $start_have)){
                return ['status'=>0,'msg'=>'超过剩余可休假天数'];
            }
        }else{
            //设置的日期不在同月
            $start_set = date('t') - date('j',$start) + 1;//开始月份休假天数
            $end_set = date('j',$end);//结束月份休假天数
            if ($start_set > ($day_config - $start_have)){
                return ['status'=>0,'msg'=>'超过剩余可休假天数'];
            }
            if ($end_set > ($day_config - $end_have)){
                return ['status'=>0,'msg'=>'超过剩余可休假天数'];
            }
        }
        return ['status'=>1,'day_total'=>$day_total];
    }

    public function vacationend(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else {
            $shopId = $tokenRes['shop_id'];
        }
        $id = input('post.id');
        $shopVacation = Db::name('shop_vacation')->where('id', $id)->find();
        $start = strtotime(date("Y-m-d H:i:s",strtotime("+1 day")));
        while ($start <= $shopVacation['end'] + 86399) {
            $where = [
                'shop_id' => $shopId,
                'vacation_id' => $id,
                'date' => date('Y-m-d', $start),
                'year' => date('Y', $start),
                'month' => date('n', $start),
                'day' => date('j', $start),
            ];
            Db::name('shop_date')->where($where)->delete();
            $start = strtotime('+1 day', $start);
        }
        Db::name('shop_vacation')->where('id',$id)->update(['is_end'=>1]);
        datamsg(200,'成功');
    }

}
