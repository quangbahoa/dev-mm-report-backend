<?php
namespace app\admin\controller;
use app\admin\model\GoodsImportRecord;
use think\Db;

class GoodsImport extends Common{
    
    public function lst() {
        $list = GoodsImportRecord::getImportRecordList();
        $page = $list->render();
        $data = array('list' => $list, 'page' => $page, 'weburl' => $this->webconfig['weburl']);
        $this->assign($data);
        return request()->isAjax() ? $this->fetch('ajaxpage') : $this->fetch();
    }

    public function import() {
        $file = request()->file('filedata');
        if (!$file) {
            return json(array('status' => 0, 'mess' => '文件不存在'));
        }
        $info = $file->validate(['size'=>3145728,'ext'=>'xls,xlsx'])->move(ROOT_PATH . 'public' . DS . 'uploads' . DS . 'goods_excel');
        if (!$info) {
            return json(array('status' => 0, 'mess' => '导入失败'));
        }
        $getSaveName = str_replace("\\","/",$info->getSaveName());
        $filepath = 'uploads/goods_excel/'.$getSaveName;
        $path = ROOT_PATH . 'public' . DS . 'uploads' . DS . 'goods_excel/' . $info->getSaveName();
        //加载PHPExcel类
        vendor("phpexcel.PHPExcel");
        //实例化PHPExcel类（注意：实例化的时候前面需要加'\'）
        if ($info->getExtension() =='xlsx') {
            $cacheMethod = \PHPExcel_CachedObjectStorageFactory::cache_in_memory_serialized;
            $cacheSettings = array();
            \PHPExcel_Settings::setCacheStorageMethod($cacheMethod, $cacheSettings);
            $objReader = new \PHPExcel_Reader_Excel2007();
        } else if ($info->getExtension() =='xls') {
            $cacheMethod = \PHPExcel_CachedObjectStorageFactory::cache_in_memory_serialized;
            $cacheSettings = array();
            \PHPExcel_Settings::setCacheStorageMethod($cacheMethod, $cacheSettings);
            $objReader = new \PHPExcel_Reader_Excel5();
        }
        $objPHPExcel = $objReader->load($path,$encode='utf-8'); //获取excel文件
        $sheet = $objPHPExcel->getSheet(0);                     //激活当前的表
        $highestRow = $sheet->getHighestRow();                  //取得总行数
        $highestColumn = $sheet->getHighestColumn();            //取得总列数

        if (($highestRow - 1) > 100){
            return json(array('status' => 0, 'mess' => '每次最多导入100条数据'));
        }

        // 启动事务
        Db::startTrans();
        try {
            $num = 0;
            for ($i = 2; $i <= $highestRow; $i++) {
                $goods_data = [
                    'goods_name' => $objPHPExcel->getActiveSheet()->getCell("A".$i)->getValue(),
                    'goods_name_en' => $objPHPExcel->getActiveSheet()->getCell("B".$i)->getValue(),
                    'goods_name_vn' => $objPHPExcel->getActiveSheet()->getCell("C".$i)->getValue(),
                    'goods_desc' => $objPHPExcel->getActiveSheet()->getCell("D".$i)->getValue(),
                    'goods_desc_en' => $objPHPExcel->getActiveSheet()->getCell("E".$i)->getValue(),
                    'goods_desc_vn' => $objPHPExcel->getActiveSheet()->getCell("F".$i)->getValue(),
                    'goods_parameter' => $objPHPExcel->getActiveSheet()->getCell("G".$i)->getValue(),
                    'goods_parameter_en' => $objPHPExcel->getActiveSheet()->getCell("H".$i)->getValue(),
                    'goods_parameter_vn' => $objPHPExcel->getActiveSheet()->getCell("I".$i)->getValue(),
                    'category' => $objPHPExcel->getActiveSheet()->getCell("J".$i)->getValue(),
                    'thumb_url' => $objPHPExcel->getActiveSheet()->getCell("K".$i)->getValue(),
                    'sku' => $objPHPExcel->getActiveSheet()->getCell("L".$i)->getValue(),
                    'total' => $objPHPExcel->getActiveSheet()->getCell("M".$i)->getValue(),
                    'market_price' =>$objPHPExcel->getActiveSheet()->getCell("N".$i)->getValue(),
                    'shop_price' =>$objPHPExcel->getActiveSheet()->getCell("O".$i)->getValue(),
                    'min_price' =>$objPHPExcel->getActiveSheet()->getCell("P".$i)->getValue(),
                    'max_price' =>$objPHPExcel->getActiveSheet()->getCell("Q".$i)->getValue(),
                    'tax_price' =>$objPHPExcel->getActiveSheet()->getCell("R".$i)->getValue(),
                    'least_quantity' =>$objPHPExcel->getActiveSheet()->getCell("S".$i)->getValue(),
                    'goods_pic' =>$objPHPExcel->getActiveSheet()->getCell("T".$i)->getValue(),
                    'search_keywords' =>$objPHPExcel->getActiveSheet()->getCell("U".$i)->getValue(),
                    'goods_brief' =>$objPHPExcel->getActiveSheet()->getCell("V".$i)->getValue(),
                ];

                $option_data = [
                    'option_one' =>$objPHPExcel->getActiveSheet()->getCell("W".$i)->getValue(),
                    'value_one' =>$objPHPExcel->getActiveSheet()->getCell("X".$i)->getValue(),
                    'option_two' =>$objPHPExcel->getActiveSheet()->getCell("Y".$i)->getValue(),
                    'value_two' =>$objPHPExcel->getActiveSheet()->getCell("Z".$i)->getValue(),
                    'stock' =>$objPHPExcel->getActiveSheet()->getCell("AA".$i)->getValue(),
                    'sku' =>$objPHPExcel->getActiveSheet()->getCell("AB".$i)->getValue(),
                ];

                //分类ID
                $cid = Db::name('category')->where('cate_name',$goods_data['category'])->value('id');
                if (empty($cid)){
                    return json(array('status' => 0, 'mess' => '分类【' . $goods_data['category'] . '】不存在'));
                }

                //新增商品
                $goods_id = Db::name('goods')->insertGetId([
                    'goods_name'=>$goods_data['goods_name'],
                    'search_keywords'=>!empty($goods_data['search_keywords']) ? $goods_data['search_keywords'] : '',
                    'thumb_url'=>!empty($goods_data['thumb_url']) ? $goods_data['thumb_url'] : '',
                    'market_price'=>!empty($goods_data['market_price']) ? $goods_data['market_price'] : 0,
                    'shop_price'=>!empty($goods_data['shop_price']) ? $goods_data['shop_price'] : 0,
                    'min_price'=>!empty($goods_data['min_price']) ? $goods_data['min_price'] : 0,
                    'max_price'=>!empty($goods_data['max_price']) ? $goods_data['max_price'] : 0,
                    'cate_id'=>$cid,
                    'goods_desc'=>!empty($goods_data['goods_desc']) ? $goods_data['goods_desc'] : '',
                    'goods_brief'=>!empty($goods_data['goods_brief']) ? $goods_data['goods_brief'] : '',
                    'shop_id'=>0,
                    'total'=>!empty($goods_data['total']) ? $goods_data['total'] : '',
                    'least_quantity'=>!empty($goods_data['least_quantity']) ? $goods_data['least_quantity'] : 0,
                    'tax_price'=>!empty($goods_data['tax_price']) ? $goods_data['tax_price'] : 0,
                    'sku'=>!empty($goods_data['sku']) ? $goods_data['sku'] : '',
                    'addtime'=>time(),
                    'leixing'=>1,
                ]);

                //多语言
                $lang_data = array();
                if (!empty($goods_data['goods_name']) || !empty($goods_data['goods_desc']) || !empty($goods_data['goods_parameter'])){
                    $lang_data[] = [
                        'goods_id'=>$goods_id, 'lang_id'=>1,
                        'goods_name'=>!empty($goods_data['goods_name']) ? $goods_data['goods_name'] : '',
                        'goods_desc'=>!empty($goods_data['goods_desc']) ? $goods_data['goods_desc'] : '',
                        'goods_parameter'=>!empty($goods_data['goods_parameter']) ? $goods_data['goods_parameter'] : '',
                    ];
                }
                if (!empty($goods_data['goods_name_en']) || !empty($goods_data['goods_desc_en']) || !empty($goods_data['goods_parameter_en'])){
                    $lang_data[] = [
                        'goods_id'=>$goods_id, 'lang_id'=>2,
                        'goods_name'=>!empty($goods_data['goods_name_en']) ? $goods_data['goods_name_en'] : '',
                        'goods_desc'=>!empty($goods_data['goods_desc_en']) ? $goods_data['goods_desc_en'] : '',
                        'goods_parameter'=>!empty($goods_data['goods_parameter_en']) ? $goods_data['goods_parameter_en'] : '',
                    ];
                }
                if (!empty($goods_data['goods_name_vn']) || !empty($goods_data['goods_desc_vn']) || !empty($goods_data['goods_parameter_vn'])){
                    $lang_data[] = [
                        'goods_id'=>$goods_id, 'lang_id'=>12,
                        'goods_name'=>!empty($goods_data['goods_name_vn']) ? $goods_data['goods_name_vn'] : '',
                        'goods_desc'=>!empty($goods_data['goods_desc_vn']) ? $goods_data['goods_desc_vn'] : '',
                        'goods_parameter'=>!empty($goods_data['goods_parameter_vn']) ? $goods_data['goods_parameter_vn'] : '',
                    ];
                }
                Db::name('goods_lang')->insertAll($lang_data);

                //商品多图
                if (!empty($goods_data['goods_pic'])){
                    $img_arr = explode(',',$goods_data['goods_pic']);
                    $pic_data = array();
                    foreach ($img_arr as $v){
                        $pic_data[] = ['goods_id'=>$goods_id,'img_url'=>$v];
                    }
                    Db::name('goods_pic')->insertAll($pic_data);
                }

                //多规格
                if (!empty(trim($option_data['value_one']))){
                    //库存
                    $stock = explode(',',$option_data['stock']);
                    foreach ($stock as $stock_v){
                        $stock2 = explode(':', trim($stock_v) );
                        $stock_arr[$stock2[0]] = $stock2[1];
                    }
                    //SKU
                    $sku = explode(',',$option_data['sku']);
                    foreach ($sku as $sku_v){
                        $sku2 = explode(':', trim($sku_v) );
                        $sku_arr[$sku2[0]] = $sku2[1];
                    }

                    $goods_option = [];
                    $is_add_spec = [];
                    $is_add_item = [];
                    $spec_item_one_id = [];
                    $spec_item_two_id = [];
                    $value_one = explode(',',$option_data['value_one']);

                    //新增spec表，规格1
                    $spec_one_id = Db::name('goods_spec')->insertGetId([
                        'goods_id'=>$goods_id,
                        'title'=>$option_data['option_one']
                    ]);
                    foreach ($value_one as $v1){
                        //新增spec_item表,规格1属性值
                        $one_id = $spec_item_one_id[] = Db::name('goods_spec_item')->insertGetId([
                            'spec_id'=>$spec_one_id,'title'=>$v1,'show'=>1
                        ]);

                        //如果有规格2
                        if (!empty(trim($option_data['value_two']))){
                            if (!in_array($option_data['option_two'],$is_add_spec)){
                                //新增spec表，规格2
                                $spec_two_id = Db::name('goods_spec')->insertGetId([
                                    'goods_id'=>$goods_id,
                                    'title'=>$option_data['option_two']
                                ]);
                                $is_add_spec[] = $option_data['option_two'];
                            }
                            $value_two = explode(',',$option_data['value_two']);
                            foreach ($value_two as $k2=>$v2){
                                if (!in_array($v2,$is_add_item)){
                                    //新增spec_item表，规格2属性值
                                    $spec_item_two_id[] = Db::name('goods_spec_item')->insertGetId([
                                        'spec_id'=>$spec_two_id,'title'=>$v2,'show'=>1
                                    ]);
                                    $is_add_item[] = $v2;
                                }

                                $key = $v1 . '*' . $v2;
                                $goods_option[] = [
                                    'goods_id'=>$goods_id,
                                    'title'=>$v1 . '+' . $v2,
                                    'market_price'=>!empty($goods_data['market_price']) ? $goods_data['market_price'] : 0,
                                    'shop_price'=>!empty($goods_data['shop_price']) ? $goods_data['shop_price'] : 0,
                                    'specs'=>$one_id . '_' . $spec_item_two_id[$k2],
                                    'stock'=>$stock_arr[$key],
                                    'min_price'=>!empty($goods_data['min_price']) ? $goods_data['min_price'] : 0,
                                    'max_price'=>!empty($goods_data['max_price']) ? $goods_data['max_price'] : 0,
                                    'sku'=>$sku_arr[$key],
                                ];
                            }
                        }else{
                            $goods_option[] = [
                                'goods_id'=>$goods_id,
                                'title'=>$v1,
                                'market_price'=>!empty($goods_data['market_price']) ? $goods_data['market_price'] : 0,
                                'shop_price'=>!empty($goods_data['shop_price']) ? $goods_data['shop_price'] : 0,
                                'specs'=>$one_id,
                                'stock'=>$stock_arr[$v1],
                                'min_price'=>!empty($goods_data['min_price']) ? $goods_data['min_price'] : 0,
                                'max_price'=>!empty($goods_data['max_price']) ? $goods_data['max_price'] : 0,
                                'sku'=>$sku_arr[$v1],
                            ];
                        }
                    }
                    //更新goods_spec表content字段
                    Db::name('goods_spec')
                        ->where('id',$spec_one_id)
                        ->update(['content'=>serialize($spec_item_one_id)]);
                    Db::name('goods_spec')
                        ->where('id',$spec_two_id)
                        ->update(['content'=>serialize($spec_item_two_id)]);

                    //新增goods_option
                    Db::name('goods_option')->insertAll($goods_option);

                    //更新goods表hasoption字段
                    Db::name('goods')->where('id',$goods_id)->update(['hasoption'=>1]);
                }

                $num++;
            }

            Db::name('goods_import_record')->insert([
                'file_path' => $filepath,
                'status' => 1,
                'create_time' => date('Y-m-d H:i:s')
            ]);

            //提交事务
            Db::commit();
            return json(array('status' => 1, 'mess' => '导入成功,共导入' . $num . '条'));
        } catch (\Exception $e){
            // 回滚事务
            Db::rollback();
            dump($e->getMessage());
            return json(array('status' => 0, 'mess' => '导入失败'));
        }
    }
    
    public function delete() {
        $id = input('id');
        if (!is_numeric($id)) {
            return json(array('status' => 0, 'mess' => '参数错误'));
        }
        $info = GoodsImportRecord::getImportRecordInfo($id);
        if (!empty($info['file_path']) && file_exists($info['file_path'])) {
            @unlink($info['file_path']);
        }
        $delResult = GoodsImportRecord::destroy($id);
        if (!$delResult) {
            return json(array('status' => 0, 'mess' => '删除失败'));
        }
        return json(array('status' => 1, 'mess' => '删除成功'));
    }
    
}