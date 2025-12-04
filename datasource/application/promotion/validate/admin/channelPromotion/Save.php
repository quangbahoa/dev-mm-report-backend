<?php
declare(strict_types=1);

namespace app\promotion\validate\admin\channelPromotion;

use think\Validate;

class Save extends Validate
{
    protected $rule = [
        'promotion_key' => 'require|max:32|alphaDash',
        'channel_name'  => 'require|max:32',
    ];

    protected $message = [
        'promotion_key.require' => '推广Key不能为空',
        'channel_name.require'  => '渠道名称不能为空',
    ];
}