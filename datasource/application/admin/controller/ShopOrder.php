<?php
namespace app\admin\controller;
use app\admin\controller\Common;
use app\Service\AfterSaleService;
use app\Service\ExportService;
use app\Service\OrderService;
use think\Db;

class ShopOrder extends Common{

    public function lst(){
//        $shop_id = session('shop_id');
//        $where['a.shop_id'] = $shop_id;
        $filter = input('filter');
        if(!$filter || !in_array($filter, array(1,2,3,4,5,6,10))){
            $filter = 10;
        }
        switch ($filter){
            //待发货
            case 1:
                $where = array('a.state'=>1,'a.fh_status'=>0,'a.order_status'=>0);
                break;
            //已发货
            case 2:
                $where = array('a.state'=>1,'a.fh_status'=>1,'a.order_status'=>0,'a.supplier_id'=>['gt',0]);
                break;
            //已完成
            case 3:
                $where = array('a.state'=>1,'a.fh_status'=>1,'a.order_status'=>1);
                break;
            //待支付
            case 4:
                $where = array('a.state'=>0,'a.fh_status'=>0,'a.order_status'=>0);
                break;
            //已关闭
            case 5:
                $where = array('a.order_status'=>2);
                break;
            //已申请发货
            case 6:
                $where = array('a.state'=>1,'a.fh_status'=>1,'a.order_status'=>0,'a.supplier_id'=>0);
                break;
            //全部
//			case 10:
//                $where = array();
//			break;
        }

        if(cookie('keyword')){
            $where['a.ordernumber'] = cookie('keyword');
        }

        if(cookie('shop_name')){
            $keywords = cookie('shop_name');
            $shops = Db::name('shops')->where(['shop_name'=>['like',"%$keywords%"]])->field('id')->find();
            if($shops){
                $where['a.shop_id'] = $shops['id'];
            }else{
                $where['a.shop_id'] = 'aa';
            }
        }

        if(cookie('order_zt') != ''){
            $order_zt = (int)cookie('order_zt');

            if($order_zt != 0){
                switch($order_zt){
                    //待发货
                    case 1:
                        $where['a.state'] = 1;
                        $where['a.fh_status'] = 0;
                        $where['a.order_status'] = 0;
                        break;
                    //已发货
                    case 2:
                        $where['a.state'] = 1;
                        $where['a.fh_status'] = 1;
                        $where['a.order_status'] = 0;
                        break;
                    //已完成
                    case 3:
                        $where['a.state'] = 1;
                        $where['a.fh_status'] = 1;
                        $where['a.order_status'] = 1;
                        break;
                    //待支付
                    case 4:
                        $where['a.state'] = 0;
                        $where['a.fh_status'] = 0;
                        $where['a.order_status'] = 0;
                        break;
                    //已关闭
                    case 5:
                        $where['a.order_status'] = 2;
                        break;
                }
            }
        }

        if(cookie('zf_type') != ''){
            $zf_type = (int)cookie('zf_type');
            if($zf_type != 0){
                switch($zf_type){
                    //余额支付
                    case 1:
                        $where['a.zf_type'] = 1;
                        break;
                    case 2:
                        $where['a.zf_type'] = 2;
                        break;
                    case 3:
                        $where['a.zf_type'] = 3;
                        break;
                }
            }
        }

        if(cookie('endtime') && cookie('starttime')){
            $where['a.addtime'] = array(array('egt',strtotime(cookie('starttime'))), array('lt',strtotime(cookie('endtime'))));
        }

        if(cookie('starttime') && !cookie('endtime')){
            $where['a.addtime'] = array('egt',strtotime(cookie('starttime')));
        }

        if(cookie('endtime') && !cookie('starttime')){
            $where['a.addtime'] = array('lt',strtotime(cookie('endtime')));
        }


        $openSourceGoods = get_config_value('open_source_goods');
        $list = Db::name('order')
            ->alias('a')
            ->field('a.*,b.user_name,b.phone,c.shop_name,order_zong.order_number as zong_order_number')
            ->join('sp_member b','a.user_id = b.id','LEFT')
            ->join('sp_shops c','a.shop_id = c.id','LEFT')
            ->join('sp_order_zong order_zong','a.zong_id = order_zong.id','LEFT')
            ->where('a.shouhou',0)
            ->where('a.supplier_id','>', 0)
            ->where($where)
            ->order('a.addtime desc')
            ->paginate(25);
        $page = $list->render();

        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign('open_source_goods',$openSourceGoods);
        $this->assign('filter',$filter);
        $this->assign('pnum',$pnum);
        $this->assign('page',$page);// 赋值分页输出
        $this->assign('list',$list);// 赋值数据集
        if(request()->isAjax()){
            return $this->fetch('ajaxpage');
        }else{
            return $this->fetch('lst');
        }
    }

