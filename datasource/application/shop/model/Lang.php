<?php
declare(strict_types=1);

namespace app\shop\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;

final class Lang extends \app\internal\model\Lang
{
    /**
     * 获取 $langCodes 语言列表
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function fetchListByLangCodes(string ...$langCodes): array
    {
        return (new self)
            ->where('lang_code', 'in', $langCodes)
            ->select();
    }
}