<?php
declare(strict_types=1);

namespace app\internal\model\Exceptions;

final class OrderNumberGenerationException extends \Exception
{
    public function __construct()
    {
        parent::__construct("order number generation failed");
    }
}
