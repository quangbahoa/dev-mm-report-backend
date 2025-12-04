<?php
declare(strict_types=1);

namespace app\promotion\model;

use think\Model;

/**
 * @property int $id
 * @property int $shop_id
 * @property int $man_price
 * @property int $dec_price
 */
final class Coupon extends Model
{
    /**
     * @var array|bool|float|int|mixed|object|\stdClass|null
     */
    protected $table = 'sp_coupon';

    // 定义全局的查询范围
    // protected function base($query)
    // {
    //     $query->where('onsale', 1)
    //         ->where('checked', 1)
    //         ->where('is_recycle', 0)
    //         ->where('start_time', '<=', time())
    //         ->where('end_time', '>=', time())
    //         ->where('num', '>', 0)
    //         ->order('id', 'desc');
    // }

    protected function scopeValid($query)
    {
        $query->where('onsale', 1)
            ->where('checked', 1)
            ->where('is_recycle', 0)
            ->where('start_time', '<=', time())
            ->where('end_time', '>=', time() - 86400)
            ->where('num', '>', 0);
    }

    public function valid(): bool
    {
        if ((int)$this->checked !== 1) {
            return false;
        }

        if ((int)$this->onsale !== 1) {
            return false;
        }

        if ((int)$this->is_recycle !== 0) {
            return false;
        }


        if ((int)$this->start_time > time()) {
            return false;
        }

        if ((int)$this->end_time < time() - 86400) {
            return false;
        }

        if ((int)$this->num <= 0) {
            return false;
        }
        return true;
    }
}