<?php

namespace app\Service\Notification;

use think\Db;

class NotificationService
{
    // 配置信息
    private static $fcmConfig         = [

    ];
    private static $apncAuthKeyConfig = [

    ];

    private static $fcmConfigSeller         = [

    ];
    private static $apncAuthKeyConfigSeller = [

    ];

    // FCM 实例缓存
    private static $fcmInstance = null;

    /**
     * 发送 App 推送通知
     *
     * @param string $token 目标设备的 FCM 令牌
     * @param string $title 通知标题
     * @param string $body 通知内容
     * @param array $data 附加数据（可选），自定义参数
     * @return bool|array
     */
    public static function sendAppNotification($device, $token, $title, $body, $data = [], $config = [])
    {
        if ($config == []) {
            $fcmConfig  = self::$fcmConfig;
            $apncConfig = self::$apncAuthKeyConfig;
        }else{
            $fcmConfig  = $config['fcm'];
            $apncConfig = $config['apns'];
        }


        if ($device === 'ios') {
            $apns = new APNsService(
                $apncConfig['key_path'],
                $apncConfig['team_id'],
                $apncConfig['key_id'],
                $apncConfig['bundle_id']
            );
            return $apns->sendApnsPushWithJWT($token, $title, $body, $data);
        } else if ($device === 'android') {
            $fcm = new FcmService($fcmConfig['service_account_path'], $fcmConfig['project_id']);
            return $fcm->send($token, $title, $body, $data);
        }
        return false;
    }

    public static function sendAppNotificationByUserId($params, $data = [])
    {
        $user_id = $params['user_id'];
        $title   = $params['title'];
        $body    = $params['body'];
        $token   = Db::name('fcm_token')->where('user_id', $user_id)->find();
        if ($token == null || $token['device'] == '') {
            return false;
        }
        return self::sendAppNotification($token['device'], $token['token'], $title, $body, $data);
    }

    public static function sendAppNotificationToSellerByUserId($params, $data = [])
    {
        $user_id = $params['user_id'];
        $title   = $params['title'];
        $body    = $params['body'];
        $token   = Db::name('fcm_token')->where('user_id', $user_id)->find();
        if ($token == null || $token['device'] == '') {
            return false;
        }
        return self::sendAppNotification($token['device'], $token['token'], $title, $body, $data, [
            'fcm' => self::$fcmConfigSeller,
            'apns' => self::$apncAuthKeyConfigSeller,
        ]);
    }
}