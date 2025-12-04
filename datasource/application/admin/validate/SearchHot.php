<?php
declare(strict_types=1);

namespace app\admin\validate;

use think\Validate;

class SearchHot extends Validate
{
    protected $rule = [
        'id'          => ['require'],
        'keyword'     => ['require', 'length:1,255'],
        'keyword_en'     => ['require', 'length:1,255'],
        'keyword_vnm'     => ['require', 'length:1,255'],
        'sort'        => ['require', 'between:0,255'],
        'not_display' => ['require', 'in:0,1'],
    ];

    protected $message = [
        'id.require'          => 'ID必须填写',
        'keyword.require'     => '关键词必须填写',
        'keyword.length'      => '关键词长度为1-255个字符',
        'keyword_en.require'     => '关键词必须填写',
        'keyword_en.length'      => '关键词长度为1-255个字符',
        'keyword_vnm.require'     => '关键词必须填写',
        'keyword_vnm.length'      => '关键词长度为1-255个字符',
        'sort.number'         => '排序必须为数字',
        'sort.between'        => '排序必须为0-255之间的数字',
        'not_display.require' => '是否显示必须填写',
        'not_display.in'      => '是否显示必须为0或1',
    ];

    protected $scene = [
        'add'  => ['keyword', 'sort', 'not_display'],
        'edit' => ['id', 'keyword', 'sort', 'not_display'],
    ];
}