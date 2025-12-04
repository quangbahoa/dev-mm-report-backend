<?php
namespace app\supplierapi\controller;
use app\supplierapi\controller\Common;
use think\Db;

class Rzmessage extends Common
{

    //获取入住资料
    public function getShopRzInfo(){

        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess']);
        } else { // 成功则返回$userId
            $user_id = $tokenRes['user_id'];
            $supplierId = $tokenRes['supplier_id'];
        }

        $applys = Db::name('supplier_apply_info')->alias('a')->field('a.*,b.industry_name,c.pro_name,d.city_name,u.area_name')->join('sp_industry b','a.indus_id = b.id','LEFT')->join('sp_province c','a.pro_id = c.id','LEFT')->join('sp_city d','a.city_id = d.id','LEFT')->join('sp_area u','a.area_id = u.id','LEFT')->where('a.supplier_id',$supplierId)->where('a.checked',1)->where('a.qht',1)->where('a.complete',1)->find();
        if(!$applys){
            datamsg(400, '找不到相关信息');
        }
        $applys['apply_time'] = $applys['apply_time'] ? date("Y-m-d H:i:s",$applys['apply_time']) : "";
        $applys['checked_time'] = $applys['checked_time'] ? date("Y-m-d H:i:s",$applys['checked_time']) : "";
        $applys['complete_time'] = $applys['complete_time'] ? date("Y-m-d H:i:s",$applys['complete_time']) : "";
        $applys['pay_time'] = $applys['pay_time'] ? date("Y-m-d H:i:s",$applys['pay_time']) : "";
        $applys['qht_time'] = $applys['qht_time'] ? date("Y-m-d H:i:s",$applys['qht_time']) : "";

         $rz_orders = Db::name('rz_order')->alias('a')->field('a.*,b.industry_name,b.ser_price,b.remind')->join('sp_industry b','a.indus_id = b.id','LEFT')->where('a.apply_id',$applys['id'])->find();
        if($rz_orders){
            $rz_orders['addtime'] = $rz_orders['addtime'] ? date("Y-m-d H:i:s",$rz_orders['addtime']) : "";
            $rz_orders['pay_time'] = $rz_orders['pay_time'] ? date("Y-m-d H:i:s",$rz_orders['pay_time']) : "";
        }
        $manageres = Db::name('manage_apply')->where('apply_id',$applys['id'])->field('cate_id')->select();
        $managearr = array();
        foreach ($manageres as $v){
            $managearr[] = $v['cate_id'];
        }
        $managearr = implode(',', $managearr);
        $cateres = Db::name('category')->where('id','in',$managearr)->where('pid',0)->field('id,cate_name')->order('sort asc')->select();
        $this->assign('applys',$applys);
        $this->assign('rz_orders',$rz_orders);
        $this->assign('cateres',$cateres);
        $data = [];
        $data['orders'] = $rz_orders;
        $data['applys'] = $applys;
        $data['cateres'] = $cateres;

        datamsg(200, '获取店铺经营类目信息成功', $data);

    }


}