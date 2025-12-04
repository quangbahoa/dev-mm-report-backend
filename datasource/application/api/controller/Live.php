<?php

namespace app\api\controller;

use app\api\model\Common as CommonModel;
use think\Db;
use app\api\model\Live as LiveModel;
use think\Exception;

class Live extends Common
{
    /**
     * 发起直播提交
     * @param $cover，封面
     * @param $title，标题
     * @param $is_playback，是否支持回放：1是，0否
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function launchlive()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $data['cover']  = input('param.cover');
        $data['title']  = input('param.title');
        $data['is_playback'] = input('param.is_playback');
        if (empty($data['cover'])) {
            datamsg(400, '请上传图片封面');
        }

        $user_arr = Db::name('member')->where(['id' => $userId])->find();
        if (empty($user_arr)) {
            datamsg(400, '没有找到用户信息');
        }
        if ($user_arr['live'] == 0) {
            datamsg(400, '对不起，您还没有直播权限，不能直播');
        }
        $live_arr = Db::name('live')->where(['user_id' => $userId])->find();
        if($live_arr['status']==3){
            datamsg(400, '对不起，您的直播间正在录播');
        }
        Db::startTrans();
        try {
            if (empty($live_arr)) {
                $insert['user_id']  = $userId;
                $insert['livetime'] = time();
                $insert['starttime'] = time();
                $insert['cover']    = $data['cover'];
                $insert['room']     = getRefereeId();
                $insert['title']    = $data['title'];
                $insert_id          = Db::name('live')->insertGetId($insert);
            }else{
                $data['livetime'] = time();
                $data['starttime'] = time();
                if (!empty($typeid)) {
                    $data['type_id'] = $typeid;
                }
                Db::name('live')->where(['user_id' => $userId])->update($data);
            }
            $live_arr = Db::name('live')->where(['user_id' => $userId])->find();
            if ($live_arr['status'] == 2) {
                Db::rollback();
                datamsg(400, '对不起，该直播间由于违规操作，以被关闭');
            }
            $return_data['title'] = $live_arr['title'];
            $return_data['cover'] = $live_arr['cover'];
            $return_data['room'] = $live_arr['room'];
            $return_data['live_id'] = $live_arr['id'];
            $return_data['headimgurl'] = head_img_url($user_arr['headimgurl']);
            $live = new Coldlivepush();
            if ($live_arr['channelArn']&&$live_arr['channelUrl']&&$live_arr['streamKey']) {
                $return_data['pushUrl'] = $live->getPushUrl($live_arr);
            } else {
                $streamData = $live->getstream($live_arr['room']);
                if(!empty($streamData)){
                    DB::name('live')->where(['id' => $live_arr['id']])->update($streamData);
                    $return_data['pushUrl'] = $live->getPushUrl($streamData);
                }else{
                    Db::rollback();
                    datamsg(400, '发起直播失败');
                }
            }
            Db::commit();
            datamsg(200, '发起直播成功', $return_data);
        }catch (Exception $e){
            Db::rollback();
            datamsg(400, '发起直播失败',['error'=>$e->getMessage()]);
        }
    }

    /**
     * 成功开启直播
     * @param $live_id，直播间ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function startLive(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_id = input('post.live_id');
        $live = Db::name('live')->where('id',$live_id)->field('id,room')->find();
        if(!$live){
            datamsg(400,'直播间不存在',array('status'=>400));
        }
        Db::startTrans();
        try {
            //更新直播间状态
            Db::name('live')
                ->where(['user_id'=>$userId])
                ->update([
                    'status'=>1,
                    'isclose'=>0,
                    'starttime'=>time(),
                    'livetime'=>time()
                ]);
            //写入直播间记录
            Db::name('live_record')->insert([
                'live_id' => $live['id'],
                'user_id' => $userId,
                'starttime' => time(),
                'room' => $live['room'],
            ]);
            Db::commit();
            datamsg(200, '操作成功');
        }catch (Exception $e){
            Db::rollback();
            datamsg(400, '操作失败');
        }
    }

    /**
     * 直播间商品选择列表
     * @param $page，页码
     * @return void
     * @throws \think\exception\DbException
     */
    public function getGoodsList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $page = input('param.page') ? input('param.page') : 1;
        $size = input('param.size') ? input('param.size') : 10;
        $where['b.status'] = ['=',1];
        $data = Db::name('goods')->alias('a')
            ->join('goods_shop b','a.id = b.goods_id')
            ->join('live_goods c','a.id = c.goods_id','left')
            ->field('a.id,a.goods_name,a.thumb_url,a.sale_num,a.shop_id,a.min_price,a.max_price,a.shop_price,if(c.is_explain,c.is_explain,2) as is_explain,b.price')
            ->where($where)
            ->group('a.id')
            ->order('is_explain asc,a.id desc')
            ->paginate(['list_rows'=>$size,'page'=>$page])
            ->each(function ($v){
                $v['goods_name'] = $this->getGoodsLangName($v['id'], $this->langCode);
                $v['goodsType'] = 2;
                return $v;
            });
        datamsg(200, '获取成功', $data);
    }

    /**
     * 直播间添加商品
     * @param $goods_ids，商品id,多个用英文逗号隔开
     * @return void
     */
    public function addLiveGoods(){
        try {
            $tokenRes = $this->checkToken();
            if ($tokenRes['status'] == 400) {
                datamsg(400, $tokenRes['mess'], $tokenRes['data']);
            }
            $userId = $tokenRes['user_id'];
            $goods_ids = input('post.goods_ids');
            if(!$goods_ids){
                datamsg(400, '参数错误');
            }
            $goods_ids_arr = explode(',',$goods_ids);
            $live_data = Db::name('live')->where(['user_id'=>$userId])->field('id,room')->find();
            $live_record_id = Db::name('live_record')->where(['live_id'=>$live_data['id']])->order('id desc')->value('id');
            foreach ($goods_ids_arr as $goods_id){
                if(Db::name('live_goods')->where(['live_id' => $live_data['id'],'goods_id' => $goods_id,'live_record_id'=>$live_record_id])->count()<=0){
                    Db::name('live_goods')->insert([
                        'live_id' => $live_data['id'],
                        'live_record_id' => $live_record_id,
                        'room' => $live_data['room'],
                        'goods_id' => $goods_id,
                        'addtime' => time(),
                    ]);
                }
            }
            $live_goods_array = Db::name('live_goods')->where('live_id',$live_data['id'])->where('live_record_id',$live_record_id)->order('addtime','DESC')->column('goods_id');
            foreach ($live_goods_array as $live_goods_id){
                if(!in_array($live_goods_id,$goods_ids_arr)){
                    Db::name('live_goods')->where([
                        'live_id' => $live_data['id'],
                        'goods_id' => $live_goods_id,
                        'live_record_id' => $live_record_id,
                    ])->delete();
                }
            }
            datamsg(200, '操作成功');
        }catch (Exception $e){
            datamsg(400, '操作失败',['error'=>$e->getMessage()]);
        }
    }

    /**
     * 获取直播间上架的商品列表
     * @param $live_id，页码
     * @return void
     * @throws \think\exception\DbException
     */
    public function getLiveGoodsList()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_id = input('live_id');
        $live_data = Db::name('live')->where(['id'=>$live_id])->field('id,room')->find();
        $live_record_id = Db::name('live_record')->where(['live_id'=>$live_data['id']])->order('id desc')->value('id');
        $data = Db::name('goods')->alias('a')
            ->join('goods_shop b','a.id = b.goods_id')
            ->join('live_goods c','a.id = c.goods_id')
            ->field('a.id,a.goods_name,a.thumb_url,a.sale_num,a.shop_id,a.min_price,a.max_price,a.shop_price,c.is_explain,c.addtime,a.total,b.price')
            ->where('b.status',1)
            ->where('c.live_id',$live_id)
            ->where('c.live_record_id',$live_record_id)
            ->group('a.id')
            ->order('c.is_explain asc,a.id desc')
            ->select();
        foreach ($data as $k=>$item){
            $data[$k]['goods_name'] = $this->getGoodsLangName($item['id'], $this->langCode);
            $data[$k]['goodsType'] = 2;
        }
        datamsg(200, $live_id.'-'.$live_record_id, $data);
    }

    /**
     * 设置讲解中商品
     * @param $goods_id，商品ID
     * @return void
     * @throws Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function setExplainGoods(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_data = Db::name('live')->where(['user_id'=>$userId])->field('id,room')->find();
        $goods_id = input('post.goods_id');
        if(!$goods_id){
            datamsg(400, '参数错误');
        }
        Db::name('live_goods')->where(['live_id'=>$live_data['id']])->update(['is_explain'=>2]);
        Db::name('live_goods')->where(['live_id'=>$live_data['id'],'goods_id'=>$goods_id])->update(['is_explain'=>1]);
        datamsg(200, '操作成功');
    }

    /**
     * 取消设置讲解中商品
     * @param $goods_id，商品ID
     * @return void
     * @throws Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function unsetExplainGoods(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_data = Db::name('live')->where(['user_id'=>$userId])->field('id,room')->find();
        $goods_id = input('post.goods_id');
        if(!$goods_id){
            datamsg(400, '参数错误');
        }
        Db::name('live_goods')->where(['live_id'=>$live_data['id'],'goods_id'=>$goods_id])->update(['is_explain'=>2]);
        datamsg(200, '操作成功');
    }

    /**
     * 停止直播
     * @return void
     * @throws Exception
     * @throws \think\exception\PDOException
     */
    public function stopLive(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_id = input('post.live_id');
        $live_data = Db::name('live')->where(['id'=>$live_id])->find();
        if($live_data['isclose']==1){
            datamsg(200, '操作成功');
        }
        Db::startTrans();
        try {
            //更新直播间状态
            Db::name('live')->where(['id'=>$live_id])->update(['status'=>-1,'isclose'=>1,'endtime'=>time()]);
            $live = Db::name('live')->where(['id'=>$live_id])->find();
            //更新直播间记录状态
            $live_record = Db::name('live_record')->where(['live_id'=>$live['id']])->order('id desc')->find();
            Db::name('live_record')->where(['id'=>$live_record['id']])->update(['endtime'=>time()]);
            //计算直播时长
            $seconds = $live['endtime']-$live['starttime'];
            $time_array = getFormDate($seconds,false);
            $data['time'] = $time_array['hour'].':'.$time_array['minutes'].':'.$time_array['seconds'];
            $data['watchs'] = $live_record['watch_num'];//Db::name('live_comein')->where(['room'=>$live['room']])->count();
            $data['praises'] = $live_record['praise_num'];
            Db::commit();
            datamsg(200, '操作成功', $data);
        }catch (Exception $e){
            Db::rollback();
            datamsg(400, '操作失败');
        }
    }

    /**
     * 直播间推荐
     * @return void
     */
    public function getRecommendLiveRoom(){
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $this->upLiveState();
        $userId = $tokenRes['user_id'];
        $liveModel = new LiveModel();
        $liveRoom  = $liveModel->getRecommendLiveRoom(15);
        foreach ($liveRoom as $k => $v) {
            $liveRoom[$k]['cover'] = url_format($v['cover'], $this->webconfig['weburl'],'?imageMogr2/thumbnail/350x350');
            if($userId){
                $liveRoom[$k]['isColl'] = Db::name('live_coll')->where(['user_id'=>$userId])->count()>0?1:0;
            }else{
                $liveRoom[$k]['isColl'] = 0;
            }
        }
        datamsg(200, '推荐直播间列表', $liveRoom);
    }

    /**
     * 全部直播间列表
     * @param $page，页码
     * @param $size，每页数量
     * @return void
     * @throws \think\exception\DbException
     * @throws Exception
     */
    public function getLiveRoom(){
        $needUserToken = input('post.token') ? 1 : 0;
        $tokenRes = $this->checkToken($needUserToken);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }else{
            $userId = $tokenRes['user_id'];
        }
        $this->upLiveState();
        $size = input('post.size',10);
        $data = Db::name('live')->field('id,cover,status,user_id,room,title')
            ->where('is_recycle',0)
            ->where('status','<>', 2)
            ->where('isclose','<>', 1)
            ->order('status desc,id desc')
            ->paginate($size)
            ->each(function ($v) use ($userId){
                $live_record_id = Db::name('live_record')->where(['live_id'=>$v['id']])->order('id desc')->value('id');
                $v['live_goods'] = Db::name('live_goods')->alias('a')
                    ->join('goods b', 'a.goods_id=b.id')
                    ->where(['a.live_id'=>$v['id'],'a.live_record_id'=>$live_record_id])
                    ->field('a.*,b.goods_name,b.thumb_url,b.min_price,b.max_price,2 as goods_type')
                    ->order('a.addtime desc')
                    ->limit(4)
                    ->select();
                $member = Db::name('member')->where(['id'=>$v['user_id']])->field('user_name,shop_id,headimgurl')->find();
                $v['user_name'] = $member['user_name'];
                $v['headimgurl'] = head_img_url($member['headimgurl']);
                if($member['shop_id']>0){
                    $v['user_type_label'] = '商家';
                    $v['user_type'] = 2;
                } else{
                    $v['user_type_label'] = '会员';
                    $v['user_type'] = 1;
                }
                if($userId){
                    $v['isColl'] = Db::name('live_coll')->where(['user_id'=>$userId,'live_id'=>$v['id']])->count();
                }else{
                    $v['isColl'] = 0;
                }
                return $v;
            });
        datamsg(200, '推荐直播间列表', $data);
    }

    /**
     * 热门直播间列表
     * @param $page，页码
     * @param $size，每页数量
     * @return void
     * @throws Exception
     * @throws \think\exception\DbException
     */
    public function getHotLiveRoom(){
        $needUserToken = input('post.token') ? 1 : 0;
        $tokenRes = $this->checkToken($needUserToken);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $this->upLiveState();
        $userId = $tokenRes['user_id'];
        $size = input('post.size',10);
        $data = Db::name('live')->field('id,cover,status,user_id,room,title')
            ->where('is_recycle',0)
            ->where('status','<>', 2)
            ->where('isclose','<>', 1)
            ->order('status desc,coll_num desc')
            ->paginate($size)
            ->each(function ($v) use ($userId){
                $live_record_id = Db::name('live_record')->where(['live_id'=>$v['id']])->order('id desc')->value('id');
                $v['live_goods'] = Db::name('live_goods')->alias('a')
                    ->join('goods b', 'a.goods_id=b.id')
                    ->where(['a.live_id'=>$v['id'],'a.live_record_id'=>$live_record_id])
                    ->field('a.*,b.goods_name,b.thumb_url,b.min_price,b.max_price,2 as goods_type')
                    ->order('a.addtime desc')
                    ->limit(4)
                    ->select();
                $member = Db::name('member')->where(['id'=>$v['user_id']])->field('user_name,shop_id,headimgurl')->find();
                $v['user_name'] = $member['user_name'];
                $v['headimgurl'] = head_img_url($member['headimgurl']);
                if($member['shop_id']>0){
                    $v['user_type_label'] = '商家';
                    $v['user_type'] = 2;
                } else{
                    $v['user_type_label'] = '会员';
                    $v['user_type'] = 1;
                }
                if($userId){
                    $v['isColl'] = Db::name('live_coll')->where(['user_id'=>$userId,'live_id'=>$v['id']])->count();
                }else{
                    $v['isColl'] = 0;
                }
                return $v;
            });
        datamsg(200, '推荐直播间列表', $data);
    }

    /**
     * 关注的直播间列表
     * @param $page，页码
     * @param $size，每页数量
     * @return void
     * @throws \think\exception\DbException
     */
    public function getFollowLive(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $this->upLiveState();
        $userId = $tokenRes['user_id'];
        $size = input('post.size',10);
        $data = Db::name('live')->alias('a')
            ->join('live_coll b','a.id=b.live_id')
            ->field('a.id,a.cover,a.status,a.user_id,a.room,a.title')
            ->where('a.is_recycle',0)
            ->where('a.status','<>', 2)
            ->where('a.isclose','<>', 1)
            ->where('b.user_id','=', $userId)
            ->order('a.status desc,a.id desc')
            ->paginate($size)
            ->each(function ($v){
                $v['live_goods'] = Db::name('live_goods')->alias('a')
                    ->join('goods b', 'a.goods_id=b.id')
                    ->where(['a.live_id'=>$v['id']])
                    ->field('a.*,b.goods_name,b.thumb_url,b.min_price,b.max_price,2 as goods_type')
                    ->order('a.addtime desc')
                    ->limit(4)
                    ->select();
                $member = Db::name('member')->where(['id'=>$v['user_id']])->field('user_name,shop_id,headimgurl')->find();
                $v['user_name'] = $member['user_name'];
                $v['headimgurl'] = head_img_url($member['headimgurl']);
                if($member['shop_id']>0){
                    $v['user_type_label'] = '商家';
                    $v['user_type'] = 2;
                } else{
                    $v['user_type_label'] = '会员';
                    $v['user_type'] = 1;
                }
                return $v;
            });
        datamsg(200, '关注直播间列表', $data);
    }

    private function upLiveState()
    {
        $live = new Coldlivepush();
        $liveStream = $live->listLiveStream();
        $liveChannelArnArr = [];
        foreach ($liveStream['streams'] as $k => $v) {
            $liveChannelArnArr[] = $v['channelArn'];
        }
        Db::name('live')
            ->where('is_recycle',0)
            ->where('status','<>', 3)
            ->where('isclose','<>', 1)
            ->where('channelArn','not in', $liveChannelArnArr)
            ->update(['status'=>-1,'isclose'=>1]);
    }

    /**
     * 直播间信息
     * @param $live_id，直播间ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function liveInfo(){
        $needUserToken = input('post.token') ? 1 : 0;
        $tokenRes = $this->checkToken($needUserToken);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_id = input('post.live_id');
        $liveInfo = Db::name('live')->where(['id' => $live_id])->field('id,room,livetime,video_link,video_url,title,cover,user_id,status,isclose,channelArn')->find();
        if($liveInfo['status']==3) $liveInfo['video_link'] = $liveInfo['video_url'];
        if(!$liveInfo) {
            datamsg(400, '参数错误');
        }
        if($liveInfo['status']==2) {
            datamsg(400, '对不起，您的直播间已禁播，请联系平台客服处理');
        }
        $live_member = Db::name('member')->where(['id'=>$liveInfo['user_id']])->find();
        $liveInfo['headimgurl'] = head_img_url($live_member['headimgurl']);
        if($userId){
            $liveInfo['isColl'] = Db::name('live_coll')->where(['user_id'=>$userId,'live_id'=>$live_id])->count()>0?1:0;
        }else{
            $liveInfo['isColl'] = 0;
        }

        Db::startTrans();
        try {
            //写入直播间观众表
            Db::name('live_comein')->insert([
                'user_id' => $userId,
                'live_id' => $live_id,
                'room' => $liveInfo['room'],
                'addtime' => time(),
            ]);
            //更新直播间记录
            $live_record = Db::name('live_record')->where(['live_id'=>$live_id])->order('id desc')->find();
            Db::name('live_record')->where(['id'=>$live_record['id']])->setInc('watch_num',1);
            Db::commit();
            //在线人数
            $liveInfo['watch_num'] = $live_record['watch_num']+1;
            //点赞数量
            $liveInfo['praise_num'] = $live_record['praise_num'];
            datamsg(200, '操作成功', $liveInfo);
        }catch (Exception $e){
            Db::rollback();
            datamsg(400, '操作失败', ['error'=>$e->getMessage()]);
        }
    }

    /**
     * 关注直播间
     * @param $live_id，直播间ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function collLive(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_id = input('post.live_id');
        $live = Db::name('live')->where('id',$live_id)->field('id,room')->find();
        if(!$live){
            datamsg(400,'直播间不存在',array('status'=>400));
        }

        $coll_live = Db::name('live_coll')->where('user_id',$userId)->where('live_id',$live_id)->find();
        if($coll_live){
            datamsg(400,'已关注该直播间，请勿重复关注',array('status'=>400));
        }
        // 启动事务
        Db::startTrans();
        try{
            Db::name('live_coll')->insert(array('live_id'=>$live_id,'room'=>$live['room'],'user_id'=>$userId,'addtime'=>time()));
            Db::name('live')->where('id',$live_id)->setInc('coll_num',1);
            // 提交事务
            Db::commit();
            datamsg(200,'关注成功',array('status'=>200));
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400,'关注失败',array('error'=>$e->getMessage()));
        }
    }

    /**
     * 取消关注直播间
     * @param $live_id，直播间ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function cancelCollLive(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_id = input('post.live_id');
        $live = Db::name('live')->where('id',$live_id)->field('id')->find();
        if(!$live){
            datamsg(400,'直播间不存在',array('status'=>400));
        }

        $coll_live = Db::name('live_coll')->where('user_id',$userId)->where('live_id',$live_id)->find();
        if(!$coll_live){
            datamsg(400,'您还未关注该直播间',array('status'=>400));
        }
        // 启动事务
        Db::startTrans();
        try{
            Db::name('live_coll')->where(['live_id'=>$live_id,'user_id'=>$userId])->delete();
            Db::name('live')->where('id',$live_id)->setDec('coll_num',1);
            // 提交事务
            Db::commit();
            datamsg(200,'取消关注成功',array('status'=>200));
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400,'取消关注失败',array('error'=>$e->getMessage()));
        }
    }

    /**
     * 会员点赞直播间
     * @param $live_id，直播间ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function praiseLive(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $live_id = input('post.live_id');
        $live = Db::name('live')->where('id',$live_id)->field('id')->find();
        if(!$live){
            datamsg(400,'直播间不存在',array('status'=>400));
        }
        $live_record = Db::name('live_record')->where(['live_id'=>$live['id']])->order('id desc')->find();
        $praise_live = Db::name('live_praise')->where(['live_id'=>$live_id,'user_id'=>$userId,'live_record_id'=>$live_record['id']])->find();
        // 启动事务
        Db::startTrans();
        try{
            if($praise_live){
                Db::name('live_praise')->where(['id'=>$praise_live['id']])->update(['num'=>$praise_live['num']+1,'uptime'=>time()]);
            }else{
                Db::name('live_praise')->insert([
                    'user_id' => $userId,
                    'live_id' => $live_id,
                    'live_record_id' => $live_record['id'],
                    'room' => $live['room'],
                    'addtime' => time(),
                    'uptime' => time(),
                ]);
            }
            Db::name('live_record')->where('id',$live_record['id'])->setInc('praise_num',1);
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
     * 获取下一个直播视频
     * @param $live_id，首次打开的直播间ID
     * @param $page，第几个下一个视频
     * @return void
     * @throws Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getNextLive(){
        $needUserToken = input('post.token') ? 1 : 0;
        $tokenRes = $this->checkToken($needUserToken);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }else{
            $userId = $tokenRes['user_id'];
        }
        $live_id = input('post.live_id');
        $page = input('post.page');
        $liveList = Db::name('live')
            ->where(['status' => 1, 'is_recycle'=>0])
            ->where('id','<>',$live_id)
            ->field('id,room,livetime,video_link,title,cover,user_id')
            ->order('isrecommend desc, id desc')
            ->limit($page,1)
            ->select();
        if(empty($liveList)){
            datamsg(400, '没有更多了',['sql'=>Db::name('live')->getLastSql()]);
        }
        $liveInfo = $liveList[0];
        $live_member = Db::name('member')->where(['id'=>$liveInfo['user_id']])->find();
        $liveInfo['headimgurl'] = head_img_url($live_member['headimgurl']);
        if($userId){
            $liveInfo['isColl'] = Db::name('live_coll')->where(['user_id'=>$userId,'live_id'=>$live_id])->count()>0?1:0;
        }else{
            $liveInfo['isColl'] = 0;
        }
        Db::startTrans();
        try {
            //写入直播间观众表
            Db::name('live_comein')->insert([
                'user_id' => $userId,
                'live_id' => $live_id,
                'room' => $liveInfo['room'],
                'addtime' => time(),
            ]);
            //更新直播间记录
            $live_record = Db::name('live_record')->where(['live_id'=>$liveInfo['id']])->order('id desc')->find();
            Db::name('live_record')->where(['id'=>$live_record['id']])->setInc('watch_num',1);
            Db::commit();
            //在线人数
            $liveInfo['watch_num'] = $live_record['watch_num']+1;
            //点赞数量
            $liveInfo['praise_num'] = $live_record['praise_num'];
            datamsg(200, '操作成功', $liveInfo);
        }catch (Exception $e){
            Db::rollback();
            datamsg(400, '操作失败', ['error'=>$e->getMessage()]);
        }
    }

    public function gtLiveMessage(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $userId = $tokenRes['user_id'];
        $list = Db::name('live_message')->where(['status'=>1])->select();
        datamsg(200, '操作成功', $list);
    }

    // 获取主播列表
    public function getAnchorList()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $anchorList = Db::name('member')->field('user_name,headimgurl')->where(['shop_id' => ['gt', 0]])->limit(15)->select();
        foreach ($anchorList as $k => $v) {
            $anchorList[$k]['headimgurl'] = head_img_url($v['headimgurl']);
        }
        datamsg(200, '主播列表', $anchorList);
    }

    //观看直播
    public function playlive()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $room = input('param.room');
        if (empty($room)) {
            datamsg(400, '请传入房间号');
        }
        $palystream = $this->liveconfig['playdomain'];
        $type       = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] == 'on') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https')) ? 'https://' : 'http://';
        if (empty($type)) {
            $type = "https://";
        }
        $data[0] = 'rtmp://' . $palystream . '/live/' . $room;
        $data[1] = $type . $palystream . '/live/' . $room . '.flv';
        $data[2] = $type . $palystream . '/live/' . $room . '.flv';
        datamsg(200, '获取成功', $data);

    }

    //获取直播间列表
    public function getLiveList()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $list = [];
        datamsg(200, '获取成功', $list);
        $page        = input('param.page') ? input('param.page') : 1;
        $size        = input('param.size') ? input('param.size') : 10;
        $isnewperson = input('param.isnewperson');
        $type        = input('param.typeid');
        $shop_id     = input('param.shop_id') ? input('param.shop_id') : "0";
        $where       = ['isclose' => 0,'is_recycle'=>0,'status'=>['neq',2]];
        if (!empty($type)) {
            $type != -1 ? $where['type_id'] = $type : '';
        }
        $list = db('live')->where($where)
            ->field("id,shop_id,status,room,title,notice,livetime,issincerity,cover,isrecommend,city_name,area_name,video_link,if(shop_id=" . $shop_id . ",1,0) as ol")
            ->order("status DESC,livetime DESC,isrecommend DESC,ol DESC")
            ->paginate($size)
            ->each(function ($item, $key) {
                $live = new Coldlivepush();
                if ($item['status'] == 1) { // 直播中
                    $item['transcribe'] = 0;  // 是否回放
                } else {
                    $item['addressitem'] = db('live_transcribe')
                        ->where('shop_id', $item['shop_id'])
                        ->order('id DESC')
                        ->value('video_url');
                    if (!empty($item['addressitem'])) {
                        $item['transcribe'] = 1;
                    } else {
                        $item['transcribe'] = 0;
                    }

                }


                $shop              = db('shops')->field('shop_name,logo')
                    ->where(['id' => $item['shop_id']])->find();
                $item['shop_name'] = $shop['shop_name'];
                $item['shop_logo'] = url_format($shop['logo'],$this->webconfig['weburl'],'?imageMogr2/thumbnail/100x100');
                $recommendGoods    = db('goods')->where(['shop_id' => $item['shop_id'],'is_recycle'=>0,'onsale'=>1])->field('goods_name,thumb_url,shop_price,onsale,is_recycle')->limit(3)->select();
                for ($i = 0; $i < 3; $i++) {
                    if (empty($recommendGoods[$i])) {
                        $recommendGoods[$i] = [
                            'goods_name' => lang('商品名称'),
                            'thumb_url'  => url_format('/static/images/empty_goods/empty_goods' . $i . '.jpg', $this->webconfig['weburl']),
                            'shop_price' => rand(30, 1000)
                        ];
                    } else {
                        $recommendGoods[$i]['thumb_url'] =
                            url_format($recommendGoods[$i]['thumb_url'], $this->webconfig['weburl']);
                    }
                }

                $item['goods'] = $recommendGoods;
                $item['cover'] = url_format($item['cover'], $this->webconfig['weburl'], '?imageMogr2/thumbnail/300x');
                //最新的3条留言
                $item['message'] = db('live_message')->where(['room' => $item['room']])
                    ->field('message,fromid,room,type,comeintime')
                    ->limit(3)->order('id DESC')->select();
                //在线人数
                $item['online_num'] = db('live_comein')->where(['room' => $item['room']])->count();

                //关注人数
                $item['follow_num'] = db('coll_shops')->where(['shop_id' => $item['shop_id']])->count();

                //$item['title'] = $item['notice'];


                return $item;
            });

        $list = $list->toArray();
        $list['msg_num'] = 10;

        datamsg(200, '获取成功', $list);

    }

    //获取直播商品类型
    public function gettype()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $list     = db('industry')->field('id,industry_name')->select();
        $tuian[0] = ['id' => -1, 'industry_name' => lang('推荐')];
        $list     = array_merge($tuian, $list);
        datamsg(200, '获取成功', set_lang($list));

    }

    // 判断是否已开通直播间
    public function hasLiveRoom()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $userInfo = db('member')->where(['id' => $userId])->find();
        if ($userInfo['shop_id'] == 0) {
            datamsg(400, '对不起，您还不是店主，不能直播', array('open' => false));
        } else {

            $liveRoom = db('live')->where(['shop_id' => $userInfo['shop_id'], 'isclose' => 0])->find();
            if ($liveRoom) {
                datamsg(200, '已开通直播间', array('open' => true));
            } else {
                datamsg(400, '对不起，您的直播间未开通或已禁播，请联系平台客服处理', array('open' => false));
            }
        }
    }

    //获取直播页面礼物列表
    public function liveGifts()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $user_arr = db('member')->where(['id' => $userId])->find();
        if (empty($user_arr)) {
            datamsg(400, '没有找到用户');
        }

        $list = db('live_gift')->where(['is_delete' => 0])->field('id,name,gift_coin,pic,picgif,description')->select();
        foreach ($list as $key => &$value) {
            $value['pic']    = url_format($value['pic'],$this->webconfig['weburl']);
            $value['picgif'] = url_format($value['picgif'],$this->webconfig['weburl']);
        }
        datamsg(200, '获取成功', $list);

    }


    //获取直播间的基本信息 直播间详情信息
    public function liveinformation()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $shop_id = input('param.shop_id');
        if (empty($shop_id)) {
            datamsg(400, '请传入店铺id');
        }


        $shop_id           = input('post.shop_id');
        $getUserId         = db('apply_info')->where('shop_id', $shop_id)->order('id DESC')->value('user_id');
        $data              = db('member')->where(['id' => $getUserId])->field('user_name,headimgurl')->find();
        $data['user_name'] = $data['user_name'] ? $data['user_name'] : '匿名';
        $shop              = db('shops')->field('shop_name,logo')->where(['id' => $shop_id])->find();
        $data['shop_name'] = $shop['shop_name'];
        $data['shop_logo'] = url_format($shop['logo'], $this->webconfig['weburl']);

        $live            = db('live')->where(['shop_id' => $shop_id])->find();
        $data['bicount'] = db('live_gift_give')->where(['shop_id' => $shop_id])->sum('gift_coin');
        //$data['ordercount'] = db('order')->where(['user_id'=>$result['user_id'],'shop_id'=>$shop_id,'state'=>1])->count();
        $data['system_notice'] = $this->liveconfig['livenotice'];
        $data['shop_id']       = $shop_id;
        $data['room']          = $live['room'];
        $data['title']         = $live['title'];
        $data['user_profile']  = $live['user_profile'];
        $data['room_notice']   = $live['notice'];
        $data['start_time']    = $live['start_time'];
        $data['end_time']      = $live['end_time'];
        $data['live_desc']     = $live['live_desc'];
        $data['notice_time']   = $live['notice_time'];
        $data['cover']         = url_format($live['cover'], $this->webconfig['weburl']);
        $data['headimgurl']    = head_img_url($data['headimgurl']);
        $data['type_name']     = db('type')->where(['id' => $live['type_id']])->value('type_name');

        //在线人数
        $data['online_num'] = db('live_comein')->where(['room' => $live['room']])->count();
        //关注人数
        $data['follow_num'] = db('coll_shops')->where(['shop_id' => $shop_id])->count();

        $data['type_name'] = db('type')->where(['id' => $live['type_id']])->value('type_name');
        $is_follow         = db('coll_shops')->where(['shop_id' => $shop_id, 'user_id' => $userId])->count();
        $data['is_follow'] = $is_follow ? 1 : 0;

        //查询是否生成粉丝数据
        $userId = !empty($userId) ? $userId : 0;
        $room   = $live['room'];
        $follow = db('live_fans')->where(['user_id' => $userId, 'room' => $room])->find();
        //默认未关注直播间
        if (empty($follow) && $userId && $room) {
            $arr['user_id']  = $userId;
            $arr['room']     = $room;
            $arr['integral'] = 0;
            $arr['isfollow'] = 0;
            $arr['addtime']  = time();
            Db::name('live_fans')->insert($arr);
        }

        if ($userId > 0) {
            $data['role'] = get_user_role($userId);
        }

        $data['live_status'] = $live['status'];
        if ($data['live_status'] == 1) {
            $data['addressitem'] = 'https://' . $this->liveconfig['playdomain'] . '/live/' . $live['room'] . '.flv';
            $data['transcribe']  = 0;
        } else {
            $data['addressitem'] = db('live_transcribe')->where('shop_id', $live['shop_id'])->order('id DESC')->value('video_url');
            if (!empty($data['addressitem'])) {
                $data['transcribe'] = 1;
            } else {
                $data['transcribe']  = 0;
                $data['addressitem'] = $this->liveconfig['default_live_video_url'];
            }
        }

        datamsg(200, '获取成功', $data);
    }


    //获取直播间的收到的礼物信息
    public function giftsranking()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $shop_id = input('param.shop_id');
        if (empty($shop_id)) {
            datamsg(400, '请传入店铺id');
        }
        $givefigts = db('live_gift_give')->where(['shop_id' => $shop_id])->group('uid')->field('sum(gift_coin) as count_gift_coin,uid')->order('count_gift_coin desc')->limit(10)->select();
        foreach ($givefigts as $key => &$value) {

            $member = db('member')->where(['id' => $value['uid']])->find();

            $value['username'] = $member['user_name'] ? $member['user_name'] : lang('匿名');

            $value['headimgurl'] = head_img_url($value['headimgurl']);
        }
        datamsg(200, '获取成功', $givefigts);
    }

    // 直播间举报
    public function report()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $type    = input('post.type');
        $tips    = input('post.tips');
        $shop_id = input('post.shop_id');
        if (empty($type)) {
            datamsg(400, '请选择举报内容');
        }
        if (empty($tips)) {
            datamsg(400, '请输入举报或建议内容');
        }
        if (empty($shop_id)) {
            datamsg(400, '缺少房间参数');
        }
        if ($userId) {
            $data['uid'] = $userId;
            // $data['mid'] = $mid;
            $data['type']       = $type;
            $data['tips']       = $tips;
            $data['createtime'] = time();
            $data['status']     = 2;
            $data['shop_id']    = $shop_id;
            $res                = db('live_report')->insertGetId($data);
            $pic                = input('param.pic');
            $datapic            = explode(',', $pic);
            $picarr             = [];
            foreach ($datapic as $key => $value) {
                $picarr[$key]['pathurl'] = $value;
                $picarr[$key]['fid']     = $res;
            }
            $resultPic = Db::name('room_report_pic')->insertAll($picarr);

            if ($res && $resultPic) {
                Db::commit();
                datamsg(200, '提交成功');
            } else {
                Db::rollback();
                datamsg(400, '提交失败');
            }

        } else {
            datamsg(400, '请先登录');
        }

    }

    // 直播间客服列表
    public function liveRoomServiceList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $shop_id = input('post.shop_id');
        if (empty($shop_id)) {
            datamsg(400, '缺少商户参数');
        }

        $shopBossId  = db('member')->where(['shop_id' => $shop_id])->value('id');
        $serviceList = db('member')->where(['pid' => $shopBossId])->select();
        if ($serviceList) {
            foreach ($serviceList as $k => $v) {
                $serviceList[$k]['headimgurl'] = head_img_url($serviceList[$k]['headimgurl']);
                $serviceList[$k]['toid']       = db('member_token')->where(['user_id' => $v['id']])->value('token');
            }
        }
        datamsg(200, '获取成功', $serviceList);
    }

    //直播间日志
    public function liveLog()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        $room   = input('post.room');
        //判断是否是自己的直播间
        $live = db('live')->where(['room' => $room])->find();
        $user = db('member')->where(['id' => $userId])->find();
        if ($live['shop_id'] == $user['shop_id']) {
            $fromid          = input('post.token');
            $type            = input('post.type');
            $data['room']    = $room;
            $data['fromid']  = $fromid;
            $data['fromuid'] = $userId;
            $data['type']    = $type;
            $data['text']    = $type == 1 ? lang("主播上线") : lang("主播下线");
            $data['addtime'] = time();
            //print_r($data);die();
            Db::name('live_log')->insert($data);
        }

        datamsg(200,'成功');

    }


    // 获取直播录制回放列表
    public function getTranscribeList()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            return json($tokenRes);
        }

        $userId = input('post.user_id');
        $size   = input('param.size') ? input('param.size') : 10;
        $list   = db('live_transcribe')->where('user_id', $userId)
            ->order("id DESC")
            ->paginate($size);
        datamsg(200, '获取成功', $list);

    }

    public function submitLiveParams()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            return json($tokenRes);
        }
        $shop_id   = input('param.shop_id');
        $liveModel = new LiveModel();
        $live      = $liveModel->getLiveByShopId($shop_id);
        if (!$live) {
            datamsg(400, '直播间不存在');
        }
        $live_desc   = input('param.live_desc');
        $notice_time = input('param.notice_time');
        if (empty($live_desc) && empty($notice_time)) {
            datamsg(400, '参数错误');
        }
        if (!empty($live_desc)) {
            $data = array('live_desc' => $live_desc);
            $liveModel->update($data, array('shop_id' => $shop_id));
        }
        if (!empty($notice_time)) {
            $data = array('notice_time' => $notice_time);
            $liveModel->update($data, array('shop_id' => $shop_id));
        }
        datamsg(200, '提交成功');
    }


}
