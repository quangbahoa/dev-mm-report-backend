<?php
namespace app\admin\controller;
use app\admin\controller\Common;
use think\Db;
use GatewayClient\Gateway;

class Liverecord extends Common{
    public function lst(){
        $limit = input('param.limit/d', 15);
        $keyword = input('param.keyword');
        $where=[];
        if ($keyword) {
            $where['c.title|b.phone|b.user_name'] = ['like', "%{$keyword}%"];
            $where1['a.room'] = ['like',$keyword];
        }
        $field = 'b.user_name,b.phone,b.headimgurl,a.*,c.title';
        $list = Db::name('live_record')->alias('a')
            ->join('member b','b.id = a.user_id','LEFT')
            ->join('live c','c.id = a.live_id','LEFT')
            ->field($field)
            ->where($where)
            ->whereOr($where1)
            ->order('a.id desc')
            ->paginate($limit)
            ->each(function ($item){
                if(($item['endtime']-$item['starttime'])>0) {
                    $item['timedate'] = timediff($item['endtime'], $item['starttime']);
                }else{
                    $item['timedate']=0;
                }
                return $item;
            });
        $page = $list->render();
        $this->assign([
            'list'=>$list,
            'page'=>$page
        ]);
        return $this->fetch();
    }


    /**
     * @func 获取直播入驻的详细信息
     */
    public function info(){
        $uid = input('param.id');
        $where['m.id']=$uid;
        $field = 'm.user_name,m.phone,m.headimgurl,m.integral,m.summary,m.sex,m.email,m.wxnum,m.qqnum,m.regtime,am.*';
        $info = Db::name('live_member')
            ->alias('am')
            ->field($field)
            ->join('member m','am.uid = m.id','LEFT')
            ->where($where)
            ->find();
        $this->assign([
           'info'=>$info
        ]);
        return $this->fetch();
    }


    public function isshow(){
        $id = input('param.id/d');
        if(empty($id)){
            datamsg(400,'id不能为空');
        }else{
            $find = db('find')->where(['id'=>$id])->find();
            if(empty($find)){
                datamsg(400,'没有找到对应的数据');
            }
            if($find['is_show'] == 1){
                $data['is_show']=0;
            }else{
                $data['is_show']=1;
            }
            $result = db('find')->where(['id'=>$id])->update($data);
            if($result){
                datamsg(200,'更新成功');
            }else{
                datamsg(400,'更新失败');
            }
        }
    }


    /**
     * 直播监控
     */
    public function livemonitor(){
        $limit = input('param.limit/d', 7);
        $keyword = input('param.keyword');
        $where=[];
        if ($keyword) {
            $where['f.describe|m.phone|m.user_name'] = ['like', "%{$keyword}%"];
        }
        $field = 'm.user_name,m.phone,m.headimgurl,a.*,am.lastlogin_time,am.hot,am.recommend,am.prohibit';
        $list = Db::name('live')
            ->alias('a')
            ->field($field)
            ->join('member m','a.uid = m.id','LEFT')
            ->join('live_member am','am.uid = m.id','LEFT')
            ->where($where)
            ->order('a.id desc')
            ->paginate($limit)
            ->each(function ($item){
                return $item;
            });
        $page = $list->render();
        $this->assign([
            'list'=>$list,
            'page'=>$page
        ]);
        return $this->fetch();
    }

    public function setPlay(){
        $id = input('param.id');
        $type = input('param.type');
        if(empty($id)){
            datamsg(400,'参数错误');
        }
        $live_record = Db::name('live_record')->where(['id'=>$id])->find();
        if(empty($live_record)){
            datamsg(400,'参数错误');
        }
        $live_data = Db::name('live')->where(['id'=>$live_record['live_id']])->find();
        if($live_data['isclose']==0 && $live_data['status']==1){
            datamsg(400,'直播间正在直播，不能开启录播');
        }
        if($type==1){
            if($live_data['isclose']==0 && $live_data['status']==3){
                datamsg(400,'直播间正在录播，不能重复开启录播');
            }
            if(!$live_record['video_url']){
                $url = 'https://live-records-videos-1.s3.ap-northeast-1.amazonaws.com/';
                $path = 'ivs/v1/637367039621/';
                $channelArn = explode(':channel/',$live_data['channelArn'])[1];
                $year = Date('Y',$live_record['starttime']-7*3600);
                $month = Date('n',$live_record['starttime']-7*3600);
                $day = intval(Date('d',$live_record['starttime']-7*3600));
                $H = Date('G',$live_record['starttime']-7*3600);
                $i = intval(Date('i',$live_record['starttime']-7*3600));

                $listModel = new \app\common\model\Upload();
                $res = $listModel->listObjects($path.$channelArn.'/'.$year.'/'.$month.'/'.$day.'/'.$H.'/'.$i.'/');
                $key = $res->toArray()['Contents'][0]['Key'];
                $video_path = explode('/events',$key)[0];
                if(!$video_path){
                    datamsg(400,'开启失败');
                }
                $video_url = $url.$video_path.'/media/hls/master.m3u8';
            }else{
                $video_url = $live_record['video_url'];
            }
            Db::name('live_record')->where(['id'=>$id])->update(['video_url'=>$video_url,'is_play'=>1]);
            Db::name('live')->where(['id'=>$live_record['live_id']])->update(['status'=>3,'isclose'=>0,'video_url'=>$video_url]);
            datamsg(200,'开启成功');
        }else{
            Db::name('live_record')->where(['id'=>$id])->update(['is_play'=>0]);
            Db::name('live')->where(['id'=>$live_record['live_id']])->update(['status'=>-1,'isclose'=>1]);
            Gateway::$registerAddress = '127.0.0.1:1240';
            $message['type'] = 'livestop';
            $message['live_id'] = $live_data['id'];
            $message['room'] = $live_data['room'];
            Gateway::sendToGroup($live_data['room'], json_encode($message));
            datamsg(200,'关闭成功');
        }
    }

}
?>
