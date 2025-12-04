<?php
declare(strict_types=1);

namespace app\admin\controller;

use think\Db;

class SearchHot extends Common
{
    public function lst()
    {
        $hots = Db::name('search_hot')
            ->order(['sort' => 'DESC', 'id' => 'DESC'])
            ->select();
        foreach ($hots as $key => $item) {
            $item['keyword_en'] = Db::name('search_hot_lang')->where('search_hot_id', $item['id'])->where('lang_id', 2)->value("keyword_name");
            $item['keyword_vnm'] = Db::name('search_hot_lang')->where('search_hot_id', $item['id'])->where('lang_id', 12)->value("keyword_name");
            $hots[$key]=$item;
        }

        return $this->fetch('', compact('hots'));
    }

    public function add()
    {
        if (request()->isAjax()) {
            $validate = validate('SearchHot')->scene('add');
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);

            if (Db::name('search_hot')->where('keyword', input('post.keyword'))->count() > 0) {
                return json(['status' => 0, 'mess' => '关键词已经存在']);
            }
            $keyword = input('post.keyword', '', 'trim');
            $keyword_en = input('post.keyword_en', '', 'trim');
            $keyword_vnm = input('post.keyword_vnm', '', 'trim');

            $id = Db::name('search_hot')->insertGetId([
                'keyword' => (string)$keyword,
                'sort' => (int)input('post.sort'),
                'not_display' => (int)input('post.not_display'),
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            Db::name('search_hot_lang')->insertGetId(['search_hot_id' => $id, 'lang_id' => 2, 'keyword_name' => $keyword_en]);
            Db::name('search_hot_lang')->insertGetId(['search_hot_id' => $id, 'lang_id' => 12, 'keyword_name' => $keyword_vnm]);
            return json(['status' => 1, 'mess' => '增加成功']);
        }
        return $this->fetch();
    }

    public function edit()
    {
        if (request()->isAjax()) {
            $validate = validate('SearchHot')->scene('edit');
            if (!$validate->check(input('post.'))) {
                return json(['status' => 0, 'mess' => $validate->getError()]);
            }
            unset($validate);
            if (Db::name('search_hot')->where('id', (int) input('id'))->count() === 0) {
                return json(['status' => 0, 'mess' => '数据不存在']);
            }

            if (
                Db::name('search_hot')
                    ->where('keyword', input('post.keyword'))
                    ->where('id', '<>', (int) input('id'))
                    ->count() > 0
            ) {
                return json(['status' => 0, 'mess' => '关键词已经存在']);
            }
            try {
                $keyword = input('post.keyword', '', 'trim');
                $keyword_en = input('post.keyword_en', '', 'trim');
                $keyword_vnm = input('post.keyword_vnm', '', 'trim');
                Db::name('search_hot')
                    ->where('id', (int) input('id'))
                    ->update([
                        'keyword'     => (string) $keyword,
                        'sort'        => (int) input('post.sort'),
                        'not_display' => (int) input('post.not_display'),
                        'updated_at'  => date('Y-m-d H:i:s'),
                    ]);

                $has8 = Db::name('search_hot_lang')
                    ->where(['search_hot_id' => (int)input('id'), 'lang_id' => 2])->find();
                if ($has8 == null) {
                    Db::name('search_hot_lang')->insertGetId(['search_hot_id' => (int)input('id'), 'lang_id' => 2, 'keyword_name' => $keyword_en]);
                } else {
                    Db::name('search_hot_lang')
                        ->where(['search_hot_id' => (int)input('id'), 'lang_id' => 2])
                        ->update(['keyword_name' => $keyword_en]);
                }
                $has2 = Db::name('search_hot_lang')
                    ->where(['search_hot_id' => (int)input('id'), 'lang_id' => 12])->find();
                if ($has2 == null) {
                    Db::name('search_hot_lang')
                        ->where(['search_hot_id' => (int)input('id'), 'lang_id' => 12])
                        ->update(['keyword_name' => $keyword_vnm]);
                } else {
                    Db::name('search_hot_lang')
                        ->where(['search_hot_id' => (int)input('id'), 'lang_id' => 12])
                        ->update(['keyword_name' => $keyword_vnm]);
                }
                
                return json(['status' => 1, 'mess' => '编辑成功']);
            } catch (\Exception $e) {
                return json(['status' => 0, 'mess' => '编辑失败']);
            }
        }
        $hot = Db::name('search_hot')->find(input('id'));
        $hot['keyword_en'] = Db::name('search_hot_lang')->where('search_hot_id', $hot['id'])->where('lang_id', 2)->value("keyword_name");
        $hot['keyword_vnm'] = Db::name('search_hot_lang')->where('search_hot_id', $hot['id'])->where('lang_id', 12)->value("keyword_name");

        return $this->fetch('search_hot/edit', compact('hot'));
    }

    public function delete()
    {
        if ((int) input('id') === 0) {
            return json(['status' => 0, 'mess' => '请选择删除项']);
        }

        try {
            Db::name('search_hot')->delete((int) input('id'));
            Db::name('search_hot_lang')
                ->where(['search_hot_id' => (int) input('id')])->delete();
            return json(['status' => 1, 'mess' => '删除成功']);
        } catch (\Exception $e) {
            return json(['status' => 0, 'mess' => '删除失败']);
        }
    }

    public function checkKeyword()
    {
        return Db::name('search_hot')
            ->where('keyword', (string) input('post.keyword'))
            ->count() > 0
            ? '关键词已经存在'
            : true;
    }

    public function sort()
    {
        $input = input('post.');
        if (isset($input['sort']) && is_array($input['sort'])) {
            Db::startTrans();
            try {
                foreach ($input['sort'] as $k => $v) {
                    if (is_numeric($v)) {
                        Db::name('search_hot')
                            ->where('id', (int) $k)
                            ->update(['sort' => (int) $v]);
                    }
                }
                Db::commit();

                return json(['status' => 1, 'mess' => '更新排序成功']);
            } catch (\Exception $e) {
                Db::rollback();

                return json(['status' => 0, 'mess' => '更新排序失败']);
            }
        }

        return json(['status' => 0, 'mess' => '未修改任何排序']);
    }

    //修改状态
    public function gaibian()
    {
        if (input('post.id') !== null && input('post.name') === 'display' && in_array(input('post.value'), [0, 1])) {
            try {
                Db::name('search_hot')
                    ->where('id', (int) input('post.id'))
                    ->update([
                        'not_display' => (int) input('post.value') === 0 ? 1 : 0,
                    ]);

                return 1;
            } catch (\Exception $e) {
                return 0;
            }
        }
        return 0;
    }
}