<?php
/*
 * @Author: your name
 * @Date: 2020-08-05 00:20:45
 * @LastEditTime: 2020-08-05 02:34:36
 * @LastEditors: Please set LastEditors
 * @Description: In User Settings Edit
 * @FilePath: /daohang/Users/wutong/Library/Caches/com.binarynights.ForkLift-3/FileCache/FE8614C2-3AE1-4FC9-9E5B-131EEAEE9180/Logistics.php
 */
namespace app\api\controller;
use app\api\controller\Common;
use app\api\model\Common as CommonModel;
use think\Db;

class Logistics extends Common{
    //快递鸟
    public function kdNiao(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            return json($tokenRes);
        }else{
            $userId = $tokenRes['user_id'];
        }
        $data = input('post.');
        $prefix = substr($data['psnum'],0,2);
        if($prefix == 'NG'){
            $responseResult = $this->selfExpress($data['psnum']);
            datamsg(200,'获取成功',$responseResult);
        }
        if($data['kdniao_code'] == 'SF'){
            $telephone = substr($data['telephone'],-4);;
        }else{
            $telephone = '';
        }
        $appKey = $this->webconfig['kuaidiniao_appkey'];
        $eBusinessId =$this->webconfig['kuaidiniao_ebusinessid'];
        $requestData= "{".
            "'ShipperCode':'".$data['kdniao_code']."',".
            "'LogisticCode':'".$data['psnum']."',".
            "'CustomerName':'".$telephone."',".
            "}";
        $datas = array(
            'EBusinessID' => $eBusinessId,
            'RequestType' => $this->webconfig['kuaidiniao_request_type'],
            'RequestData' => urlencode($requestData) ,
            'DataType' => '2',
        );

        $datas['DataSign'] = urlencode(base64_encode(md5($requestData.$appKey)));

        $url = 'http://api.kdniao.com/Ebusiness/EbusinessOrderHandle.aspx';
        $temps = array();
        foreach ($datas as $key => $value) {
            $temps[] = sprintf('%s=%s', $key, $value);
        }
        $post_data = implode('&', $temps);
        $url_info = parse_url($url);

        if(empty($url_info['port']))
        {
            $url_info['port']=80;
        }
        $httpheader = "POST " . $url_info['path'] . " HTTP/1.0\r\n";
        $httpheader.= "Host:" . $url_info['host'] . "\r\n";
        $httpheader.= "Content-Type:application/x-www-form-urlencoded\r\n";
        $httpheader.= "Content-Length:" . strlen($post_data) . "\r\n";
        $httpheader.= "Connection:close\r\n\r\n";
        $httpheader.= $post_data;
        $fd = fsockopen($url_info['host'], $url_info['port']);
        fwrite($fd, $httpheader);
        $gets = "";
        $headerFlag = true;
        while (!feof($fd)) {
            if (($header = @fgets($fd)) && ($header == "\r\n" || $header == "\n")) {
                break;
            }
        }
        while (!feof($fd)) {
            $gets.= fread($fd, 128);
        }
        fclose($fd);
        $logisticsInfo = object_to_array(json_decode($gets));
        if($logisticsInfo['Success'] == true){
            datamsg(200,'获取成功',array_reverse($logisticsInfo['Traces']));
        }else{
            datamsg(400,'暂未查询到物流信息');
        }
    }



    //地图物流轨迹
    public function trajectoryMap(){
        $tokenRes = $this->checkToken();
        if($tokenRes['status'] == 400){
            return json($tokenRes);
        }else{
            $userId = $tokenRes['user_id'];
        }
        $data = input('post.');
        $prefix = substr($data['psnum'],0,2);
        if($prefix == 'NG'){
            $responseResult = $this->selfExpress($data['psnum']);
            datamsg(200,'获取成功',$responseResult);
        }
        if($data['kdniao_code'] == 'SF'){
            $telephone = substr($data['telephone'],-4);
        }else{
            $telephone = '';
        }
        $appKey = $this->webconfig['kuaidiniao_appkey'];
        $eBusinessId =$this->webconfig['kuaidiniao_ebusinessid'];
        $requestData= "{".
            "'ShipperCode':'".$data['kdniao_code']."',".
            "'LogisticCode':'".$data['psnum']."',".
            "'CustomerName':'".$telephone."',".
            "'SenderCityName': '宿迁市',".
            "'ReceiverCityName': '重庆市渝中区',".
            "'IsReturnCoordinates': 1,".
            "'IsReturnRouteMap': 1,".
            "}";
        $datas = array(
            'EBusinessID' => $eBusinessId,
            'RequestType' => '8003',
            'RequestData' => urlencode($requestData) ,
            'DataType' => '2',
        );

        $datas['DataSign'] = urlencode(base64_encode(md5($requestData.$appKey)));

        $url = 'https://api.kdniao.com/Ebusiness/EbusinessOrderHandle.aspx';
        $temps = array();
        foreach ($datas as $key => $value) {
            $temps[] = sprintf('%s=%s', $key, $value);
        }
        $post_data = implode('&', $temps);
        $url_info = parse_url($url);

        if(empty($url_info['port']))
        {
            $url_info['port']=80;
        }
        $httpheader = "POST " . $url_info['path'] . " HTTP/1.0\r\n";
        $httpheader.= "Host:" . $url_info['host'] . "\r\n";
        $httpheader.= "Content-Type:application/x-www-form-urlencoded\r\n";
        $httpheader.= "Content-Length:" . strlen($post_data) . "\r\n";
        $httpheader.= "Connection:close\r\n\r\n";
        $httpheader.= $post_data;
        $fd = fsockopen($url_info['host'], $url_info['port']);
        fwrite($fd, $httpheader);
        $gets = "";
        $headerFlag = true;
        while (!feof($fd)) {
            if (($header = @fgets($fd)) && ($header == "\r\n" || $header == "\n")) {
                break;
            }
        }
        while (!feof($fd)) {
            $gets.= fread($fd, 128);
        }
        fclose($fd);
        $logisticsInfo = object_to_array(json_decode($gets));
        if($logisticsInfo['Success'] == true){
            $Coordinates = [];
            foreach($logisticsInfo['Coordinates'] as $key=>$value){
                $latLog = explode(",",$value['LatAndLng']);
                $temp['latitude'] = floatval($latLog[0]);
                $temp['longitude'] = floatval($latLog[1]);
                $temp['problem'] = false;
                $Coordinates[] = $temp;
            }
            $responseResult['coordinates'] = $Coordinates;
            datamsg(200,'获取成功',$responseResult);
        }else{
            datamsg(400,'暂未查询到物流信息');
        }

    }

    /**
     * 自建物流查询
     * @param $express_sn
     * @return array
     */
    public function selfExpress($express_sn){
        $url = get_config_value("self_search_express");
        $orderInfo['express_no'] = $express_sn;
        $res = https_request($url,$orderInfo);
        $responseResult = [];
        $responseMsg = json_decode($res,true);
        if($responseMsg['code'] == 200){
            $responseResult = $responseMsg['data'];
        }
        return $responseResult;
    }

    /**
     * 物流公司列表
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function gtLst(){
        $list = Db::name('logistics')->where(['is_show'=>1])->select();
        datamsg(200,'获取成功', $list);
    }

}
