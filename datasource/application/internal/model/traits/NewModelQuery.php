<?php
declare(strict_types=1);

namespace app\internal\model\traits;

use think\db\Query;

/**
 * new 模型查询
 * @phpstan-require-extends Model
 */
trait NewModelQuery
{
    /**
     * 创建新的查询对象
     *
     * @return Query|static
     */
    public static function newModelQuery(): Query
    {
        return (new static())->db();
    }
}