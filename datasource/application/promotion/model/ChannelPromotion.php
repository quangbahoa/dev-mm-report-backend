<?php
declare(strict_types=1);

namespace app\promotion\model;

use app\promotion\common\ActivityURL;
use think\Model;

/**
 * @property int $id
 * @property string $promotion_key
 * @property string $channel_name
 * @property string $activity_type
 * @property int $activity_id
 */
final class ChannelPromotion extends Model
{
    const ACTIVITY_TYPE_WHEEL = 'wheel';
    const ACTIVITY_TYPE_GOODS_WHEEL = 'goods_wheel';
    // 设置当前模型对应的完整数据表名称
    protected $table = 'sp_promotion_channel_promotions';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';
    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';

    public static function activityPromotionExists(string $activityType, int $activityID, string $promotionKey)
    {
        return self::where('activity_type', $activityType)
                ->where('activity_id', $activityID)
                ->where('promotion_key', $promotionKey)
                ->find() !== null;
    }

    protected function getUrlAttr(): string
    {
        return ActivityURL::instance()->promoteURL($this->activity_type, $this->activity_id, $this->promotion_key);
    }
}