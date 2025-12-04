<?php
namespace app\admin\controller;
use app\admin\controller\Common;
use app\admin\model\GoodsMinpriceTask;
use TencentCloud\Dnspod\V20210323\DnspodClient;
use think\Db;

class Shops extends Common{

    public function lst(){
        $where = [];
        if (input('email') != null){
            $where['member.email'] = input('email');
            $this->assign('email',input('email'));
        }
        if (input('starttime') != null || input('endtime') != null){
            $startTime = input('starttime');
            $endTime = input('endtime');

            if ($startTime && $endTime) {
                // 如果两个时间都提供，设置时间范围
                $where['a.addtime'] = ['between', [strtotime($startTime), strtotime($endTime)]];
            } elseif ($startTime) {
                // 仅提供开始时间
                $where['a.addtime'] = ['>=', strtotime($startTime)];
            } elseif ($endTime) {
                // 仅提供结束时间
                $where['a.addtime'] = ['<=', strtotime($endTime)];
            }
        }


        $list = Db::name('shops')->alias('a')
            ->field('a.id,member.email,a.shop_name,a.contacts,a.telephone,a.open_status,a.addtime,b.total_balance,d.pro_name,f.city_name,u.area_name,a.service_rate')
            ->join('sp_shop_wallet b','a.id = b.shop_id','LEFT')
            ->join('sp_province d','a.pro_id = d.id','LEFT')
            ->join('sp_city f','a.city_id = f.id','LEFT')
            ->join('sp_area u','a.area_id = u.id','LEFT')
            ->join('sp_member member','a.id = member.shop_id','LEFT')
            ->where('a.id','neq',1)
            ->where($where)
            ->order('a.addtime desc')
            ->paginate(25);

        $count = Db::name('shops')->where('id','neq',1)->count();
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $prores = Db::name('province')->field('id,pro_name,zm')->order('sort asc')->select();
        $industryres = Db::name('industry')->where('is_show',1)->field('id,industry_name')->order('sort asc')->select();
        $this->assign(array(
            'list'=>$list,
            'count'=>$count,
            'page'=>$page,
            'pnum'=>$pnum,
            'prores'=>$prores,
            'industryres'=>$industryres,
        ));

        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //修改状态
    public function gaibian(){
        $id = input('post.id');
        $name = input('post.name');
        $value = input('post.value');
        $data[$name] = $value;
        $data['id'] = $id;
        $count = Db::name('shops')->update($data);
        $goodsIdArr = Db::name('goods_shop')->where('shop_id', $id)->column("goods_id");
        $add = [];
        foreach ($goodsIdArr as $goods_id) {
            $addRow = ['shop_id' => $id, 'goods_id' => $goods_id];
            $add[] = $addRow;
        }
        $GoodsMinpriceTask = new GoodsMinpriceTask();
        $GoodsMinpriceTask->saveAll($add);
        if($count > 0){
            ys_admin_logs('改变商家开启或关闭状态','shops',$id);
            $result = 1;
        }else{
            $result = 0;
        }
        return $result;
    }

    public function getcitylist(){
        if(request()->isPost()){
            $pro_id = input('post.pro_id');
            if($pro_id){
                $cityres = Db::name('city')->where('pro_id',$pro_id)->field('id,city_name,zm')->order('sort asc')->select();
                if(empty($cityres)){
                    $cityres = 0;
                }
                return $cityres;
            }
        }
    }

    public function getarealist(){
        if(request()->isPost()){
            $city_id = input('post.city_id');
            if($city_id){
                $areares = Db::name('area')->where('city_id',$city_id)->field('id,area_name,zm')->order('sort asc')->select();
                if(empty($areares)){
                    $areares = 0;
                }
                return $areares;
            }
        }
    }


    public function info(){
        if(input('shop_id')){
            $id = input('shop_id');
            if($id != 1){
                $shops = Db::name('shops')->alias('a')
                    ->field('a.*,b.total_balance,d.pro_name,f.city_name,u.area_name')
                    ->join('sp_shop_wallet b','a.id = b.shop_id','LEFT')
                    ->join('sp_province d','a.pro_id = d.id','LEFT')
                    ->join('sp_city f','a.city_id = f.id','LEFT')
                    ->join('sp_area u','a.area_id = u.id','LEFT')
                    ->where('a.id',$id)
                    ->find();
                if($shops['user_id']){
                    $shops['user_name'] = db('member')->where('id',$shops['user_id'])->value('user_name');
                }
                $applys = Db::name('apply_info')->where('shop_id',$id)->where('checked',1)->find();
                $rz_orders = Db::name('rz_order')
                    ->where('apply_id',$applys['id'])
                    ->where('state',1)
                    ->find();
                if($shops && $applys){

                    //判断平台是否安装了商家等级插件
                    $plugin = ['install'=>0,"level_name"=>""];
                    $plugin_shoplevel = Db::name("plugin")->where(["name"=>"shoplevel","status"=>1,"isclose"=>1])->count();
                    if($plugin_shoplevel){
                        $plugin['install'] = 1;
                        $level_name = Db::name("plugin_shoplevel_user")->where(["shop_id"=>$id,"status"=>1])->order("shoplevel_id","DESC")->value("level_name");
                        $plugin['level_name'] = $level_name ? $level_name : "默认等级";
                    }
                    $this->assign("plugin",$plugin);


                    if(input('s')){
                        $this->assign('search',input('s'));
                    }
                    $this->assign('shops',$shops);
                    $this->assign('applys',$applys);
                    $this->assign('rz_orders',$rz_orders);
                    return $this->fetch();
                }else{
                    $this->error('参数错误');
                }
            }else{
                $this->error('缺少参数');
            }
        }else{
            $this->error('缺少参数');
        }
    }

    public function edit(){
        if(request()->isPost()){
            $data = input('post.');
            $shops = Db::name('shops')->where('id',$data['id'])->field('id,logo')->find();
            if($shops){
                Db::name('shops')->where('id',$data['id'])->update([
                    'tag_id'=>$data['tag_id'] ? $data['tag_id'] : 0,
                    'waiter_id'=>$data['shop_waiter'] ? $data['shop_waiter'] : 0,
                ]);
                $value = array('status'=>1,'mess'=>'保存信息成功');
            }else{
                $value = array('status'=>0,'mess'=>'找不到相关商店信息');
            }
            return json($value);
        }else{
            if(input('shop_id')){
                $id = input('shop_id');

                $shops = Db::name('shops')->alias('a')
                    ->field('a.*,b.total_balance,d.pro_name,f.city_name,u.area_name')
                    ->join('sp_shop_wallet b','a.id = b.shop_id','LEFT')
                    ->join('sp_province d','a.pro_id = d.id','LEFT')
                    ->join('sp_city f','a.city_id = f.id','LEFT')
                    ->join('sp_area u','a.area_id = u.id','LEFT')
                    ->where('a.id',$id)
                    ->find();
                if($shops['user_id']){
                    $shops['user_info'] = db('member')->where('id',$shops['user_id'])->find();
                }
                if($shops){
                    if(input('s')){
                        $this->assign('search',input('s'));
                    }
                    $industryres = Db::name('industry')->where('is_show',1)->field('id,industry_name')->order('sort asc')->select();
                    $prores = Db::name('province')->where('checked',1)->where('pro_zs',1)->field('id,pro_name,zm')->order('sort asc')->select();
                    $cityres = Db::name('city')->where('pro_id',$shops['pro_id'])->field('id,city_name,zm')->order('sort asc')->select();
                    $areares = Db::name('area')->where('city_id',$shops['city_id'])->field('id,area_name,zm')->select();
                    $agents = db('agent')->alias('a')->where('a.checked',1)->field('a.*,b.user_name')->join('member b','a.user_id = b.id')->select();

                    //标签
                    $tag = Db::name('shop_tag')->where(['status'=>1,'type'=>1])->select();

                    //店小二
                    $shop_waiter = Db::name('shop_waiter')->where('status',1)->select();

                    $this->assign('pnum', input('page'));
                    $this->assign('prores',$prores);
                    $this->assign('cityres',$cityres);
                    $this->assign('areares',$areares);
                    $this->assign('industryres',$industryres);
                    $this->assign('agents',$agents);
                    $this->assign('shops',$shops);
                    $this->assign('tag',$tag);
                    $this->assign('shop_waiter',$shop_waiter);
                    return $this->fetch();
                }else{
                    $this->error('参数错误');
                }
            }else{
                $this->error('缺少参数');
            }
        }

    }


    public function search(){
        if(input('post.keyword') != ''){
            cookie('shops_keyword',input('post.keyword'),7200);
        }else{
            cookie('shops_keyword',null);
        }

        if(input('post.search_type') != ''){
            cookie('shops_type',input('post.search_type'),7200);
        }

        if(input('post.starttime') != ''){
            $shopsstarttime = strtotime(input('post.starttime'));
            cookie('shopsstarttime',$shopsstarttime,3600);
        }

        if(input('post.endtime') != ''){
            $shopsendtime = strtotime(input('post.endtime'));
            cookie('shopsendtime',$shopsendtime,3600);
        }

        if(input('post.pro_id') != ''){
            cookie("shops_pro_id", input('post.pro_id'), 7200);
        }

        if(input('post.city_id') != ''){
            cookie("shops_city_id", input('post.city_id'), 7200);
        }

        if(input('post.area_id') != ''){
            cookie("shops_area_id", input('post.area_id'), 7200);
        }

        $where = array();

        $where['a.id'] = array('neq',1);

        if(cookie('shops_pro_id') != ''){
            $proid = (int)cookie('shops_pro_id');
            if($proid != 0){
                $where['a.pro_id'] = $proid;
            }
        }

        if(cookie('shops_city_id') != ''){
            $cityid = (int)cookie('shops_city_id');
            if($cityid != 0){
                $where['a.city_id'] = $cityid;
            }
        }

        if(cookie('shops_area_id') != ''){
            $areaid = (int)cookie('shops_area_id');
            if($areaid != 0){
                $where['a.area_id'] = $areaid;
            }
        }

        if(cookie('shops_type')){
            if(cookie('shops_type') == 1 && cookie('shops_keyword')){
                $where['a.shop_name'] = array('like', '%' . cookie('shops_keyword') . '%');
            }elseif(cookie('shops_type') == 2 && cookie('shops_keyword')){
                $where['a.telephone'] = array('like', '%' . cookie('shops_keyword') . '%');
            }
        }

        if(cookie('shopsendtime') && cookie('shopsstarttime')){
            $where['a.addtime'] = array(array('egt',cookie('shopsstarttime')), array('lt',cookie('shopsendtime')));
        }

        if(cookie('shopsstarttime') && !cookie('shopsendtime')){
            $where['a.addtime'] = array('egt',cookie('shopsstarttime'));
        }

        if(cookie('shopsendtime') && !cookie('shopsstarttime')){
            $where['a.addtime'] = array('lt',cookie('shopsendtime'));
        }


        $list = Db::name('shops')->alias('a')
            ->field('a.id,a.shop_name,a.contacts,a.telephone,a.open_status,a.addtime,b.total_balance,d.pro_name,f.city_name,u.area_name')
            ->join('sp_shop_wallet b','a.id = b.shop_id','LEFT')
            ->join('sp_province d','a.pro_id = d.id','LEFT')
            ->join('sp_city f','a.city_id = f.id','LEFT')
            ->join('sp_area u','a.area_id = u.id','LEFT')
            ->where($where)
            ->order('a.addtime desc')
            ->paginate(25);
        $count = Db::name('shops')->alias('a')
            ->field('a.id,a.shop_name,a.contacts,a.telephone,a.open_status,a.addtime,b.total_balance,d.pro_name,f.city_name,u.area_name')
            ->join('sp_shop_wallet b','a.id = b.shop_id','LEFT')
            ->join('sp_province d','a.pro_id = d.id','LEFT')
            ->join('sp_city f','a.city_id = f.id','LEFT')
            ->join('sp_area u','a.area_id = u.id','LEFT')
            ->where($where)
            ->order('a.addtime desc')
            ->count();

        $page = $list->render();

        $prores = Db::name('province')->field('id,pro_name,zm')->order('sort asc')->select();

        if(cookie('shops_pro_id')){
            $cityres = Db::name('city')->where('pro_id',cookie('shops_pro_id'))->field('id,city_name,zm')->order('sort asc')->select();
        }

        if(cookie('shops_pro_id') && cookie('shops_city_id')){
            $areares = Db::name('area')->where('city_id',cookie('shops_city_id'))->field('id,area_name,zm')->select();
        }

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $search = 1;

        if(cookie('shops_keyword') != ''){
            $this->assign('keyword',cookie('shops_keyword'));
        }

        if(cookie('shops_type') != ''){
            $this->assign('search_type',cookie('shops_type'));
        }

        if(cookie('shopsstarttime') != ''){
            $this->assign('starttime',cookie('shopsstarttime'));
        }

        if(cookie('shopsendtime') != ''){
            $this->assign('endtime',cookie('shopsendtime'));
        }

        if(cookie('shops_pro_id') != ''){
            $this->assign('pro_id',cookie('shops_pro_id'));
        }
        if(cookie('shops_city_id') != ''){
            $this->assign('city_id',cookie('shops_city_id'));
        }
        if(cookie('shops_area_id') != ''){
            $this->assign('area_id',cookie('shops_area_id'));
        }

        if(!empty($cityres)){
            $this->assign('cityres',$cityres);
        }

        if(!empty($areares)){
            $this->assign('areares',$areares);
        }
        $this->assign('search',$search);
        $this->assign('pnum', $pnum);
        $this->assign('prores',$prores);
        $this->assign('list', $list);// 赋值数据集
        $this->assign('page', $page);// 赋值分页输出
        $this->assign('count',$count);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //商家银行卡列表
    public function bank(){
        $where = [];
        $keywords = input('post.keyword');
        if (input('post.keyword') != ''){
            $keywords = input('post.keyword');
            $where['b.shop_name'] = ['like',"%{$keywords}%"];
        }
        if (input('post.shop_id') != ''){
            $where['a.shop_id'] = input('post.shop_id');
            $this->assign('shop_id', input('post.shop_id'));
        }

        $list = Db::name('shop_bankcard')->alias('a')
            ->join('shops b','a.shop_id = b.id')
            ->field('a.name,a.card_number,a.bank_name,b.shop_name,a.shop_id')
            ->where($where)
            ->paginate(25);
        $count = Db::name('shop_bankcard')->count();
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign(array(
            'list'=>$list,
            'page'=>$page,
            'pnum'=>$pnum,
            'count'=>$count,
            'keyword'=>$keywords,
        ));
        if(request()->isAjax()){
            return $this->fetch('shops/bank/ajaxpage');
        }else{
            return $this->fetch('shops/bank/lst');
        }
    }


    //审核需求，后续可删除
    public function tab1()
    {
        $list = Db::name('shop_file')
            ->order('id desc')
            ->paginate(25);

        $count = Db::name('shop_file')->count();
        $page = $list->render();
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign(array(
            'list'=>$list,
            'count'=>$count,
            'page'=>$page,
            'pnum'=>$pnum,
        ));

        return $this->fetch();
    }

    public function deleteShopFile()
    {
        $id = input('post.id');
        Db::name('shop_file')->where('id', $id)->delete();
        return json(['status' => 1, 'mess' => '删除成功']);
    }

    public function shopFileCheck()
    {
        $id = input('post.id');
        $status = input('post.status');
        if ($status == 1){
            $status = 'Đã duyệt';
        }else{
            $status = 'Bị từ chối';
        }
        Db::name('shop_file')->where('id', $id)->update(['status' => $status]);
        return json(['status' => 1, 'mess' => '删除成功']);
    }
}
