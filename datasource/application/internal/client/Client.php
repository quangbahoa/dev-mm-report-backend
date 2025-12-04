<?php
declare(strict_types=1);

namespace app\internal\client;

class Client
{
    const DEVICE_PC_WEB      = 'pc-web';
    const DEVICE_MOBILE_WEB  = 'mobile-web';
    const DEVICE_IOS_APP     = 'ios-app';
    const DEVICE_ANDROID_APP = 'android-app';

    private string $device;
    private string $version;
    private string $os;

    /**
     * @param string $device
     * @param string $version
     * @param string $os
     */
    public function __construct(string $device, string $version, string $os)
    {

        $this->device  = $device;
        $this->version = $version;
        $this->os      = $os;
    }

    /**
     * @return string
     */
    public function device(): string
    {
        return $this->device;
    }

    /**
     * 判断是否移动端
     *
     * @return bool
     */
    public function isMobile(): bool
    {
        return in_array($this->device, [self::DEVICE_MOBILE_WEB, self::DEVICE_IOS_APP, self::DEVICE_ANDROID_APP]);
    }

    /**
     * @return string
     */
    public function version(): string
    {
        return $this->version;
    }

    /**
     * @return string
     */
    public function os(): string
    {
        return $this->os;
    }
}
