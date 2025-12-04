<?php

namespace app\api\controller;

use think\Db;

class Banner extends Common{

    public function lst(){
        // 验证api_token
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){ // 400返回错误描述
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }

        if (!input('post.type')){
            datamsg(400,'缺少参数',['status'=>400]);
        }

        $list = Db::name('ad')
            ->where(['is_on'=>1,'cate_id'=>input('post.type')])
            ->order(['sort'=>'DESC','id'=>'DESC'])
            ->select();

        datamsg(200,'获取信息成功',$list);
    }
}