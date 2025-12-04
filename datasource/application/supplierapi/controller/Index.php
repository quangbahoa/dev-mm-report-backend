<?php

namespace app\supplierapi\controller;

use think\Db;

class Index extends Common{

    //首页
    public function index(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }

        //banner
        $banner = Db::name('ad')->where(['cate_id'=>13,'is_on'=>1])->column('ad_pic');

        //特惠货源
        $preferential = Db::name('goods')
            ->field('id,thumb_url,goods_name,market_price,shop_price')
            ->where(['preferential'=>1,'is_recycle'=>0,'shop_id'=>0])
            ->limit('5')
            ->select();
        foreach ($preferential as &$v){
            $v['goods_name'] = $this->getGoodsLangName($v['id'], $this->langCode);
        }

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        //推荐货源
        $goods = Db::name('goods')
            ->field('id,thumb_url,goods_name,market_price,shop_price')
            ->where(['recommend'=>1,'is_recycle'=>0,'shop_id'=>0])
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v){
                $v['goods_name'] = $this->getGoodsLangName($v['id'], $this->langCode);
                return $v;
            });

        datamsg(200,'成功',['banner'=>$banner,'preferential'=>$preferential,'goods'=>$goods]);
    }

    //特惠货源
    public function preferential(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }

        $size = input('param.size',10);
        $page = input('param.page',1);
        if(!is_numeric($size)){
            datamsg(400,'长度类型错误');
        }

        //搜索关键字
        $where = ['preferential'=>1,'is_recycle'=>0,'shop_id'=>0];
        if(input('post.keyword')){
            $keyword = input('post.keyword');
            $where['goods_name|search_keywords'] = ['like','%' . $keyword . '%'];
        }

        $list = Db::name('goods')
            ->field('id,thumb_url,goods_name,market_price,shop_price')
            ->where($where)
            ->order('id','desc')
            ->paginate(['page'=>$page,'list_rows'=>$size])
            ->each(function ($v){
                $v['goods_name'] = $this->getGoodsLangName($v['id'], $this->langCode);
                return $v;
            });

        datamsg(200,'成功',$list);
    }

    //分类列表
    public function categoryList(){
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess']);
        }

        cookie('think_var', 'en-us');
        $list = db('category')->where(['pid' => 0, 'is_show' => 1])->field('id,cate_name')->order('sort DESC')->select();
        $webconfig = $this->webconfig;
        foreach ($list as $keys => $value) {
            $cate_id = $value['id'];
            $list[$keys]['cate_name'] = $this->getCategoryLangName($cate_id, $this->langCode);
            $child_cate = Db::name('category')->where('pid', $cate_id)->where('is_show', 1)->field('id,cate_name,cate_pic')->order('sort asc')->select();
            if ($child_cate) {
                foreach ($child_cate as $key => $val) {
                    $child_cate[$key]['cate_pic'] = url_format($val['cate_pic'], $webconfig['weburl'], '?imageMogr2/thumbnail/80x');
                    $child_cate[$key]['cate_name'] = $this->getCategoryLangName($val['id'], $this->langCode);
                    $child_cate[$key]['three'] = Db::name('category')->where('pid', $val['id'])->where('is_show', 1)->field('id,cate_name,cate_pic')->order('sort asc')->select();
                    if (!$child_cate[$key]['three']) {
                        $child_cate[$key]['three'][] = $val;
                    }
                    foreach ($child_cate[$key]['three'] as $key2 => $val2) {
                        $child_cate[$key]['three'][$key2]['cate_pic'] = url_format($val2['cate_pic'], $webconfig['weburl'], '?imageMogr2/thumbnail/80x');
                        $child_cate[$key]['three'][$key2]['cate_name'] = $this->getCategoryLangName($val2['id'], $this->langCode);
                    }
                }
            } else {
                $child_cate = [];
            }
            $list[$keys]['three'] = $child_cate;
        }
        api_return($list);
    }

    public function getAgreement(){
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $langId = Db::name('lang')->where('lang_code',$this->langCode)->value('id');
        $content = Db::name('policy')->where('type',input('post.id'))->where('lang_id',$langId)->value('content');
        datamsg(200, '操作成功', ['content'=>$content]);
    }

    public function getFooterList(){
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $list = Db::name('nav')->where('web_type','=',2)->order('sort asc')->select();
        $data = [];
        foreach ($list as $k=>$item){
            $data[$k]['id'] = $item['id'];
            $data[$k]['nav_name'] = lang($item['nav_name']);
            $data[$k]['nav_type'] = $item['type'];
            $data[$k]['sort'] = $item['sort'];
            $data[$k]['list'] = Db::name('nav_menu')->where(['nav_id'=>$item['id']])->select();
            foreach ($data[$k]['list'] as $key=>$val){
                if($val['menu_name'])
                    $data[$k]['list'][$key]['menu_name'] = lang($val['menu_name']);
            }
        }
        datamsg(200, '操作成功', $data);
    }

    public function getArticleData(){
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) { // 400返回错误描述
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        }
        $id = input('post.id');
        $type = input('post.type');
        if(!$id || !$type){
            datamsg(400, '参数错误');
        }
        $data = [];
        $langId = Db::name('lang')->where('lang_code',$this->langCode)->value('id');
        if($type==1){
            $data['content'] = Db::name('policy')->where('type',$id)->where('lang_id',$langId)->value('content');
        }elseif ($type==2){
            $data['content'] = Db::name('news_lang')->where('news_id',$id)->where('lang_id',$langId)->value('ar_content');
        }
        datamsg(200, '操作成功', $data);
    }

    public function getLatestLanguage()
    {
        $lang     = input('lang');
        $version  = input('version');
        $filePath = APP_PATH . "lang/bbcb/$lang.json";
        // 检查文件是否存在
        if (!file_exists($filePath)) {
            api_throw('Language file not found');
        }
        $fileContent = file_get_contents($filePath);
        $langData    = json_decode($fileContent, true);
        if ($version == $langData['version']) {
            api_return();
        }
        api_return($langData);
    }
}