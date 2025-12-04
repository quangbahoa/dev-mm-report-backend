<?php

namespace app\admin\controller;

use think\Db;

class Word extends Common
{

    public function lst()
    {
        $list = Db::name('word')
            ->order('id desc')
            ->paginate(25);

        $count = Db::name('word')->count();
        $page = $list->render();
        if(input('page')){
            $pnum = input('page');
        }else{
            $pnum = 1;
        }
        $this->assign(array(
            'list'=>$list,
            'count'=>$count,
            'page'=>$page,
            'pnum'=>$pnum,
        ));

        return $this->fetch();
    }

    public function update()
    {
        $value = input('post.words');
//        $data['value'] = str_replace("\r\n", ",", $value);
        Db::name('admin_config')->where('key', 'banned_words')->update(['value' => $value]);
        return json(['status' => 1, 'mess' => '操作成功']);
    }

    public function store()
    {
        $value = input('post.content');
        $array = explode("\n", $value);
        foreach ($array as $item){
            if ($item != ''){
                Db::name('word')->insert([
                    'name' => $item
                ]);
            }
        }
        return json(['status' => 1, 'mess' => '操作成功']);
    }

    public function delete()
    {
        $id = input('post.id');
        Db::name('word')->where('id', $id)->delete();
        return json(['status' => 1, 'mess' => '删除成功']);
    }
}