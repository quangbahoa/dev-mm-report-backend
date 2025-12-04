<?php

namespace app\supplieradmin\model;
use think\Model;
use app\common\Lookup;

class GoodsImportRecord extends Model{
    
    public static function getImportRecordList() {
        return GoodsImportRecord::order('id desc')->paginate(Lookup::pageSize);
    }
    
    public static function getImportRecordInfo($id) {
        return GoodsImportRecord::where('id', $id)->find();
    }
    
    public function getCreateTimeAttr($time) {
        return $time;
    }
    
}
