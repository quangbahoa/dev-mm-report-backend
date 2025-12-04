<?php
declare(strict_types=1);

namespace app\Service\Exceptions;

final class SmsIntervalSendLimitExceededException extends \Exception
{
    private int $intervalSeconds;

    public function __construct(int $intervalSeconds, $message = 'failed to send, the sending interval has not been reached')
    {
        parent::__construct($message);

        $this->intervalSeconds = $intervalSeconds;
    }

    public function intervalSeconds(): int
    {
        return $this->intervalSeconds;
    }
}