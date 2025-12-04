<?php
declare(strict_types=1);

namespace app\Service\Exceptions;

final class BankCardNotExistsException extends \Exception
{
    private int $cardID;

    public function __construct(int $cardID)
    {
        parent::__construct("bank card [$cardID] does not exist");
        $this->cardID = $cardID;
    }

    public function cardID(): int
    {
        return $this->cardID;
    }
}