    //订单详情
    public function info(){
        if(input('order_id')){
            $shop_id = session('shop_id');
            $order_id = input('order_id');
            $orders = Db::name('order')->alias('a')
                ->join('sp_member b','a.user_id = b.id','LEFT')
                ->join('sp_shops c','a.shop_id = c.id','LEFT')
                ->field('a.*,b.user_name,b.phone,c.shop_name')
                ->where('a.id',$order_id)
                ->where('a.shop_id','neq',$shop_id)
                ->find();
            if($orders){
                if($orders['state'] == 1 && $orders['fh_status'] == 0 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 1;
                }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 2;
                }elseif($orders['state'] == 1 && $orders['fh_status'] == 1 && $orders['order_status'] == 1){
                    $orders['zhuangtai'] = 3;
                }elseif($orders['state'] == 0 && $orders['fh_status'] == 0 && $orders['order_status'] == 0){
                    $orders['zhuangtai'] = 4;
                }elseif($orders['order_status'] == 2){
                    $orders['zhuangtai'] = 5;
                }elseif($orders['order_status'] == 3){
                    $orders['zhuangtai'] = 6;
                }

                if($orders['order_type'] == 2){
                    $pintuans = Db::name('pintuan')->where('id',$orders['pin_id'])->field('id,pin_num,tuan_num,state,pin_status,timeout')->find();
                    $assembles = Db::name('order_assemble')->where('pin_id',$pintuans['id'])->where('order_id',$orders['id'])->find();
                }else{
                    $pintuans = array();
                    $assembles = array();
                }
                $orderService = new OrderService();
                $order_goodres = Db::name('order_goods')->where('order_id',$orders['id'])->select();
                foreach ($order_goodres as $k => $v){
                    $order_goodres[$k]['dan_price'] = sprintf("%.2f", $v['price']*$v['goods_num']);
                    $order_goodres[$k]=$orderService->thumbUrlRow($order_goodres[$k]);
                }
                $psres = Db::name('logistics')->where('is_show',1)->field('id,log_name')->order('sort asc')->select();

                $wulius = Db::name('order_wuliu')->where('order_id',$order_id)->find();

                if($wulius){
                    $log_name = Db::name('logistics')->where('id',$wulius['ps_id'])->value('log_name');
                }else{
                    $log_name = '';
                }
                $openSourceGoods = get_config_value('open_source_goods');

                if ($orders['coupon_str'] !== '') {
                    //$orders['coupon_str'] = str_replace(['满', '减'], [lang('满').'₫', lang('减').'₫'], $orders['coupon_str']);
                    $orders['coupon_str'] = $orderService->couponStr($orders['coupon_str']);
                }
                $this->assign('open_source_goods',$openSourceGoods);
                $this->assign('psres',$psres);
                $this->assign('orders',$orders);
                $this->assign('pintuans',$pintuans);
                $this->assign('assembles',$assembles);
                $this->assign('order_goodres',$order_goodres);
                $this->assign('wulius',$wulius);
                $this->assign('log_name',$log_name);
                return $this->fetch();
            }else{
                $this->error('订单信息错误');
            }
        }else{
            $this->error('缺少订单信息');
        }
    }

    public function search(){
        if(input('post.keyword') != ''){
            cookie('keyword',input('post.keyword'),7200);
        }else{
            cookie('keyword',null);
        }

        if(input('post.shop_name') != ''){
            cookie('shop_name',input('post.shop_name'),7200);
        }else{
            cookie('shop_name',null);
        }


        if(input('post.order_type') != ''){
            cookie("order_type", input('post.order_type'), 7200);
        }else{
            cookie('order_type',null);
        }

        if(input('post.order_zt') != ''){
            cookie("order_zt", input('post.order_zt'), 7200);
        }else{
            cookie('order_zt',null);
        }

        if(input('post.zf_type') != ''){
            cookie("zf_type", input('post.zf_type'), 7200);
        }else{
            cookie('zf_type',null);
        }

        if(input('post.starttime') != ''){
            $shorstarttime = input('post.starttime');
            cookie('starttime',$shorstarttime,7200);
        }else{
            cookie('starttime',null);
        }

        if(input('post.endtime') != ''){
            $shorendtime = input('post.endtime');
            cookie('endtime',$shorendtime,7200);
        }else{
            cookie('endtime',null);
        }
        return 1;
    }

	public function checkorder(){

		if(input('id')){
		    $shop_id = session('shop_id');
		    $order_id = input('id');
		    $orders = Db::name('order')->alias('a')->field('a.*,b.user_name,b.phone,c.shop_name,d.pro_name,f.city_name,g.area_name')->join('sp_member b','a.user_id = b.id','LEFT')->join('sp_shops c','a.shop_id = c.id','LEFT')->join('sp_province d','a.pro_id = d.id','LEFT')->join('sp_city f','a.city_id = f.id','LEFT')->join('sp_area g','a.area_id = g.id','LEFT')->where('a.id',$order_id)->where('a.shop_id','neq',$shop_id)->find();
		    if($orders){

				$wulius = Db::name('order_wuliu')->where('order_id',$order_id)->find();

				$psres = Db::name('logistics')->where('is_show',1)->field('id,log_name')->order('sort asc')->select();
			}

			$this->assign('wulius',$wulius);
			$this->assign('psres',$psres);

			$this->assign('orders',$orders);

		}

		return $this->fetch();

	}

	//保存物流信息
	public function savewuliu(){
	    if(request()->isPost()){
	        if(input('post.ps_id') && input('post.psnum') && input('post.order_id')){
	            $ps_id = input('post.ps_id');
	            $psnum = input('post.psnum');
	            $order_id = input('post.order_id');
	            $wuliu_infos = Db::name('order_wuliu')->where('psnum',$psnum)->find();
	            if(!$wuliu_infos){
	                $logs = Db::name('logistics')->where('id',$ps_id)->find();
	                $orders = Db::name('order')->where('id',$order_id)->where('state',1)->where('order_status',0)->field('id,order_type,pin_id,pin_type')->find();
	                if($logs){
	                    if($orders){
	                        if($orders['order_type'] == 2){
	                            $pintuans = Db::name('pintuan')->where('id',$orders['pin_id'])->where('state',1)->where('pin_status',1)->field('id')->find();
	                            if(!$pintuans){
	                                $value = array('status'=>0,'mess'=>'拼团未完成，保存失败');
	                                return json($value);
	                            }
	                        }

	                        $wulius = Db::name('order_wuliu')->where('order_id',$order_id)->find();
	                        if($wulius){
	                            $count = Db::name('order_wuliu')->update(array('ps_id'=>$ps_id,'psnum'=>$psnum,'id'=>$wulius['id']));
								if($count !== false){
	                                $value = array('status'=>1,'mess'=>'保存成功');
	                            }else{
	                                $value = array('status'=>0,'mess'=>'保存失败');
	                            }
	                        }else{
	                            $lastId = Db::name('order_wuliu')->insertGetId(array('ps_id'=>$ps_id,'psnum'=>$psnum,'order_id'=>$order_id));
								if($lastId){
	                                $value = array('status'=>1,'mess'=>'保存成功');
	                            }else{
	                                $value = array('status'=>0,'mess'=>'保存失败');
	                            }
	                        }
	                    }else{
	                        $value = array('status'=>0,'mess'=>'订单信息错误，保存失败');
	                    }
	                }else{
	                    $value = array('status'=>0,'mess'=>'物流信息错误，保存失败');
	                }
	            }else{
	                $value = array('status'=>0,'mess'=>'运单号已存在');
	            }
	        }else{
	            $value = array('status'=>0,'mess'=>'请完善物流信息，保存失败');
	        }
	        return json($value);
	    }
	}

    public function fachu(){
        if(request()->isPost()){
            if(input('post.order_id')){
                $order_id = input('post.order_id');
                $orders = Db::name('order')->where('id',$order_id)->where('state',1)->where('fh_status',0)->where('order_status',0)->field("*")->find();
                if($orders){
                    $ordouts = Db::name('order_timeout')->where('id',1)->find();

                    if($orders['order_type'] == 2){
                        $pintuans = Db::name('pintuan')->where('id',$orders['pin_id'])->where('state',1)->where('pin_status',1)->field('id')->find();
                        if(!$pintuans){
                            $value = array('status'=>0,'mess'=>'拼团未完成，发货失败');
                            return json($value);
                        }
                    }

                    if($orders['shouhou'] == 0){
                        $order_goodres = Db::name('order_goods')->where('order_id',$orders['id'])->field('th_status')->select();
                        if($order_goodres){
                            foreach ($order_goodres as $v){
                                if(in_array($v['th_status'], array(1,2))){
                                    $value = array('status'=>0,'mess'=>'订单存在商品在申请退款中，请处理后发货');
                                    return json($value);
                                }
                            }
                            $wulius = Db::name('order_wuliu')->where('order_id',$order_id)->find();
                            if($wulius){
                                $zdsh_time = time()+$ordouts['zdqr_sh_time']*24*3600;
                                $count = Db::name('order')->update(array('fh_status'=>1,'fh_time'=>time(),'zdsh_time'=>$zdsh_time,'id'=>$order_id));
                                if($count > 0){
                                    if(substr($wulius['psnum'],0,2) == 'NG'){
                                        $seturl = get_config_value("self_express");
                                        $orders['express_no'] = $wulius['psnum'];
                                        https_request($seturl,$orders);
                                    }
                                    $value = array('status'=>1,'mess'=>'发货成功');
                                }else{
                                    $value = array('status'=>0,'mess'=>'发货失败');
                                }
                            }else{
                                $value = array('status'=>0,'mess'=>'请先保存物流信息，发货失败');
                            }
                        }else{
                            $value = array('status'=>0,'mess'=>'订单异常，发货失败');
                        }
                    }else{
                        $value = array('status'=>0,'mess'=>'订单存在商品在申请退款中，请处理后发货');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'找不到相关待发货订单，发货失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'缺少订单信息，发货失败');
            }

            return json($value);
        }
    }


    /**
     * 向供货商申请发货
     */
    public function applyGoods(){
        if(request()->isPost()){
            if(input('post.order_id')){
                $orderId = input('post.order_id');
                $orderGoodss= db('order_goods')->where('order_id',$orderId)->select();
                $totalPrice = 0;

                $order_info = db('order')->where('id',$orderId)->find();
                if(!$order_info){
                    $value = array('status'=>0,'mess'=>'获取订单失败');
                    return json($value);
                }
                if($order_info['state'] != 1 && $order_info['fh_status'] != 0 && $order_info['order_status'] != 0 && $order_info['source_type'] != 1){
                    $value = array('status'=>0,'mess'=>'订单状态错误，商品无法申请发货');
                    return json($value);
                }

                foreach ($orderGoodss as $k => $v){
                    $goodsInfo = db('goods')->where('id',$v['goods_id'])->find();
                    if(empty($v['goods_attr_str'])){
                        $totalPrice += db('goods')->where('id',$goodsInfo['related_goods_id'])->value('shop_price') * $v['goods_num'];
                        if(!$totalPrice){
                            $value = array('status'=>0,'mess'=>'产品库商品不存在，无法申请发货');
                            return json($value);
                        }
                    }else{
                        $title = [];
                        $goodsAttrStr = explode(";",$v['goods_attr_str']);
                        foreach ($goodsAttrStr as $k1 => $v1){
                            $num = intval(strripos($v1,':'));
                            $title[] = mb_substr($v1,$num+1);
                        }
                        $title = implode('+',$title);
                        $goodsOption =  db('goods_option')->where(['goods_id'=>$goodsInfo['related_goods_id'],'title'=>$title])->find();
                        if(!$goodsOption){
                            $value = array('status'=>0,'mess'=>'产品库商品不存在，无法申请发货');
                            return json($value);
                        }
                        if($goodsOption['is_seckill'] == 1){
                            $totalPrice += $goodsOption['seckill_price']  * $v['goods_num'];
                        }elseif($goodsOption['assemble_price'] == 1){
                            $totalPrice += $goodsOption['assemble_price'] * $v['goods_num'];
                        }elseif($goodsOption['is_integral'] == 1){
                            $totalPrice += $goodsOption['integral_price']  * $v['goods_num'];
                        }else{
                            $totalPrice += $goodsOption['shop_price']  * $v['goods_num'];
                        }
                    }
                }

                $supplier_id = $order_info['supplier_id'];
                $supplierWallet=db('supplier_wallet')->where('supplier_id',$supplier_id)->find();

                // 启动事务
                Db::startTrans();
                try{

                    //处理商家钱包明细
                    db('supplier_wallet')->where('supplier_id',$supplier_id)->setInc('price',$totalPrice);
                    $data = [];
                    $data['de_type'] = 1;
                    $data['sr_type'] = 1;
                    $data['price'] = $totalPrice;
                    $data['order_type'] = 1;
                    $data['order_id'] = $orderId;
                    $data['supplier_id'] = $supplier_id;
                    $data['wat_id'] = $supplierWallet['id'];
                    $data['time'] = time();
                    db('supplier_detail')->insertGetId($data);


                    db('order')->where('id',$orderId)->update(['source_type'=>2,'shop_price'=>$totalPrice,'wait_supplier_status'=>1]);
                    // 提交事务
                    Db::commit();
                    $value = array('status'=>1,'mess'=>'申请发货成功！');
                } catch (\Exception $e) {
                    // 回滚事务
                    Db::rollback();
                }

            }else{
                $value = array('status'=>0,'mess'=>'申请发货失败！');
            }
            return json($value);
        }
    }

    public function export()
    {
        $data      = input('post.');
        $admin_id  = session('admin_id');
        $file_name = 'shop_order_' . date('YmdHis') . '.csv';
        ExportService::checkTimeDifference($data, 30);
        ExportService::createTask('exportShopOrder', $admin_id, $file_name, $data);
        return json(['status' => 1, 'mess' => '操作成功']);
    }

    public function downloadExcelTemplate()
    {
        $excel = new \PHPExcel();
        $sheet = $excel->setActiveSheetIndex(0); // 获取第一个工作表

        // 设置表头
        $sheet->setCellValue('A1', 'Order Number');
        $sheet->setCellValue('B1', 'Logistics Name');
        $sheet->setCellValue('C1', 'Tracking Number');

        $fileName = 'bulk_delivery_template.xlsx';

        // 设置文件下载头
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=\"{$fileName}\"");
        header('Cache-Control: max-age=0');

        // 创建 Writer，保存文件并输出
        $writer = \PHPExcel_IOFactory::createWriter($excel, 'Excel2007');
        $writer->save('php://output'); // 输出到浏览器
        exit;
    }

    public function exportAndSelfSend()
    {
        $file             = request()->file('file');
        $file             = $file->getInfo();
        $fileTmpPath      = $file['tmp_name'];
        $fileType         = $file['type'];
        $allowedFileTypes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // .xlsx
            'application/vnd.ms-excel', // .xls
        ];

        if (!in_array($fileType, $allowedFileTypes)) {
            api_throw('The uploaded file format is not supported');
        }
        $spreadsheet = \PHPExcel_IOFactory::load($fileTmpPath);
        $worksheet   = $spreadsheet->getActiveSheet();
        $highestRow  = $worksheet->getHighestRow(); // 获取表格总行数

        if ($highestRow > 1000) {
            api_throw('The number of rows in the table cannot exceed 1000');
        }
        $rows         = $worksheet->toArray(null, true, true, true);
        $logistics    = Db::name('logistics')->order('sort', 'asc')->where('is_show', 1)->column('log_name');
        $orderService = new OrderService();
        $order_config = Db::name('order_timeout')->where('id', 1)->find();
        foreach ($rows as $item) {
            $order_code = $item['A'];
            $order      = Db::name('order')->where('ordernumber', $order_code)->find();
            if ($order == null) {
                continue;
            }
            if (!in_array($item['B'], $logistics)) {
                continue;
//                api_throw('The logistics company is not supported');
            }
            if ($order['state'] == 1 && $order['order_status'] == 0 && $order['is_send_out'] == 0) {
                $orderService->updateOrderAndNotify($order['id'], $item['B'], $item['C'], $order_config);
            }
        }
        api_return();
    }

    public function exportAndUpdateExpress()
    {
        $file             = request()->file('file');
        $file             = $file->getInfo();
        $fileTmpPath      = $file['tmp_name'];
        $fileType         = $file['type'];
        $allowedFileTypes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // .xlsx
            'application/vnd.ms-excel', // .xls
        ];

        if (!in_array($fileType, $allowedFileTypes)) {
            api_throw('The uploaded file format is not supported');
        }
        $spreadsheet = \PHPExcel_IOFactory::load($fileTmpPath);
        $worksheet   = $spreadsheet->getActiveSheet();
        $highestRow  = $worksheet->getHighestRow(); // 获取表格总行数

        if ($highestRow > 1000) {
            api_throw('The number of rows in the table cannot exceed 1000');
        }
        $rows         = $worksheet->toArray(null, true, true, true);
        $logistics    = Db::name('logistics')->order('sort', 'asc')->where('is_show', 1)->column('log_name');
        $orderService = new OrderService();

        foreach ($rows as $item) {
            $order_code = $item['A'];
            $order      = Db::name('order')->where('ordernumber', $order_code)->find();
            if ($order == null) {
                continue;
            }
            if (!in_array($item['B'], $logistics)) {
                continue;
            }
            $express = Db::name('order_wuliu')->where('order_id', $order['id'])->find();
            if ($express != null){
                Db::name('order_wuliu')->where('order_id', $order['id'])->update(['ps_name'=>$item['B'],'ps_num'=>$item['C']]);
                $orderService->addOrderWuliuLog(['id' => $express['id'], 'ps_name' => $item['B'], 'ps_num' => $item['C']], session('admin_id'), 'system', 0);
            }
        }
        api_return();
    }

    //显示运单号信息
    public function showsend(){

        $id      = input('id');
        $orderWuliu=Db::name('order_wuliu')->where('order_id', $id)->find();
        $orderWuliuLog=Db::name('order_wuliu_log')->where('order_wuliu_id', $orderWuliu['id'])->select();
        $shop_id=Db::name('order')->where('id', $id)->value("shop_id");
        $this->assign('shop_id', $shop_id);
        $this->assign('orderWuliuLog', $orderWuliuLog);
        return $this->fetch();
    }

    public function importAndCancelOrder()
    {
        $file             = request()->file('file');
        $file             = $file->getInfo();
        $fileTmpPath      = $file['tmp_name'];
        $fileType         = $file['type'];
        $allowedFileTypes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', // .xlsx
            'application/vnd.ms-excel', // .xls
        ];

        if (!in_array($fileType, $allowedFileTypes)) {
            api_throw('The uploaded file format is not supported');
        }
        $spreadsheet = \PHPExcel_IOFactory::load($fileTmpPath);
        $worksheet   = $spreadsheet->getActiveSheet();
        $highestRow  = $worksheet->getHighestRow(); // 获取表格总行数

        if ($highestRow > 100) {
            api_throw('The number of rows in the table cannot exceed 100');
        }
        $rows         = $worksheet->toArray(null, true, true, true);
        $afterSaleService = new AfterSaleService();
        foreach ($rows as $item) {
            $order_code = $item['A'];
            $order      = Db::name('order')
                ->where('ordernumber', $order_code)
                ->where('order_status', 0)
                ->where('state', 1)
                ->find();
            if ($order == null) {
                continue;
            }

            $afterSale = Db::name('order_after_sale')->where(['order_id'=>$order['id']])->find();
            if ($afterSale != null){
                continue;
            }

            try {
                Db::startTrans();

                // 写入售后退款订单
                $order_goods = Db::name('order_goods')
                    ->where(['order_id'=>$order['id']])
                    ->find();
                $afterSale = $afterSaleService->applyAfterSale([
                    'reason'         => 'The order has not been shipped due to timeout',
                    'desc'           => '',
                    'type'           => AfterSaleService::TYPE_REFUND_ONLY,
                    'images'         => [],
                    'goods_quantity' => $order_goods['goods_num'],
                    'is_refund_fee'  => 1,
                ], $order);

                //执行退款，售后完成操作
                $status = AfterSaleService::STATUS_COMPLETED;
                $afterSaleService->refundToUserBalance($order, $order['user_id'], $afterSale['refund_amount'], $afterSale['id']);
                //更新状态
                $afterSaleService->updateAfterSaleAndOrderStatus($afterSale, $status);
                //添加操作记录
                $afterSaleService->addAfterSaleLog($afterSale, 'system', $afterSale['shop_id'], $status);
                Db::commit();

            } catch (\Exception $e) {
                Db::rollback();
            }
        }
        api_return();
    }
}
