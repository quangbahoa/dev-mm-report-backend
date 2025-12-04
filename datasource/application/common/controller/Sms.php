<?php

namespace app\common\controller;

use think\Controller;
use GuzzleHttp\Client;

class Sms extends Controller{

    /**
     * 发送短信
     * @param string $phonenumber 手机号
     * @param string $code 模板参数
     * @param string $templatecode 模板code
     */
    public function send($phonenumber = '0923128195',$code='1234',$templatecode = 'OTPTEST'){
        $client = new Client();
        $res = $client->request('POST', 'https://omni.incom.vn/api/OmniMessage/SendMessage',
            [
                'headers' => ['Content-Type' => 'application/json'],
                'json' => [
                    'username'=>'',
                    'password'=>'',
                    'phonenumber'=>$phonenumber,
                    'routerule'=>[3],
                    'templatecode'=>$templatecode,
                    'list_param'=>['otp' => $code,]
                ]
            ])->getBody()->getContents();
        $res = json_decode($res, true);
        //dump($res);
        //$res = [
        //  "idOmniMess" => "ICOMNI-56eac827e451a46949e02692ab5aad",
        //  "status" => "1",
        //  "code" => "Success",
        //];
    }
}