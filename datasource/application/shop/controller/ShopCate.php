<?php

namespace app\shop\controller;

use app\shop\model\ShopCate as ShopCateMx;
use think\Db;

class ShopCate extends Common
{
    //栏目列表
    public function lst()
    {
        $shop_id = session('shopsh_id');

        $list = Db::name('shop_cate')
            ->field('id,cate_name,pid,sort,is_show')
            ->where('shop_id', $shop_id)
            ->order('sort asc')
            ->select();

        $this->assign('list', recursive($list));
        return $this->fetch();
    }

    //修改状态
    public function gaibian()
    {
        $shop_id = session('shopsh_id');

        $id    = input('post.id/d');
        $name  = input('post.name/s');
        $value = input('post.value');

        $cate = Db::name('shop_cate')
            ->where('shop_id', $shop_id)
            ->where('id', $id)->field('id')
            ->find();

        if ($cate === null) {
            return 0;
        }
        $count = Db::name('shop_cate')->where('id', $id)->where('shop_id', $shop_id)->update([$name => $value]);
        return $count > 0 ? 1 : 0;
    }

    //添加分类
    public function add()
    {
        if (request()->isAjax()) {
            $shop_id = session('shopsh_id');

            $data = input('post.');

            $data['shop_id'] = $shop_id;

            $result = $this->validate($data, 'ShopCate');
            if (true !== $result) {
                return json(['status' => 0, 'mess' => $result]);
            }

//            if (!empty($data['pic_id'])) {
//                $data['cate_pic'] = $data['pic_id'];
//            }

            if (Db::name('shop_cate')->where('shop_id', $shop_id)->where('cate_name', $data['cate_name'])->count() > 0) {
                return json(['status' => 0, 'mess' => lang('分类已经存在')]);
            }

            if(strlen($data['cate_name'])>50){
                return json(['status' => 0, 'mess' => lang('分类标题最多50个字符')]);
            }
            if(strlen($data['cate_desc'])>500){
                return json(['status' => 0, 'mess' => lang('分类描述最多500个字符')]);
            }

            if ((int)$data['pid'] !== 0) {
                $parent_cate = Db::name('shop_cate')
                    ->where('shop_id', $shop_id)
                    ->where('id', $data['pid'])
                    ->find();
                if ($parent_cate == null) {
                    return json(['status' => 0, 'mess' => lang('上级分类不存在')]);
                }
                if ($parent_cate['pid'] !== 0) {
                    return json(['status' => 0, 'mess' => lang('上级分类错误')]);
                }
            }

            $cate = new \app\shop\model\ShopCate($data);
            return $cate->allowField(true)->save()
                ? json(['status' => 1, 'mess' => lang('增加成功')])
                : json(['status' => 0, 'mess' => lang('增加失败')]);
        }

        $shop_id = session('shopsh_id');

        $cateres = Db::name('shop_cate')
            ->field('id,cate_name,pid')
            ->where('shop_id', $shop_id)
            ->where('pid', 0)
            ->order('sort asc')
            ->select();

        $this->assign('cateres', $cateres);
        return $this->fetch();
    }

