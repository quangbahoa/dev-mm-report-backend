<?php
declare(strict_types=1);

namespace app\internal\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 系统协议政策 基础模型
 * @property-read int $id 协议id
 * @property int $type 协议类型 1:用户服务协议;2:隐私政策;3:支付账户服务协议;4:支付账户隐私政策;5:商家入驻协议;6:跨境电商隐私保护条款;7:备案条款;
 * @property int $lang_id 语言id
 * @property string $content 协议内容
 */
class Policy extends Model
{
    const TYPE_USER_SERVICE        = 1; // 用户服务协议
    const TYPE_PRIVACY             = 2; // 隐私政策
    const TYPE_PAY_ACCOUNT_SERVICE = 3; // 支付账户服务协议
    const TYPE_PAY_ACCOUNT_PRIVACY = 4; // 支付账户隐私政策
    const TYPE_SHOP_ENTER          = 5; // 商家入驻协议
    const TYPE_ECOMMERCE_PRIVACY   = 6; // 跨境电商隐私保护条款
    const TYPE_RECORD              = 7; // 备案条款

    // 只读字段
    protected $readonly = ['id'];

    // 字段类型或者格式转换
    protected $type = [
        'id'      => 'integer',
        'type'    => 'integer',
        'lang_id' => 'integer',
        'content' => 'string',
    ];

    /**
     * @throws DbException
     * @throws ModelNotFoundException
     * @throws DataNotFoundException
     */
    public static function fetchTypeByLangId(int $type, int $langId): ?self
    {
        return (new Policy)->where('type', $type)
            ->where('lang_id', $langId)
            ->find();
    }
}