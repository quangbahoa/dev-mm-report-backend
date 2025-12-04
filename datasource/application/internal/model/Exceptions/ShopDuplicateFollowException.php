<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class ShopDuplicateFollowException extends \Exception
{
    public function __construct()
    {
        parent::__construct('already following this shop');
    }
}