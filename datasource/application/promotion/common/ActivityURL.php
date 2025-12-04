<?php
declare(strict_types=1);

namespace app\promotion\common;

final class ActivityURL
{
    const BASE_URL  = 'https://activity.muamau.life/marketing';
    const WHEEL_URL = self::BASE_URL . '/wheel/index.html';

    private function __construct()
    {
    }

    /**
     * @return self
     */
    public static function instance(): self
    {
        static $instance = null;
        if ($instance === null) {
            $instance = new self();
        }
        return $instance;
    }

    public function promoteURL(string $activityType, int $activityID, string $promotionKey): string
    {
        switch ($activityType) {
            case 'wheel':
                $baseURL = self::WHEEL_URL;
                break;
            default:
                $baseURL = self::BASE_URL . '/' . $activityType;
        }

        return "{$baseURL}?".http_build_query(['pkey' => $promotionKey, 'id' => $activityID]);
    }

    public function wheelURL(): string
    {
        return self::WHEEL_URL;
    }
}