<?php
declare(strict_types=1);

namespace app\promotion\model;

/**
 * @property int $id
 * @property string $promotion_key
 * @property string $activity_type
 * @property int $activity_id
 * @property string $token
 * @property array $payload
 *
 */
final class Session extends \think\Model
{
    // 设置当前模型对应的完整数据表名称
    protected $table = 'sp_promotion_sessions';

    // 是否需要自动写入时间戳 如果设置为字符串 则表示时间字段的类型
    protected $autoWriteTimestamp = 'datetime';
    // 定义时间戳字段名
    protected $createTime = 'created_at';
    protected $updateTime = 'updated_at';

    // 字段类型或者格式转换
    protected $type = [
        'id'          => 'integer',
        'channel'     => 'string',
        'activity_id' => 'integer',
        'token'       => 'string',
        'payload'     => 'serialize',
    ];

    protected $insert = ['token'];

    public static function getByToken(string $token): ?self
    {
        return self::get(['token' => $token]);
    }

    public static function getByActivityToken(string $activityType, string $token): ?self
    {
        return self::get(function ($query) use ($activityType, $token) {
            $query->where('activity_type', $activityType)
                ->where('token', $token);
        });
    }

    private static function createToken(?int $activityId)
    {
        $query = (new self())->getQuery();

        if ($activityId !== null) {
            $query = $query->where('activity_id', $activityId);
        }

        for ($i = 0; $i < 10; $i++) {
            $token = hash('sha256', uniqid('', true));

            if ($query->where('token', $token)->count() === 0) {
                return $token;
            }
        }

        throw new \RuntimeException('create token failed');
    }

    protected function setTokenAttr(): string
    {
        return self::createToken($this->activity_id);
    }

    public function setPayloadData(string $key, $value)
    {
        $this->setAttr(
            'payload',
            array_merge($this->payload ?: [], [$key => $value])
        );
    }

    public function getPayloadData(string $key)
    {
        return $this->getAttr('payload')[$key] ?? null;
    }
}