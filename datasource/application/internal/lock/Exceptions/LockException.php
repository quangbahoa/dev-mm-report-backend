<?php
declare(strict_types=1);

namespace app\internal\lock\Exceptions;

final class LockException extends \Exception
{
    public function __construct(string $key)
    {
        parent::__construct("lock key [{$key}] failed");
    }
}
