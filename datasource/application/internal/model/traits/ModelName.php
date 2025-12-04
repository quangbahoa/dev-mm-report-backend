<?php
declare(strict_types=1);

namespace app\internal\model\traits;

use think\Model;

/**
 * 获取模型名称
 * @phpstan-require-extends Model
 */
trait ModelName
{
    /**
     * 获取 模型名称
     *
     * @return string
     */
    public static function modelName(): string
    {
        static $name = null;
        if ($name === null) {
            $name = (new static())->name;
        }
        return $name;
    }
}
