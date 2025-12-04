<?php
namespace app\shopapi\controller;
use think\Controller;
use think\Db;
use app\shopapi\model\Common as CommonModel;
use app\common\model\Upload as UploadModel;

class Common extends Controller{
    public $webconfig;

    public $langCode;
    public $currency;

    Public function _initialize(){
        header('Access-Control-Allow-Origin: *');
        header("Access-Control-Allow-Headers:Origin, X-Requested-With, Content-Type, Accept");
        $this->_getconfig();

        // 微信小程序支付配置
        $wxpayRes=db('wxpay_config')->where('id',1)->find();
        $this->wechatPayConfig = [
            // 前面的appid什么的也得保留哦
            'app_id'             => $wxpayRes['appid'],
            'mch_id'             => $wxpayRes['mch_id'],
            'key'                => $wxpayRes['api_key'],
            'cert_path'          => '/www/wwwroot/demo.wo-shop.net/cert/apiclient_cert.pem', // 绝对路径！！！！
            'key_path'           => '/www/wwwroot/demo.wo-shop.net/cert/apiclient_key.pem',      // 绝对路径！！！！
            //'notify_url'         => $configres['weburl'].'/api/Wxpay/wxNotify',     // 你也可以在下单时单独设置来想覆盖它
        ];

        $this->langCode = input('lang',config('default_lang'));
        $this->currency = input('currency','₫');
    }

    public function _getconfig(){
        $_configres = Db::name('config')->field('ename,value')->select();
        $configres = array();
        foreach ($_configres as $v){
            $configres[$v['ename']] = $v['value'];
        }
        $this->webconfig=$configres;
        $this->assign('configres',$configres);
    }

    /**
     * @description: token验证
     * @param : $needUserToken,1验证用户令牌，0不验证用户令牌
     * @return: array
     */
    function checkToken($needUserToken = 1){
        if(request()->isPost()){
            $commonModel = new CommonModel();
            $result = $commonModel->apivalidate($needUserToken);
        }else{
            $result = array('status'=>400,'mess'=>'请求方式不正确','data'=>array('status'=>400));
        }
        return $result;
    }

    //货币转换
    public function getCurrencyPrice($price,$currency){
        $currencyData = Db::name('currency')->where('currency_symbol',$currency)->find();
        if(!$currencyData){
            datamsg(400,'币种不存在');
        }
        return bcmul($price,$currencyData['currency_exchange'],2);
    }

    public function getMainCurrencyPrice($price,$currency){
        $currencyData = Db::name('currency')->where('currency_symbol',$currency)->find();
        if(!$currencyData){
            datamsg(400,'币种不存在');
        }
        return bcdiv($price,$currencyData['currency_exchange'],2);
    }

    public function getGoodsLangName($goodsId,$langCode){
        $langId = Db::name('lang')->where('lang_code',$langCode)->value('id');
        if(!$langId){
            datamsg(400,'语种不存在');
        }
        $goodsName = Db::name('goods_lang')->where(['goods_id'=>$goodsId,'lang_id'=>$langId])->value('goods_name');
        if(!$goodsName){
            $goodsName = Db::name('goods')->where('id',$goodsId)->value('goods_name');
        }
        return $goodsName;
    }

    public function uploadPic()
    {
        $tokenRes = $this->checkToken(0);
        if($tokenRes['status'] == 400){
            datamsg(400,$tokenRes['mess'],$tokenRes['data']);
        }

        $file = request()->file('file');
        if(empty($file)){
            datamsg(400,'请上传图片');
        }

        $uploadModel = new UploadModel();
        $result = $uploadModel->uploadPic($file);
        datamsg($result['status'],$result['mess'],$result['data']);
    }

}
