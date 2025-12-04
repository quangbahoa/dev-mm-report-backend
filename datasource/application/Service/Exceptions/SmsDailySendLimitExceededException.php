<?php
declare(strict_types=1);

namespace app\Service\Exceptions;

final class SmsDailySendLimitExceededException extends \Exception
{
    private int $maxTimes;

    public function __construct(int $maxTimes, $message = "Failed to send, the daily sending limit has been reached")
    {
        parent::__construct($message);
        $this->maxTimes = $maxTimes;
    }

    /**
     * @return int
     */
    public function maxTimes(): int
    {
        return $this->maxTimes;
    }
}