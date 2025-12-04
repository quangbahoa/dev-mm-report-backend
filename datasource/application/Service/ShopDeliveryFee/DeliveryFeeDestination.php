<?php
declare(strict_types=1);

namespace app\Service\ShopDeliveryFee;

final class DeliveryFeeDestination
{
    private int $countryID;
    private int $provinceID;

    public function __construct(int $countryID, int $provinceID)
    {
        $this->countryID = $countryID;
        $this->provinceID = $provinceID;
    }

    public function countryID(): int
    {
        return $this->countryID;
    }

    public function provinceID(): int
    {
        return $this->provinceID;
    }
}