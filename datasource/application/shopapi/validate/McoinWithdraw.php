<?php
declare(strict_types=1);

namespace app\shopapi\validate;

use think\Validate;

class McoinWithdraw extends Validate
{
    protected $rule = [
        'amount' => 'require|number|gt:0'
    ];

    protected $message = [
        'amount.require' => 'Mcoin数量不能为空',
        'amount.number'  => 'Mcoin数量必须为数字',
        'amount.gt'      => 'Mcoin数量必须大于0'
    ];
}