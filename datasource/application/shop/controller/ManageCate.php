<?php
namespace app\shop\controller;
use app\shop\controller\Common;
use think\Db;
use think\Lang;

class ManageCate extends Common
{

    public function lst()
    {
        $shop_id = session('shopsh_id');
        // $lang_id = 12;
        // if(input('get.lang')=='english')
        //     $lang_id = 2;
        $lang_id = Lang::range() == 'en-us' ? 2 : 12;

        $list = Db::name('manage_cate')->alias('a')
            ->field('a.*,c.cate_name')
            ->join('sp_category b', 'a.cate_id = b.id', 'LEFT')
            ->join('sp_category_lang c', 'c.cate_id = b.id and c.lang_id=' . $lang_id, 'LEFT')
            ->where('a.shop_id', $shop_id)
            ->order('a.apply_time desc')
            ->select();
        $list = array_map(function ($item) {
            $item['cate_name'] = getCateLangName($item['cate_id'], lang::range());
            return $item;
        }, $list);
        $this->assign('list', $list);// 赋值数据集
        return $this->fetch();
    }

    public function add()
    {
        if (request()->isPost()) {
            $data            = input('post.');
            $data['shop_id'] = session('shopsh_id');
            $result          = $this->validate($data, 'ManageCate');

            if ($result !== true) {
                return json(['status' => 0, 'mess' => $result]);
            }

            $categorys = Db::name('category')
                ->where('id', (int)$data['cate_id'])
                ->where('is_show', 1)
                ->find();

            if ($categorys === null) {
                return json(['status' => 0, 'mess' => '分类参数错误']);
            }

            $cate = Db::name('manage_cate')
                ->where('cate_id', (int)$data['cate_id'])
                ->where('shop_id', (int)$data['shop_id'])
                ->where('checked', 1)
                ->find();

            if ($cate !== null) {
                return json(['status' => 0, 'mess' => '已拥有该经营类目，新增失败']);
            }

            $lastId = Db::name('manage_cate')->insert([
                'shop_id'    => $data['shop_id'],
                'cate_id'    => $data['cate_id'],
                'checked'    => 0,
                'apply_time' => time(),
            ]);
            if ($lastId) {
                return json(['status' => 1, 'mess' => '新增成功']);
            } else {
                return json(['status' => 0, 'mess' => '新增失败']);
            }
        } else {
            $shop_id   = session('shopsh_id');
            $manageres = Db::name('manage_cate')
                ->where('shop_id', $shop_id)
                ->where('checked', 1)
                ->field('cate_id')
                ->select();
            $cateidres = array();
            foreach ($manageres as $v) {
                $cateidres[] = $v['cate_id'];
            }
            $cateidres = implode(',', $cateidres);

            // $lang_id   = 12;
            // if (input('get.lang') == 'english') {
            //     $lang_id = 2;
            // }


            $lang_id = $this->getLangId();
            if ($lang_id > 0) {
                $cateres = Db::name('category')->alias('a')
                    ->join('sp_category_lang c', 'c.cate_id = a.id and c.lang_id=' . $lang_id, 'LEFT')
                    ->where('a.id', 'not in', $cateidres)
                    ->where('a.pid', 0)
                    ->where('a.is_show', 1)
                    ->field('a.id,c.cate_name')
                    ->order('a.sort asc')
                    ->select();
            } else {
                $cateres = Db::name('category')->alias('a')
                    ->join('sp_category_lang c', 'c.cate_id = a.id and c.lang_id=' . $lang_id, 'LEFT')
                    ->where('a.id', 'not in', $cateidres)
                    ->where('a.pid', 0)
                    ->where('a.is_show', 1)
                    ->field('a.id,a.cate_name')
                    ->order('a.sort asc')
                    ->select();
            }
            $this->assign('cateres', $cateres);

            return $this->fetch();
        }
    }


    public function delete(){
        $id = input('id');
        $shop_id = session('shopsh_id');
        if(!empty($id) && !is_array($id)){
            $manages = Db::name('manage_cate')->where('id',$id)->where('shop_id',$shop_id)->find();
            if($manages){
                $goods = Db::name('goods')->where('cate_id',$manages['cate_id'])->where('shop_id',$shop_id)->where('is_recycle',0)->field('id')->find();
                if(!$goods){
                    $count = Db::name('manage_cate')->delete($id);
                    if($count > 0){
                        $value = array('status'=>1,'mess'=>'删除成功');
                    }else{
                        $value = array('status'=>0,'mess'=>'编辑失败');
                    }
                }else{
                    $value = array('status'=>0,'mess'=>'该经营类目下存在商品，删除失败');
                }
            }else{
                $value = array('status'=>0,'mess'=>'找不到相关信息');
            }
        }else{
            $value = array('status'=>0,'mess'=>'请选择删除项');
        }
        return json($value);
    }

}