    /*
     * 编辑分类
     */
    public function edit()
    {
        if (request()->isAjax()) {
            $shop_id = session('shopsh_id');

            $id   = input('id/d');
            $data = input('post.');

            $cate = Db::name('shop_cate')->where('shop_id', $shop_id)->where('id', $id)->find();
            if ($cate === null) {
                return json(['status' => 0, 'mess' => lang('找不到相关信息')]);
            }

            $data['shop_id'] = $shop_id;
            $result          = $this->validate($data, 'ShopCate');
            if ($result !== true) {
                return json(['status' => 0, 'mess' => $result]);
            }

            if(strlen($data['cate_name'])>50){
                return json(['status' => 0, 'mess' => lang('分类标题最多50个字符')]);
            }
            if(strlen($data['cate_desc'])>500){
                return json(['status' => 0, 'mess' => lang('分类描述最多500个字符')]);
            }

            if (Db::name('shop_cate')->where('shop_id', $shop_id)->where('cate_name', $data['cate_name'])->where('id', '<>', $data['id'])->count() > 0) {
                return json(['status' => 0, 'mess' => lang('分类已经存在')]);
            }

            if ((int)$data['pid'] === $cate['id']) {
                return json(['status' => 0, 'mess' => lang('上级分类不能是自己')]);
            }

            if ((int)$data['pid'] !== 0) {
                $parent_cate = Db::name('shop_cate')
                    ->where('shop_id', $shop_id)
                    ->where('id', $data['pid'])
                    ->find();
                if ($parent_cate == null) {
                    return json(['status' => 0, 'mess' => lang('上级分类不存在')]);
                }
                if ($parent_cate['pid'] !== 0) {
                    return json(['status' => 0, 'mess' => lang('上级分类错误')]);
                }

                // 判断是否有子分类
                if (Db::name('shop_cate')->where('shop_id', $shop_id)->where('pid', $id)->count() > 0) {
                    return json(['status' => 0, 'mess' => lang('请先删除子分类')]);
                }
            }

            $data['cate_pic'] = $data['pic_id'] ?: $cate['cate_pic'];

            $result = (new \app\shop\model\ShopCate())
                ->allowField(true)
                ->save($data, ['id' => $id]);
            return $result === false
                ? json(['status' => 0, 'mess' => lang('编辑失败')])
                : json(['status' => 1, 'mess' => lang('编辑成功')]);
        }

        $shop_id = session('shopsh_id');
        $id      = input('id/d');

        if ($id === null || $id === 0) {
            $this->error('缺少参数');
        }

        $cate = Db::name('shop_cate')->where('shop_id', $shop_id)->where('id', $id)->find();
        if ($cate === null) {
            $this->error('找不到相关信息');
        }
        $cates = Db::name('shop_cate')
            ->field('id,cate_name,pid')
            ->where('shop_id', $shop_id)
            ->where('pid', 0)
            ->where('id', '<>', $id)
            ->order('sort asc')
            ->select();

        $this->assign('cates', $cate);
        $this->assign('cateres', $cates);
        return $this->fetch();
    }

    // 处理删除分类
    public function delete()
    {
        $shop_id = session('shopsh_id');
        $id      = input('id');
        if (!empty($id)) {
            $cates = Db::name('shop_cate')->where('id', $id)->where('shop_id', $shop_id)->field('id')->find();
            if ($cates) {
                $child = Db::name('shop_cate')->where('pid', $id)->where('shop_id', $shop_id)->field('id')->find();
                if (!empty($child)) {
                    $value = array('status' => 0, 'mess' => '该分类下存在子分类，删除失败');
                } else {
                    $goods = Db::name('goods')->where('shcate_id', $id)->where('shop_id', $shop_id)->field('id')->find();
                    if (!empty($goods)) {
                        $value = array('status' => 0, 'mess' => '该分类存在商品，删除失败');
                    } else {
                        $cate_pic = Db::name('shop_cate')->where('id', $id)->value('cate_pic');
                        $count    = ShopCateMX::destroy($id);
                        if ($count > 0) {
                            if (!empty($cate_pic) && file_exists('./' . $cate_pic)) {
                                @unlink('./' . $cate_pic);
                            }
                            $value = array('status' => 1, 'mess' => '删除成功');
                        } else {
                            $value = array('status' => 0, 'mess' => '删除失败');
                        }
                    }
                }
            } else {
                $value = array('status' => 0, 'mess' => '找不到相关信息');
            }
        } else {
            $value = array('status' => 0, 'mess' => '未选中任何数据');
        }
        return json($value);
    }

    //处理排序
    public function order()
    {
        $shop_id = session('shopsh_id');
        $cate    = new ShopCateMx();
        $data    = input('post.');
        if (!empty($data['sort'])) {
            foreach ($data['sort'] as $key => $v) {
                $data2['sort'] = $v;
                $data2['id']   = $key;
                $cateinfos     = Db::name('shop_cate')->where('id', $data2['id'])->where('shop_id', $shop_id)->find();
                if ($cateinfos) {
                    $cate->save($data2, array('id' => $data2['id']));
                }
            }
            $value = array('status' => 1, 'mess' => '更新排序成功');
        } else {
            $value = array('status' => 0, 'mess' => '未修改任何排序');
        }
        return json($value);
    }
}