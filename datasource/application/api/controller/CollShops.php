<?php
namespace app\api\controller;
use app\api\controller\Common;
use app\api\model\Common as CommonModel;
use app\api\model\Shops as ShopModel;
use think\Db;

class CollShops extends Common{

    /**
     * 关注店铺
     * @param $shop_id，店铺ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function coll(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }else{
            $userId = $tokenRes['user_id'];
        }
        if(!input('post.shop_id')){
            datamsg(400,'缺少商家参数',array('status'=>400));
        }

        $shop_id = input('post.shop_id');
        $shops = Db::name('shops')->where('id',$shop_id)->field('id')->find();
        if(!$shops){
            datamsg(400,'店铺不存在',array('status'=>400));
        }

        $coll_shops = Db::name('coll_shops')->where('user_id',$userId)->where('shop_id',$shop_id)->find();
        if($coll_shops){
            datamsg(400,'已关注该店铺，请勿重复关注',array('status'=>400));
        }

        // 启动事务
        Db::startTrans();
        try{
            Db::name('coll_shops')->insert(array('shop_id'=>$shop_id,'user_id'=>$userId,'addtime'=>time()));
            Db::name('shops')->where('id',$shop_id)->setInc('coll_num',1);

            //关注直播间
            //7关注主播（仅限一次）

            Db::name('live_fans')->where('user_id',$userId)->update(array('isfollow'=>1));

            $live = db('live')->where(['shop_id'=>$shop_id])->find();
            $room = $live['room'];
            $num = $this->getLiveIntegralRules(7);
            $this->addLiveIntegral($userId,$shop_id,$room,$num,7);

            // 提交事务
            Db::commit();
            datamsg(200,'关注成功',array('status'=>200));
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400,'关注失败',array('status'=>400));
        }
    }

    /**
     * 取消关注店铺
     * @param $shop_id，店铺ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function cancelcoll(){
	    $tokenRes = $this->checkToken();
	    if($tokenRes['status'] == 400){
		    datamsg(400,$tokenRes['mess'],$tokenRes['data']);
	    }else{
		    $userId = $tokenRes['user_id'];
	    }
	    if(!input('post.shop_id')){
		    datamsg(400,'缺少商家参数',array('status'=>400));
	    }
        $shop_id = input('post.shop_id');
        $coll_shops = Db::name('coll_shops')->where('user_id',$userId)->where('shop_id',$shop_id)->find();
	    if(!$coll_shops){
		    datamsg(400,'该店铺暂未关注，取消失败',array('status'=>400));
	    }
        $coll_num = Db::name('shops')->where('id',$shop_id)->value('coll_num');
        // 启动事务
        Db::startTrans();
        try{
            Db::name('coll_shops')->delete($coll_shops['id']);
			Db::name('live_fans')->where('user_id',$userId)->update(array('isfollow'=>0));
            if($coll_num > 0){
                Db::name('shops')->where('id',$shop_id)->setDec('coll_num',1);
            }
            // 提交事务
            Db::commit();
	        datamsg(200,'取消成功',array('status'=>200));
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
	        datamsg(400,'取消失败',array('status'=>400));
        }

    }

    /**
     * 关注的店铺列表
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getList(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $list = Db::name('coll_shops')->alias('a')
            ->join('shops b','a.shop_id=b.id')
            ->field("a.*,b.shop_name,b.logo as shop_logo,b.zonghe_fen,b.coll_num,b.tag_id,b.shop_desc")
            ->where(['user_id'=>$userId])
            ->order('id desc')->select();
        $shopModel = new ShopModel();
        foreach ($list as &$item){
            $item['goods'] = Db::name('goods_shop')->alias('a')
                ->join('goods b','a.goods_id = b.id')
                ->field('a.id,a.goods_id,a.shop_id,b.goods_name,b.thumb_url')
                ->where('b.is_recycle', 0)
                ->where(['a.shop_id'=>$item['shop_id'],'a.status'=>1])
                ->limit(4)
                ->select();
            //是否关注
            $item['is_holiday'] = $shopModel->isHoliday($item['shop_id']);
            $item['shop_icon'] = $item['tag_id']>0?$shopModel->getShopIcon($item['tag_id']):'';
        }
        datamsg(200,'操作成功',$list);
    }
}
