<?php
namespace app\supplierapi\controller;

use think\Db;

class Search extends Common{

    //搜索商品
    public function goods(){
        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        $where = ['is_recycle'=>0,'shop_id'=>0];

        //搜索分类
        if(input('post.cid')){
            $cid = input('post.cid');
            $where['cate_id'] = ['=',$cid];
        }

        //搜索关键字
        if(input('post.keyword')){
            $keyword = input('post.keyword');
            $where['goods_name|search_keywords'] = ['like','%' . $keyword . '%'];
        }

        //搜索类型
        $filter = input('post.filter') ? input('post.filter') : 1;
        $order = ['id'=>'desc'];
        switch ($filter){
            case 1://推荐
                $order = ['recommend'=>'asc','id'=>'desc'];
                break;
            case 2://新品
                $order = ['id'=>'desc'];
                break;
            case 3://销量
                $order = ['sale_num'=>'desc'];
                break;
            case 4://价格
                $sort = input('post.sort') ? input('post.sort') : 'asc';
                $min_price = input('post.min_price');
                $max_price = input('post.max_price');
                if (!empty($min_price)){
                    $where['shop_price'] = ['>=',$min_price];
                }
                if (!empty($max_price)){
                    $where['shop_price'] = ['<=',$max_price];
                }
                if (!empty($min_price) && !empty($max_price)){
                    if ($min_price >= $max_price){
                        datamsg(400,'最低价格需小于最大价格');
                    }
                    $where['shop_price'] = ['between',[$min_price,$max_price]];
                }
                $order = ['shop_price'=>$sort];
                break;
        }

        $data = Db::name('goods')
            ->field('id,thumb_url,goods_name,market_price,shop_price')
            ->where($where)
            ->order($order)
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v){
                $v['goods_name'] = $this->getGoodsLangName($v['id'], $this->langCode);
                return $v;
            });

        datamsg(200,'成功',$data);
    }

}
