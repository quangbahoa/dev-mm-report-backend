<?php
namespace app\api\controller;
use think\Db;
use Aws\AwsClient;
use Aws\Credentials\Credentials;
use Aws\IVS\IVSClient;
class Coldlivepush extends Common {

    private $ACCESS_KEY;
    private $SECRET_KEY;
    private $region;

    public function _initialize()
    {
        //设置访问参数
        $this->ACCESS_KEY = 'AKIAZIZQJG2CT462FH4B';
        $this->SECRET_KEY = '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';
        $this->region     = 'ap-northeast-1';
    }

    /**
     * 直播流请求地址
     */
    public function getstream($room){
        $credentials = new Credentials($this->ACCESS_KEY,$this->SECRET_KEY);
        $IVSClient = new IVSClient([
            'credentials' => $credentials,
            'version' => 'latest',
            'region' => $this->region,
            'http' => ['verify' => false],
            "use_path_style_endpoint"=>true
        ]);
        $res = $IVSClient->createChannel([
            'name' => $room,
            'insecureIngest' => true,
            'type' => 'ADVANCED_HD',
            'recordingConfigurationArn' => 'arn:aws:ivs:ap-northeast-1:637367039621:recording-configuration/gq7jIfPxlpNb',
            'preset' => 'HIGHER_BANDWIDTH_DELIVERY'
        ]);
        $data['channelArn'] = $res->get('channel')['arn'];
        $data['channelUrl'] = $res->get('channel')['ingestEndpoint'];
        $data['streamKey'] = $res->get('streamKey')['value'];
        $data['video_link'] = $res->get('channel')['playbackUrl'];
        return $data;
    }


    /**
     * 获取推流地址
     * 如果不传key和过期时间，将返回不含防盗链的url
     * @param domain 您用来推流的域名
     *        streamName 您用来区别不同推流地址的唯一流名称
     *        key 安全密钥
     *        time 过期时间 sample 2016-11-12 12:00:00
     * @return String url
     */
    public function getPushUrl($data){
        return 'rtmp://'.$data['channelUrl'].'/app/'.$data['streamKey'];
    }

    public function GetRecordingConfiguration($data){
        $credentials = new Credentials($this->ACCESS_KEY,$this->SECRET_KEY);
        $IVSClient = new IVSClient([
            'credentials' => $credentials,
            'version' => 'latest',
            'region' => $this->region,
            'http' => ['verify' => false],
            "use_path_style_endpoint"=>true
        ]);
        $res = $IVSClient->getStreamSession([
            'channelArn' => $data,
            'streamId' => 'st-1HqAOI1CbQK6PUPUkbilQaf',
        ]);
        return $res;
    }

    public function listLiveStream()
    {
        $credentials = new Credentials($this->ACCESS_KEY,$this->SECRET_KEY);
        $IVSClient = new IVSClient([
            'credentials' => $credentials,
            'version' => 'latest',
            'region' => $this->region,
            'http' => ['verify' => false],
            "use_path_style_endpoint"=>true
        ]);
        return $IVSClient->ListStreams()->toArray();
    }
}
