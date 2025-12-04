<?php
namespace app\admin\controller;
use app\admin\controller\Common;
use think\Db;
use think\Exception;

class ShopGoods extends Common{

    public function lst(){
        $shop_id = session('shop_id');

        $where = array();

        $filter = input('filter') ? input('filter') : 10;
        if ($filter != 10){
            $where['a.checked'] = $filter - 1;
        }
        $where['a.shop_id'] = array('neq',$shop_id);

        if(cookie('keyword')){
            $where['a.goods_name'] = cookie('keyword');
        }

        if(cookie('shop_name')){
            $shop_name = cookie('shop_name');
            $shops = Db::name('shops')->where(['shop_name'=>['like',"%{$shop_name}%"]])->field('id')->find();
            if($shops){
                $where['a.shop_id'] = $shops['id'];
            }else{
                $where['a.shop_id'] = 'aa';
            }
        }

        if(cookie('endtime') && cookie('starttime')){
            $where['a.addtime'] = array(array('egt',cookie('starttime')), array('lt',cookie('endtime')));
        }

        if(cookie('starttime') && !cookie('endtime')){
            $where['a.addtime'] = array('egt',cookie('starttime'));
        }

        if(cookie('endtime') && !cookie('starttime')){
            $where['a.addtime'] = array('lt',cookie('endtime'));
        }

        $list = Db::name('goods')
                  ->alias('a')
                  ->field('a.id,a.goods_name,a.thumb_url,a.market_price,a.shop_price,a.checked,b.shop_name,c.cate_name')
                  ->join('sp_shops b','a.shop_id = b.id','LEFT')
                  ->join('sp_category_lang c','a.cate_id = c.cate_id','LEFT')
                  ->where($where)
                  ->where('c.lang_id', 12)
                  ->order('a.addtime','desc')
                  ->paginate(25);
        $page = $list->render();
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign('list',$list);
        $this->assign('page',$page);
        $this->assign('pnum',$pnum);
        $this->assign('filter',$filter);
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //商品审核
    public function checked(){
        if(request()->isPost()){
            $data = input('post.');
            if(!empty($data['id'])){
                if(!empty($data['checked']) && in_array($data['checked'], array(1,2))){
                    $goods = Db::name('goods')->where('id',$data['id'])->find();
                    if($goods){
                        if($data['checked'] == 1){
//                            $checked = $goods['checked'] == 4 ? 1 : 3;
                            $checked = 1;
                        }elseif($data['checked'] == 2){
//                            $checked = $goods['checked'] == 4 ? 5 : 2;
                            $checked = 2;
                        }
                        Db::name('goods')->where('id',$data['id'])->update(['checked'=>$checked]);
                        $value = array('status'=>1,'mess'=>'设置成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'找不到相关信息');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'参数错误');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少参数');
            }
            return json($value);
        }else{
            if(input('id')){
                $shop_id = session('shop_id');
                $goods = Db::name('goods')->alias('a')
                    ->field('a.*,b.shop_name,c.cate_name,d.brand_name')
                    ->join('shops b','a.shop_id = b.id','LEFT')
                    ->join('category_lang c','a.cate_id = c.cate_id','LEFT')
                    ->join('brand d','a.brand_id = d.id','LEFT')
                    ->where('a.id',input('id'))
                    ->where('a.shop_id','neq',$shop_id)
                    ->where('c.lang_id',12)
                    ->find();
                if($goods){
                    $goodpicres = Db::name('goods_pic')->where('goods_id',input('id'))->order('sort asc')->select();
                    $attres = Db::name('attr')->where('type_id',$goods['type_id'])->order('sort asc')->select();

                    $arr = Db::name('goods_attr')->where('goods_id',input('id'))->select();
                    $gares = array();
                    if($arr){
                        foreach ($arr as $key => $val){
                            $gares[$val['attr_id']][] = $val;
                        }
                    }

                    if(input('s')){
                        $this->assign('search', input('s'));
                    }

                    $this->assign('pnum', input('page'));
                    $this->assign('filter',input('filter'));
                    $this->assign('goodpicres',$goodpicres);
                    $this->assign('attres',$attres);
                    $this->assign('gares',$gares);
                    $this->assign('goods',$goods);
                    return $this->fetch();
                }else{
                    $this->error('找不到相关信息');
                }
            }else{
                $this->error('缺少参数');
            }
        }
    }

    public function seticon(){
        if(request()->isPost()){
            $data = input('post.');
            if(empty($data['id'])){
                return json(['status'=>0,'mess'=>'缺少参数']);
            }
            $goods = Db::name('goods')->where('id',$data['id'])->find();
            if(!$goods){
                return json(['status'=>0,'mess'=>'找不到相关信息']);
            }
            //商品icon
            $icon_str = '';
            if (!empty($data['icon'])){
                sort($data['icon']);
                $icon_str = implode(',',$data['icon']);
            }
            try {
                Db::name('goods')->where(['id'=>$data['id']])->update(['icon_id'=>$icon_str]);
                return json(['status'=>1,'mess'=>'设置成功']);
            }catch (Exception $e){
                return json(['status'=>0,'mess'=>'设置失败']);
            }
        }else{
            if(input('id')){
                $shop_id = session('shop_id');
                $goods = Db::name('goods')->alias('a')
                    ->field('a.*,b.shop_name,c.cate_name,d.brand_name')
                    ->join('shops b','a.shop_id = b.id','LEFT')
                    ->join('category c','a.cate_id = c.id','LEFT')
                    ->join('brand d','a.brand_id = d.id','LEFT')
                    ->where('a.id',input('id'))
                    ->where('a.shop_id','neq',$shop_id)
                    ->find();
                if($goods){
                    $goodpicres = Db::name('goods_pic')->where('goods_id',input('id'))->order('sort asc')->select();
                    $attres = Db::name('attr')->where('type_id',$goods['type_id'])->order('sort asc')->select();
                    $arr = Db::name('goods_attr')->where('goods_id',input('id'))->select();
                    $gares = array();
                    if($arr){
                        foreach ($arr as $key => $val){
                            $gares[$val['attr_id']][] = $val;
                        }
                    }
                    if(input('s')){
                        $this->assign('search', input('s'));
                    }
                    $icon = Db::name('goods_icon')->where('status',1)->select();
                    $goods_icon = Db::name('goods')->where(['id'=>input('id')])->find();

                    $this->assign('pnum', input('page'));
                    $this->assign('filter',input('filter'));
                    $this->assign('goodpicres',$goodpicres);
                    $this->assign('attres',$attres);
                    $this->assign('gares',$gares);
                    $this->assign('goods',$goods);
                    $this->assign('icon',$icon);
                    $this->assign('goods_icon',$goods_icon);
                    return $this->fetch();
                }else{
                    $this->error('找不到相关信息');
                }
            }else{
                $this->error('缺少参数');
            }
        }
    }

    //后台下架商品
    public function close(){
        $data = input('post.');
        if(!empty($data['id'])){
            $goods = Db::name('goods')->where('id',$data['id'])->find();
            if($goods){
                Db::name('goods')->where('id',$data['id'])->update(['checked'=>6]);
                Db::name('goods_shop')->where(['goods_id'=>$goods['id'],'shop_id'=>$goods['shop_id']])->update(['status'=>2]);
                $value = array('status'=>1,'mess'=>'设置成功');
            }else{
                $value = array('status'=>0,'mess'=>'找不到相关信息');
            }
        }else{
            $value = array('status'=>0,'mess'=>'缺少参数');
        }
        return json($value);
    }

    public function search(){
        if(input('post.keyword') != ''){
            cookie('keyword',input('post.keyword'),7200);
        }else{
            cookie('keyword',null);
        }

        if(input('post.shop_name') != ''){
            cookie('shop_name',input('post.shop_name'),7200);
        }else{
            cookie('shop_name',null);
        }

        if(input('post.checked') != ''){
            cookie("checked", input('post.checked'), 7200);
        }else{
            cookie('checked',null);
        }

        if(input('post.starttime') != ''){
            $shgoodsstarttime = input('post.starttime');
            cookie('starttime',$shgoodsstarttime,3600);
        }else{
            cookie('starttime',null);
        }

        if(input('post.endtime') != ''){
            $shgoodsendtime = input('post.endtime');
            cookie('endtime',$shgoodsendtime,3600);
        }else{
            cookie('endtime',null);
        }
        return 1;
    }


    public function toPendingReview()
    {
        $id = input('post.id');
        Db::name('goods')->where('id', $id)->update(['checked' => 3]);
        return json(['status' => 1, 'mess' => '设置成功']);
    }
}
