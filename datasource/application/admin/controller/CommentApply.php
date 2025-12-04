<?php

namespace app\admin\controller;

use think\Db;

class CommentApply extends Comment{

    public function lst(){
        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3))){
            $filter = 10;
        }
        $where = [];
        if ($filter < 10){
            $where['a.status'] = $filter - 1;
        }

        //搜索
        $where_search = [];
        $keyword = input('post.keyword') ? input('post.keyword') : '';
        if (input('post.keyword')){
            $where_search['c.shop_name'] = ['like','%' . input('post.keyword') . '%'];
        }

        $list = Db::name('comment_apply')->alias('a')
            ->join('comment b','a.cid = b.id')
            ->join('shops c','b.shop_id = c.id')
            ->join('order_goods d','b.orgoods_id = d.id')
            ->join('member e','b.user_id = e.id')
            ->field('d.goods_name,d.goods_attr_str,c.shop_name,e.user_name,
            b.goods_star,b.service_star,b.logistics_star,b.content,b.time,a.status,a.id')
            ->where($where)
            ->where($where_search)
            ->order(['a.add_time'=>'desc'])
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }

        $this->assign('filter',$filter);
        $this->assign('keyword',$keyword);
        $this->assign('pnum',$pnum);
        $this->assign('page',$page);// 赋值分页输出
        $this->assign('list',$list);// 赋值数据集
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //审核
    public function checked(){
        if(request()->isPost()){
            if(input('post.id')){
                $id = input('post.id');
                $info = Db::name('comment_apply')->where('id',$id)->find();
                if($info){
                    if(input('post.checked') && in_array(input('post.checked'), [1,2])){
                        $checked = input('post.checked');
                        // 启动事务
                        Db::startTrans();
                        try {
                            $refuse = input('post.refuse') ? input('post.refuse') : '';
                            //更新审核状态
                            Db::name('comment_apply')->where('id',$id)
                                ->update(['status'=>$checked,'refuse'=>$refuse,'check_time'=>time()]);

                            if ($checked == 1){
                                //申述通过,隐藏评论
                                Db::name('comment')->where('id',$info['cid'])
                                    ->update(['checked'=>2]);
                            }

                            // 提交事务
                            Db::commit();
                            $value = array('status'=>1, 'mess'=>'设置成功');
                        } catch (\Exception $e) {
                            // 回滚事务
                            Db::rollback();
                            $value = array('status'=>0,'mess'=>'设置失败');
                        }
                    }else{
                        $value = array('status'=>0, 'mess'=>'参数错误');
                    }
                }else{
                    $value = array('status'=>0, 'mess'=>'找不到相关信息');
                }
            }else{
                $value = array('status'=>0, 'mess'=>'缺少参数');
            }
            return $value;
        }else{
            if(input('id')){
                $id = input('id');

                $coms = Db::name('comment_apply')->alias('a')
                    ->join('comment b','a.cid = b.id')
                    ->join('shops c','b.shop_id = c.id')
                    ->join('order_goods d','b.orgoods_id = d.id')
                    ->join('member e','b.user_id = e.id')
                    ->field('d.goods_name,d.goods_attr_str,c.shop_name,e.user_name,e.phone,
            b.goods_star,b.service_star,b.logistics_star,b.content,b.time,a.status,a.id,a.cid,a.reason,a.refuse')
                    ->where('a.id',$id)
                    ->find();
                if($coms){
                    $coms['images'] = Db::name('comment_pic')->where('com_id',$coms['cid'])->select();
                    if($coms['images']){
                        foreach ($coms['images'] as $ik=>$iv){
                            $coms['images'][$ik]['img_url'] = $iv['img_url'];
                        }
                    }
                    $this->assign('pnum',input('page'));
                    $this->assign('filter',input('filter'));
                    $this->assign('coms',$coms);
                    return $this->fetch();
                }else{
                    $this->error('找不到相关信息');
                }
            }else{
                $this->error('缺少参数');
            }
        }
    }
}