<?php

namespace app\admin\model;
use think\Model;
use think\Db;

class Currency extends Model{
    
    public function getCurrencyList($keyword, $pageSize) {
        $where = array();
        if ($keyword) {
            $where['currency_name|currency_code'] = array('like', "%{$keyword}%");
        }
        return Currency::where($where)->order('id desc')->paginate($pageSize)
            ->each(function ($v){
                $v->cname = Db::name('country')->where('id',$v->cid)->value('country_cname');
                return $v;
            });
    }
    
    public function getCurrencyInfoById($id) {
        return Currency::where('id', $id)->find();
    }
    
    public function getCreateTimeAttr($time) {
        return $time;
    }
}
