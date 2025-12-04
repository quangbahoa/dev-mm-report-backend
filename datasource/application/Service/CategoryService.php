<?php

namespace app\Service;


use think\Db;

class CategoryService
{

    private  $cateArr=[];
    private  $cateIdArr=[];

    //获取一级数据
    public function levelOneData($all_cate)
    {
        $arr = [];
        foreach ($all_cate as $item) {
            if ($item['level'] == 1) {
                $arr[] = $item;
            }
        }
        return $arr;
    }

    //过滤一级数据
    public function filterLevelOneData($all_cate, $cid)
    {
        $arr = [];
        foreach ($all_cate as $item) {
            if (in_array($item['id'], $cid) && $item['level'] == 1) {
                $arr[] = $item;
            }
        }
        return $arr;
    }

    //获取二级数据
    public function levelTwoData($all_cate)
    {
        $arr = [];
        foreach ($all_cate as $item) {
            if ($item['level'] == 2) {
                $arr[] = $item;
            }
        }
        return $arr;
    }

    //过滤数据
    public function filterById($all_cate, $cid)
    {
        $arr = [];
        foreach ($all_cate as $item) {
            if (in_array($item['id'], $cid)) {
                $arr[] = $item;
            }
        }
        return $arr;
    }

    public  function getIds($all_cate)
    {
        $arr = array();
        foreach ($all_cate as $v) {
            $arr[] = $v['id'];
            $arr = array_merge($arr, get_all_child($all_cate, $v['id']));
        }
        return $arr;
    }


    /**
     * 自动填充数据
     * 如果bbcb增加新分类不会自动同步到这个店铺，解决这个问题
     */
    public function autoExtendData($all_cate, $cid)
    {
        $filterLevelOneData = $this->filterLevelOneData($all_cate, $cid);
        $arr = [];
        foreach ($filterLevelOneData as $item) {
            $get_all_child = get_all_child($all_cate, $item['id']);
            $arr = array_merge($arr, $get_all_child);
        }
        $cid = array_merge($cid, $arr);
        return $cid;
    }

    public function getInAtLang($catearr, $lang_id)
    {
        $cateres = Db::name('category')->where('id', 'in',
            $catearr)->field('id,cate_name,tjgd,pid')->order('sort asc')->select();
        foreach ($cateres as $k => $catere) {
            if ($lang_id > 0) {
                $cateres[$k]['cate_name'] = Db::name('category_lang')->where([
                    'cate_id' => $catere['id'], 'lang_id' => $lang_id,
                ])->value('cate_name');
            }
        }
        return $cateres;
    }

    //获取店铺分类
    public function shopCate($shopId,$lang_id){
        $cateidres   = Db::name('manage_cate')->where('shop_id', $shopId)->where('checked',
            1)->field('cate_id')->select();
        $categoryres = Db::name('category')->field('id,cate_name,pid')->where(['is_show'=>1])->order('sort asc')->select();
        $catearr     = [];
        $fenlei      = [];
        foreach ($cateidres as $val2) {
            $fenlei   = get_all_child($categoryres, $val2['cate_id']);
            $fenlei[] = $val2['cate_id'];
            $catearr  = array_merge($catearr, $fenlei);
        }
        $catearr = array_unique($catearr);
        $catearr = implode(',', $catearr);
        $cateres = $this->getInAtLang($catearr, $lang_id);
        return recursive($cateres);
    }

    public function pathShow($cateId, $lang_id, $spread = "->")
    {
        $category = Db::name('category')->where('id', $cateId)->find();

        if ($category == null) {
            return '';
        }
        $this->parentRow($cateId, $lang_id);
        $data = $this->getCateArr();
        $this->cateArr = [];
        sort($data);

        $cateNameArr = array_column($data, 'cate_name');
        return implode($spread, $cateNameArr);
    }

    public function parentRow($cateId, $lang_id)
    {
        $category = Db::name('category')->where('id', $cateId)->find();
        if ($lang_id > 0) {
            $category['cate_name'] = Db::name('category_lang')->where([
                'cate_id' => $category['id'], 'lang_id' => $lang_id,
            ])->value('cate_name');
        }
        $this->cateArr[$category['level']] = $category;
        if ($category['pid'] > 0) {
           $this->parentRow($category['pid'], $lang_id);
        }
    }

    private function getCateArr(){
         return $this->cateArr;
    }

    //获取父级分类
    public function catIdParentRow($cateId)
    {
        $category = Db::name('category')->where('id', $cateId)->find();
        $this->cateIdArr[$category['level']] = $category[$cateId];
        if ($category['pid'] > 0) {
            $this->parentRow($category['pid']);
        }
    }

    public function all($lang_id)
    {
        $cateres = Db::name('category')->field('id,cate_name,tjgd,pid')->order('sort asc')->select();
        foreach ($cateres as $k => $catere) {
            if ($lang_id > 0) {
                $cateres[$k]['cate_name'] = Db::name('category_lang')->where([
                    'cate_id' => $catere['id'], 'lang_id' => $lang_id,
                ])->value('cate_name');
            }
        }
        return $cateres;
    }
}


