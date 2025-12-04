<?php
namespace app\api\controller;

use think\Db;

class LeaveMessage extends Common{

    //用户留言列表
    public function lists(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] != 200) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $user_id = $tokenRes['user_id'];
        $size = input('param.size') ?  input('param.size') : 10;
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }
        $list = Db::name('leave_message')->alias('a')
            ->join('shops b','a.shop_id=b.id')
            ->field('a.id,a.shop_id,a.content,a.reply,a.is_read,a.add_time,a.reply_time,a.goods_shop_id,a.goods_id,b.shop_name,b.logo')
            ->where('a.user_id',$user_id)
            ->paginate($size)
            ->each(function ($v){
                $v['add_time'] = date('Y-m-d H:i:s',$v['add_time']);
                $v['reply_time'] = $v['reply_time'] > 0 ? date('Y-m-d H:i:s',$v['reply_time']) : '';
                return $v;
            });
        datamsg(200, '成功', $list);
    }

    /**
     * 商品留言详情
     * @param $goods_shop_id，店铺商品ID
     * @return void
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function details(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] != 200) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $user_id = $tokenRes['user_id'];
        $goods_shop_id = input('post.goods_shop_id');
        if (!$goods_shop_id ) {
            datamsg(400, '缺少参数');
        }
        $data['message'] = Db::name('leave_message')->where(['goods_shop_id'=>$goods_shop_id,'user_id'=>$user_id])->find();
        if($data['message']){
            $data['message']['add_time'] = date('Y-m-d H:i:s',$data['message']['add_time']);
            $data['message']['reply_time'] = $data['message']['reply_time'] > 0 ? date('Y-m-d H:i:s',$data['message']['reply_time']) : '';
        }
        if($data['message']['reply'] && $data['message']['is_read']==0){
            Db::name('leave_message')->where(['id'=>$data['message']['id']])->update(['is_read'=>1]);
        }
        $data['goodsInfo'] = Db::name('goods_shop')->alias('a')
            ->join('goods b','a.goods_id=b.id')
            ->where(['a.id'=>$goods_shop_id])
            ->field('a.id as goods_shop_id,a.goods_id,b.goods_name,b.thumb_url,a.price,a.shop_id')
            ->find();
        datamsg(200, '成功', $data);
    }

    /**
     * 用户新增留言
     * @param $shop_id，店铺ID
     * @param $goods_id，商品ID
     * @param $goods_shop_id，店铺商品ID
     * @param $content，留言内容
     * @return void
     */
    public function add_message(){
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] != 200) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $user_id = $tokenRes['user_id'];

        if (!input('post.shop_id')) {
            datamsg(400, '缺少参数');
        }
        if (!input('post.goods_id')) {
            datamsg(400, '缺少参数');
        }
        if (!input('post.goods_shop_id')) {
            datamsg(400, '缺少参数');
        }
        if (!input('post.content')) {
            datamsg(400, '留言不能为空');
        }
        $shop_id = input('post.shop_id');
        $goods_id = input('post.goods_id');
        $goods_shop_id = input('post.goods_shop_id');
        $content = input('post.content');
        $regex = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u';
        if (preg_match($regex, $content)) {
            datamsg(400,'不允许使用表情');
        }
        $res = Db::name('leave_message')->insert([
            'user_id'=>$user_id,
            'shop_id'=>$shop_id,
            'goods_id'=>$goods_id,
            'goods_shop_id'=>$goods_shop_id,
            'content'=>$content,
            'add_time'=>time(),
        ]);
        if ($res){
            datamsg(200,'成功',array('status'=>200));
        }else{
            datamsg(400,'失败',array('status'=>400));
        }
    }
}
