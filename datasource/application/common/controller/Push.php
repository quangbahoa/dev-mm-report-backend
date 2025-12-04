<?php
namespace app\common\controller;

use GuzzleHttp\Client;
use think\Controller;
use think\Db;
use think\Exception;
use think\Log;

class Push extends controller{

    protected $appId    = 'iR9lQTRPGv5eo5Mz9ipWd4';
    protected $appKey = 'GqYXohLvNs9id2DUePZfcA';
    protected $appSecret = 't4fJ8z2O0b7mtBMmmL8VVA';
    protected $masterSecret  = 'KOKuFW2MfA9CdMabREVrA5';
    protected $base_url  = 'https://restapi.getui.com/v2/';

    public function getToken($type){
        $url = $this->base_url.$this->appId.'/auth';
        $push_token_data = Db::name('push_token')->where(['type'=>$type])->find();
        if($push_token_data && $push_token_data['expire_time']>time()){
            $token = $push_token_data['token'];
        }else{
            $data['appkey'] = $this->appKey;
            $time = microtime(true);
            $milliseconds = round($time * 1000);
            $data['timestamp'] = $milliseconds;
            $data['sign'] = hash('sha256',$this->appKey.$data['timestamp'].$this->masterSecret);
            $header['content-type'] = 'application/json;charset=utf-8';
            $auth_data = json_decode(https_request($url,json_encode($data),$header),true);
            if($auth_data['code']==0){
                Db::name('push_token')->insert([
                    'token' => $auth_data['data']['token'],
                    'expire_time' => bcdiv($auth_data['data']['expire_time'],1000),
                    'addtime' => time(),
                    'type' => $type
                ]);
                $token = $auth_data['data']['token'];
            }
        }
        return $token;
    }

    public function send_message($cids,$message_data){

        $header['content-type'] = 'application/json;charset=utf-8';
        $header['token'] = $this->getToken(1);

        $data['request_id'] = 'P'.date('YmdHis').rand(1000,9999);
        $data['audience']['cid'] = explode(',',$cids);
        $notification['title'] = $message_data['title'];
        $notification['body'] = $message_data['msg'];
        $notification['click_type'] = $message_data['click_type'];
        $notification['payload'] = $message_data['msg'];
        $data['push_message']['notification'] = $notification;
//        $data['push_channel']['ios'] = [
//            'type' => 'notify',
//            'payload' => $message_data['msg'],
//            'aps' => [
//                'alert' => [
//                    'title' => $message_data['title'],
//                    'body' => $message_data['msg'],
//                ],
//            ]
//        ];

        $data['push_channel'] = [
            'ios' => [
                'type' => 'notify',
                'payload' => $message_data['msg'],
                'aps' => [
                    'alert' => [
                        'title' => $message_data['title'],
                        'body' => $message_data['msg'],
                    ],
                ]
            ],
            'android' => [
                'ups' => [
                    'notification' => [
                        'title' => $message_data['title'],
                        'body' => $message_data['msg'],
                        'click_type' => 'startapp',
//                        'click_type' => 'intent',
//                        'intent' => "intent://io.dcloud.unipush/?#Intent;scheme=unipush;launchFlags=0x4000000;component=uni.UNI195FEF0/io.dcloud.PandoraEntry;S.UP-OL-SU=true;S.title=".$message_data['title'].";S.content=".$message_data['msg'].";S.payload=test;end",
//                        'intent' => 'intent://com.getui.push/detail?#Intent;scheme=gtpushscheme;launchFlags=0x4000000;package=iR9lQTRPGv5eo5Mz9ipWd4;component=iR9lQTRPGv5eo5Mz9ipWd4//pagesC/order/allOrder;S.payload='.$message_data['msg'].';S.gttask=;end',
                    ]
                ]
            ]
        ];

        $url = $this->base_url.$this->appId.'/push/single/cid';
//        $res = json_decode(https_request($url,json_encode($data),$header),true);
        $res = https_request($url,json_encode($data),$header);

//        file_put_contents(RUNTIME_PATH . 'push/'. date('Ymd') . '.log', date('Y-m-d H:i:s') . "\n" . print_r($data, true) . "\n", FILE_APPEND);
//        file_put_contents(RUNTIME_PATH . 'push/'. date('Ymd') . '.log', date('Y-m-d H:i:s') . "\n" . print_r($res, true) . "\n", FILE_APPEND);

        return $res;
    }
}
