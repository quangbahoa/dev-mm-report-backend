<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 语言 基础模型
 *
 * @property-read int $id ID
 * @property-read int $cid 国家ID
 * @property-read string $lang_name 语言名称
 * @property-read string $lang_code 后端语言代码
 * @property-read string $lang_code_front 前端语言代码
 * @property-read int $is_default 是否默认语言 0-否 1-是
 * @property-read string $remark 备注
 */
class Lang extends Model
{
    const LANG_CODE_EN = 'en-us';
    const LANG_CODE_VI = 'vnm';

    const IS_DEFAULT_FALSE = 0;
    const IS_DEFAULT_TRUE  = 1;

    // 只读字段
    protected $readonly = ['id'];

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'timestamp';
    // 创建时间字段
    protected $createTime = 'create_time';

    // 字段类型或者格式转换
    protected $type = [
        'id'              => 'integer',  // ID
        'cid'             => 'integer',  // 国家ID
        'lang_name'       => 'string',   // 语言名称
        'lang_code'       => 'string',   // 后端语言代码
        'lang_code_front' => 'string',   // 前端语言代码
        'is_default'      => 'integer',  // 是否默认语言 0-否 1-是
        'remark'          => 'string',   // 备注
        'create_time'     => 'timestamp' // 创建时间
    ];

    /**
     * 根据语言代码获取语言信息
     *
     * @param string $langCode
     * @return self|null
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchByLangCode(string $langCode): ?self
    {
        return (new \app\api\model\Lang)->where('lang_code', $langCode)->find();
    }
}