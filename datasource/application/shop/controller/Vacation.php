<?php
namespace app\shop\controller;

use think\Db;

class Vacation extends Common{

    public function lst(){
        $shopId = session('shopsh_id');

        $list = Db::name('shop_vacation')
            ->where('shop_id',$shopId)
            ->order(['start'=>'desc','id'=>'asc'])
            ->paginate(10)
            ->each(function ($v){
                if ($v['is_end'] == 1){
                    $v['status'] = 4;
                }else{
                    if ($v['start'] > time()){
                        $v['status'] = 1;
                    } elseif ($v['start'] < time() && ($v['end'] + 86399) > time()) {
                        $v['status'] = 2;
                    }else{
                        $v['status'] = 3;
                    }
                }
                return $v;
            });
        $page = $list->render();
        if (input('page')) {
            $pnum = input('page');
        } else {
            $pnum = 1;
        }
        //总假期天数
        $total = get_config_value('shop_vacation');
        //当前月已休假天数
        $year = date('Y');
        $month = date('n');
        $use = Db::name('shop_date')->where(['shop_id'=>$shopId,'year'=>$year,'month'=>$month])->count();
        $this->assign('total', $total);
        $this->assign('use', $use);
        $this->assign('pnum', $pnum);
        $this->assign('list', $list);
        $this->assign('page', $page);
        if (request()->isAjax()) {
            return $this->fetch('ajaxpage');
        } else {
            return $this->fetch();
        }
    }

    public function add(){
        $shopId = session('shopsh_id');
        if (request()->isAjax()) {
            if (!input('post.start') || !input('post.end')){
                datamsg(0,'日期不能为空');
            }
            $start = strtotime(input('post.start'));
            $end = strtotime(input('post.end'));
            $check = $this->check($start,$end,$shopId);
            if ($check['status'] == 0){
                datamsg(0,$check['msg']);
            }

            // 启动事务
            Db::startTrans();
            try {
                $add = Db::name('shop_vacation')->insertGetId([
                    'shop_id'=>$shopId,
                    'start'=>$start,
                    'end'=>$end,
                    'day'=>$check['day_total'],
                ]);

                while ($start <= $end){
                    $data[] = [
                        'shop_id'=>$shopId,
                        'vacation_id'=>$add,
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
                ys_admin_logs('新增店铺假期', 'shop_vacation', $add);
                datamsg(1,'新增成功');
            } catch (\Exception $e) {
                // 回滚事务
                Db::rollback();
                datamsg(0,'新增失败');
            }
        } else {
            //总假期天数
            $total = get_config_value('shop_vacation');
            //当前月已休假天数
            $year = date('Y');
            $month = date('n');
            $use = Db::name('shop_date')->where(['shop_id'=>$shopId,'year'=>$year,'month'=>$month])->count();
            $this->assign('total', $total);
            $this->assign('use', $use);
            return $this->fetch();
        }
    }

    public function edit(){
        if(request()->isAjax()){
            if(input('post.id')){
                $shopId = session('shopsh_id');
                if (!input('post.start') || !input('post.end')){
                    datamsg(0,'日期不能为空');
                }
                $id = input('post.id');

                $start = strtotime(input('post.start'));
                $end = strtotime(input('post.end'));
                $check = $this->check($start,$end,$shopId,$id);
                if ($check['status'] == 0){
                    datamsg(0,$check['msg']);
                }

                // 启动事务
                Db::startTrans();
                try {
                    Db::name('shop_vacation')->where('id',$id)->update([
                        'start'=>$start,
                        'end'=>$end,
                        'day'=>$check['day_total'],
                    ]);

                    while ($start <= $end){
                        $data[] = [
                            'shop_id'=>$shopId,
                            'vacation_id'=>$id,
                            'date'=>date('Y-m-d',$start),
                            'year'=>date('Y',$start),
                            'month'=>date('n',$start),
                            'day'=>date('j',$start),
                        ];
                        $start = strtotime('+1 day',$start);
                    }
                    Db::name('shop_date')->where('vacation_id',$id)->delete();
                    Db::name('shop_date')->insertAll($data);

                    //提交事务
                    Db::commit();
                    ys_admin_logs('编辑店铺假期','shop_vacation',input('post.id'));
                    datamsg(1,'编辑成功');
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                    datamsg(0,'编辑失败');
                }
            }else{
                datamsg(0,'缺少参数');
            }
        }else{
            if(input('id')){
                $info = Db::name('shop_vacation')->find(input('id'));
                $info['start'] = date('Y-m-d',$info['start']);
                $info['end'] = date('Y-m-d',$info['end']);
                if($info){
                    $this->assign('info', $info);
                    return $this->fetch();
                }else{
                    $this->error('找不到相关信息');
                }
            }else{
                $this->error('缺少参数');
            }
        }
    }

    public function end(){
        if (!input('post.id')){
            datamsg(0,'缺少参数');
        }
        $id = input('post.id');
        $shopId = session('shopsh_id');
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
        ys_admin_logs('结束店铺假期', 'shop_vacation', $id);
        datamsg(1,'成功');
    }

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
}