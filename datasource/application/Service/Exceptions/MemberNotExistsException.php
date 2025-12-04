<?php
declare(strict_types=1);

namespace app\Service\Exceptions;

use InvalidArgumentException;

final class MemberNotExistsException extends \Exception
{
    private int $userID;

    public function __construct(int $userID)
    {
        parent::__construct("Member [$userID] does not exist");
        $this->userID = $userID;
    }

    public function userID(): int
    {
        return $this->userID;
    }
}