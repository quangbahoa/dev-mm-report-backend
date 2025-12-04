<?php

namespace app\api\controller;

use app\api\model\Config;
use think\Db;

class Category extends Common
{
    /**
     * 获取分类信息
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function index()
    {
        $tokenRes = $this->checkToken(0);
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data'], false);
        }

        $categoryData = (function(){
            $categories = \app\api\model\Category::fetchFirstChildren();
            $categories = load_relation($categories, [\app\api\model\Category::RELATION_CATEGORY_LANGS]);

            return array_map(fn(\app\api\model\Category $category) => [
                'id' => $category->id,
                'cate_name' => $category->getLangName($this->langID()),
            ], $categories);
        })();

        $recommendData = (function(){
            $recommend = \app\api\model\Category::fetchRecommends(9);
            $recommend = load_relation($recommend, [\app\api\model\Category::RELATION_CATEGORY_LANGS]);

            return array_map(fn(\app\api\model\Category $category) => [
                'id' => $category->id,
                'cate_name' => $category->getLangName($this->langID()),
                'cate_pic'  => url_format((string)$category->cate_pic, '', '?imageMogr2/thumbnail/80x'),
            ], $recommend);
        })();

        datamsg(200, '获取商品分类成功', [
            'cateres' => $categoryData,
            'recom_cate' => $recommendData,
        ], false);
    }

    /**
     * 通过顶级分类id获取子类
     * @param $cate_id,分类ID
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getchild()
    {
//	    $tokenRes = $this->checkToken(0);
//	    if($tokenRes['status'] == 400){
//		    datamsg(400, $tokenRes['mess'], $tokenRes['data']);
//	    }

        $webconfig = $this->webconfig;
        if (input('post.cate_id')) {
            $cate_id = input('post.cate_id');
            $categorys = Db::name('category')->where('id', $cate_id)->where('pid', 0)->where('is_show', 1)->field('id,cate_name,cate_pic')->find();
            $categorys['cate_name'] = $this->getCategoryLangName($categorys['id'], $this->langCode);
            if (!$categorys) {
                datamsg(400, '分类id参数错误', array('status' => 400));
            }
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
                $child_cate[] = $categorys;
            }
            datamsg(200, '获取子类成功', set_lang($child_cate));

        } elseif (input('post.cate_id') == 0) {
            $recom_cate = Db::name('category')->where('show_in_recommend', 1)->where('is_show', 1)->field('id,cate_name,cate_pic')->order('sort asc')->select();
            foreach ($recom_cate as $kr => $vr) {
                $recom_cate[$kr]['cate_pic'] = url_format($vr['cate_pic'], $webconfig['weburl'], '?imageMogr2/thumbnail/80x');
                $recom_cate[$kr]['cate_name'] = $this->getCategoryLangName($vr['id'], $this->langCode);
            }
            datamsg(200, '获取推荐分类信息成功', set_lang($recom_cate));
        } else {
            datamsg(400, '缺少分类id参数');
        }
    }
}
