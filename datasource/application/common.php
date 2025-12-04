<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: 流年 <liu21st@gmail.com>
// +----------------------------------------------------------------------
// 应用函数文件
error_reporting(E_ERROR);

use think\Db;

define('PAGE', 12);
define('SUCCESS', 'success');
define('UPDATE_ORDER', '修改订单');
define('WIN', 200);
define('LOSE', 400);
/**
 * 请求接口返回内容
 * @param string $url [请求的URL地址]
 * @param string $params [请求的参数]
 * @param int $ipost [是否采用POST形式]
 * @return  string
 */
function juhecurl($url, $params = false, $ispost = 0)
{
    $httpInfo = array();
    $ch       = curl_init();

    curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
    curl_setopt($ch, CURLOPT_USERAGENT, 'JuheData');
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 60);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    if ($ispost) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
        curl_setopt($ch, CURLOPT_URL, $url);
    } else {
        if ($params) {
            curl_setopt($ch, CURLOPT_URL, $url . '?' . $params);
        } else {
            curl_setopt($ch, CURLOPT_URL, $url);
        }
    }
    $response = curl_exec($ch);
    if ($response === FALSE) {
        //echo "cURL Error: " . curl_error($ch);
        return false;
    }
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $httpInfo = array_merge($httpInfo, curl_getinfo($ch));
    curl_close($ch);
    return $response;
}

function is_serialized($data, $strict = true) {
    if (!is_string($data)) {
        return false;
    }
    $data = trim($data);
    if ('N;' == $data) {
        return true;
    }
    if (strlen($data) < 4) {
        return false;
    }
    if (':' !== $data[1]) {
        return false;
    }
    if ($strict) {
        $lastc = substr($data, -1);
        if (';' !== $lastc && '}' !== $lastc) {
            return false;
        }
    } else {
        $semicolon = strpos($data, ';');
        $brace = strpos($data, '}');
        if (false === $semicolon && false === $brace)
            return false;
        if (false !== $semicolon && $semicolon < 3)
            return false;
        if (false !== $brace && $brace < 4)
            return false;
    }
    $token = $data[0];
    switch ($token) {
        case 's' :
            if ($strict) {
                if ('"' !== substr($data, -2, 1)) {
                    return false;
                }
            } elseif (false === strpos($data, '"')) {
                return false;
            }
        case 'a' :
        case 'O' :
            return (bool)preg_match("/^{$token}:[0-9]+:/s", $data);
        case 'b' :
        case 'i' :
        case 'd' :
            $end = $strict ? '$' : '';
            return (bool)preg_match("/^{$token}:[0-9.E-]+;$end/", $data);
    }
    return false;
}

function iunserializer($value)
{
    if (empty($value)) {
        return '';
    }
    if (!is_serialized($value)) {
        return $value;
    }
    $result = unserialize($value);
    if ($result === false) {
        $temp = preg_replace_callback('!s:(\d+):"(.*?)";!s', function ($matchs) {
            return 's:' . strlen($matchs[2]) . ':"' . $matchs[2] . '";';
        }, $value);
        return unserialize($temp);
    }
    return $result;
}

/**
 * 获取从当日开始的一个月时间段
 * @param $date
 * @return array
 */
function get_month()
{
    $firstday = date("Y-m-d", strtotime('now'));
    $lastday  = date("Y-m-d", strtotime("$firstday +1 month"));
    return array($firstday, $lastday);
}

/**
 * 数组分页函数  核心函数  array_slice
 * 用此函数之前要先将数据库里面的所有数据按一定的顺序查询出来存入数组中
 * $count   每页多少条数据
 * $page   当前第几页
 * $array   查询出来的所有数组
 * order 0 - 不变     1- 反序
 */

function page_array($count, $page, $array, $order)
{
    global $countpage; #定全局变量
    $page  = (empty($page)) ? '1' : $page; #判断当前页面是否为空 如果为空就表示为第一页面
    $start = ($page - 1) * $count; #计算每次分页的开始位置
    if ($order == 1) {
        $array = array_reverse($array);
    }
    $totals    = count($array);
    $countpage = ceil($totals / $count); #计算总页面数
    $pagedata  = array();

    $pagedata = array_slice($array, $start, $count);
    return $pagedata;  #返回查询数据
}

/**
 * base64图片上传
 * @param $base64
 * @param string $path
 * @return bool|string
 */

function get_base64_img($base64, $path = 'upload/cards/')
{
    if (preg_match('/^(data:\s*image\/(\w+);base64,)/', $base64, $result)) {
        mk_dirs($path . date('Ymd', time()));
        $path     = $path . date('Ymd', time()) . "/";
        $type     = $result[2];
        $co       = rand('1', '20');
        $new_file = $path . md5(time() . $co) . ".{$type}";
        if (file_put_contents($new_file, base64_decode(str_replace($result[1], '', $base64)))) {
            return "/" . $new_file;
        } else {
            return false;
        }
    }
}

/**
 * 图片转换
 * @return [type] [description]
 */
function cover_img($img = '')
{
    $http = "https://" . $_SERVER['SERVER_NAME'];
    $img != '' ? $data = $http . $img : $data = $http . '/upload/nopic.png';
    return $data;
}

function cover_img2($img = '')
{
    $http = "https://" . $_SERVER['SERVER_NAME'];
    $img != '' ? $data = $http . $img : $data = '';
    return $data;
}

/**
 * 获取json类型
 * @param  [type] $result [json状态]
 * @return [type]         [返回json类型]
 */

function result_type($result)
{
    $res = $result;
    switch ($result) {
        case 'arr':
            $res = array();
            break;
        case 'obj':
            $res = (object)array();
            break;
        case 'str':
            $res = "";
            break;
        case null:
            $res = (object)array();
            break;
    }
    return $res;
}

/**
 * 返回json数据
 */
if (!function_exists('datamsg')) {
    /**
     * @param $code
     * @param $msg
     * @param $result
     * @return never
     */
    function datamsg($code, $msg, $result = '', $setCurrency = true)
    {
        $data['status'] = $code;
        $data['mess']   = lang($msg);
        set_lang($result);

        if ($setCurrency) {
            //        if(request()->module() != 'shopapi'){
            // 设置货币
            $currency = '₫';
            $result = set_currency($result, $currency, (function() use($currency) {
                $currencyData = Db::name('currency')
                    ->where('currency_symbol', $currency)
                    ->find();
                if ($currencyData === null) {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 400, 'mess' => '币种不存在', 'data' => []]);
                    exit();
                }

                return function($price)use($currencyData) {
                    return bcmul($price,$currencyData['currency_exchange'],2);
                };
            })());
//        }
        }

        is_object($result) ? $result = $result->toArray() : '';

        if (!empty($result)) {
            $data['data'] = result_type($result);
        } else {
            $data['data'] = array();
        }
        header('Content-Type: application/json');
        echo json_encode(unserialize(str_replace(array('NAN;', 'INF;'), '0;', serialize($data))));
        die;
    }
}

function set_currency($data, $currency, $currency_exchange = null)
{
    // $common = new \app\api\controller\Common();
    // if(request()->module() == 'shopapi'){
    //     $common = new \app\shopapi\controller\Common();
    // }

    foreach ($data as $key => &$val) {
        if (is_object($val)) {
            $val = $val->toArray();
        }
        if (is_array($val)) {
            if (!empty($val)) {
                $data[$key] = set_currency($val, $currency, $currency_exchange);
            }
        } else {
            if (isset($data[$key])) {
                switch ($key) {
                    case "specs":
                        break;
                    case "zs_market_price":
                    case "price":
                    case "zs_price":
                    case "min_price":
                    case "max_price":
                    case "market_price":
                    case "zs_shop_price":
                    case "money":
                    case "order_price":
                    case "commission":
                    case "withdrawal":
                    case "withdrawal_success":
                    case "total_price":
                    case "coupon_price":
                    case "goods_price":
                    case "youhui_price":
                    case "real_price":
                    case "seckill_price":
                    case "shop_price":
                    case "dandu_button_price":
                    case "pintuan_button_price":
                    case "dec_price":
                    case "man_price":
                    case "withdraw_amount":
                    case "zsprice":
                    case "xiaoji_price":
                    case "tax_price":
                    case "transport_price":
                    case "goods_price_total":
                    case "balance":
                    case "third_balance":
                    case "freight":
                    case "amount":
                    case "new_balance":
                    case "old_balance":
                    case "max_money":
                    case "purchase_price":
                    case "total_balance":
                    case "free":
                    case "refund_price":
                    case "default_freight":
                    case "refund_amount":
                    case "userBalance":
//                    case "income":
//                    case "pay":
                        $data["currency_symbol"] = $currency;
                        $data[$key]              = $currency_exchange($data[$key]);
                        //$data[$key.'_format']    = $currency == '₫' ? number_format($data[$key]) : $data[$key];
                        $data[$key.'_format']    = $currency == '₫' ? number_format($data[$key],0, ',', '.') : $data[$key];
                        break;
                }
            }
        }
    }

    return $data;
}

/**
 * 多语言改变数组返回值，
 * @param $data
 * @return mixed
 */
function set_lang($data) {

    foreach ($data as $key => &$val) {
        if(is_object($val)){
            $val = $val->toArray();
        }
        if (is_array($val)) {
            if (!empty($val)) {
                $data[$key] = set_lang($val);
            }
        } else {
            if(!empty($data[$key])){
                $data[$key] = lang($data[$key]);
            }
        }
    }
    return $data;
}
/**
 * 获取请求头数据
 *
 * @return array
 */
function get_all_header()
{
    // 忽略获取的header数据。这个函数后面会用到。主要是起过滤作用
    $ignore  = array('host', 'accept', 'content-length', 'content-type');
    $headers = array();
    //这里大家有兴趣的话，可以打印一下。会出来很多的header头信息。咱们想要的部分，都是‘http_'开头的。所以下面会进行过滤输出。
    /*    var_dump($_SERVER);
        exit;*/

    foreach ($_SERVER as $key => $value) {
        if (substr($key, 0, 5) === 'HTTP_') {
            //这里取到的都是'http_'开头的数据。
            //前去开头的前5位
            $key = substr($key, 5);
            //把$key中的'_'下划线都替换为空字符串
            $key = str_replace('_', ' ', $key);
            //再把$key中的空字符串替换成‘-’
            $key = str_replace(' ', '-', $key);
            //把$key中的所有字符转换为小写
            $key = strtolower($key);

            //这里主要是过滤上面写的$ignore数组中的数据
            if (!in_array($key, $ignore)) {
                $headers[$key] = $value;
            }
        }
    }
    //输出获取到的header
    return $headers;

}


/**
 * 重组数组的结构(二维数组)
 *
 * @param $arr
 * @param null $find_index
 * @param null $value_index
 * @param null $operation
 * @return mixed|null|number
 */
function array_index_value($arr, $find_index = null, $value_index = null, $operation = null)
{
    if (empty($arr)) {
        return array();
    }
    $ret   = null;
    $names = @array_reduce($arr, create_function('$v,$w', '$v[' . ($find_index ? '$w[' . $find_index . ']' : '') . ']=' . ($value_index ? '$w[' . $value_index . ']' : '$w') . ';return $v;'));

    switch ($operation) {
        case 'sum':
            $ret = array_sum($names);
            break;
        default:
            $ret = $names;
            break;
    }
    return $ret;
}

/**
 * 生成目录结构
 * @param string $path 插件完整路径
 * @param array $list 目录列表
 */
function mk_dirs($a1, $mode = 0777)
{
    if (is_dir($a1) || @mkdir($a1, $mode)) return TRUE;
    if (!mkdir(dirname($a1), $mode)) return FALSE;
    return @mkdir($a1, $mode);
}

/*
 * 递归实现无限级分类
 *
 */
function recursive($array, $pid = 0, $level = 0)
{
    $arr = array();
    foreach ($array as $v) {
        if ($v['pid'] == $pid) {
            $v['level'] = $level;
            $v['html']  = str_repeat('--', $level);
            $arr[]      = $v;
            $arr        = array_merge($arr, recursive($array, $v['id'], $level + 1));
        }
    }
    return $arr;
}

/*
 * 传递一个id获取它的所有子类id
 *
 */
function get_all_child($array, $id)
{
    $arr = array();
    foreach ($array as $v) {
        if ($v['pid'] == $id) {
            $arr[] = $v['id'];
            $arr   = array_merge($arr, get_all_child($array, $v['id']));
        }
    }
    return $arr;
}


/*
 *
 * 传递一个id获取所有父类及它自己
 *
 */
function get_all_parent($array, $id)
{
    $arr = array();
    foreach ($array as $v) {
        if ($v['id'] == $id) {
            $arr[] = $v['id'];
            $arr   = array_merge($arr, get_all_parent($array, $v['pid']));
        }
    }
    return $arr;
}

//生成一个不会重复的字符串
function settoken()
{
    $str = md5(uniqid(md5(microtime(true)), true));
    $str = sha1($str); //加密
    return $str;
}

//随机生成数字与字母组合
function get_random_string($len, $chars = null)
{
    if (is_null($chars)) {
        $chars = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
    }
    mt_srand(10000000 * (double)microtime());
    for ($i = 0, $str = '', $lc = strlen($chars) - 1; $i < $len; $i++) {
        $str .= $chars[mt_rand(0, $lc)];
    }
    return $str;
}


//生成六位验证码
function create_sms_code($length = 6)
{
    $min = pow(10, ($length - 1));
    $max = pow(10, $length) - 1;
    return rand($min, $max);
}


//自定义函数：time2string($second) 输入秒数换算成多少天/多少小时/多少分/多少秒的字符串
function time2string($second)
{
    $day    = floor($second / (3600 * 24));
    $second = $second % (3600 * 24);//除去整天之后剩余的时间
    $hour   = floor($second / 3600);
    $second = $second % 3600;//除去整小时之后剩余的时间
    $minute = floor($second / 60);
    $second = $second % 60;//除去整分钟之后剩余的时间
    //返回字符串
    if ($day == 0) {
        return $hour .' '. lang("小时") .' '. $minute .' '. lang("分");
    } else {
        return $day . lang("天") .' '. $hour .' '. lang("小时") .' '. $minute .' '. lang("分");
    }
}

//下载文件
function download_weixin_file($url)
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HEADER, 0);
    curl_setopt($ch, CURLOPT_NOBODY, 0);    //只取body头
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, FALSE);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    $package  = curl_exec($ch);
    $httpinfo = curl_getinfo($ch);
    curl_close($ch);
    $imageAll = array_merge(array('body' => $package), array('header' => $httpinfo));
    return $imageAll;
}


/**
 * 对银行卡号进行掩码处理
 * @param string $bankCardNo 银行卡号
 * @return string             掩码后的银行卡号
 */
function format_bankcard_no($bankCardNo)
{
    //截取银行卡号后4位
    $suffix         = substr($bankCardNo, -4, 4);
    $maskBankCardNo = "**** **** **** **** " . $suffix;
    return $maskBankCardNo;
}

function xml_to_array($xml)
{
    //禁止引用外部xml实体
    libxml_disable_entity_loader(true);
    $values = json_decode(json_encode(simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA)), true);
    return $values;
}

/**
 *  发送短信验证码
 * @param
 * @return object
 * @author:Damow
 */
function send_sms($mobiles, $param,$templateId)
{
    import('Ucpaas', EXTEND_PATH);
    $options['accountsid'] = get_config_value('message_accountsid');
    //填写在开发者控制台首页上的Auth Token
    $options['token'] = get_config_value('message_token');
    $Ucpaas           = new \Ucpaas($options);
    //初始化 $options必填
    $appid      = get_config_value('message_appid');    //应用的ID，可在开发者控制台内的短信产品下查看

    $uid = "";
    //70字内（含70字）计一条，超过70字，按67字/条计费，超过长度短信平台将会自动分割为多条发送。分割后的多条短信将按照具体占用条数计费。
    $acsResponse = $Ucpaas->SendSms($appid, $templateId, $param, $mobiles, $uid);
    $acsResponse = json_decode($acsResponse);
    return $acsResponse;
}


/**
 *  新版本发送短信验证码
 * @param
 * @return object
 * @author:Damow
 */
function send_sms2($mobiles, $smscode,$templateid)
{
    import('Ucpaas2', EXTEND_PATH);
    $Ucpaas2           = new \Ucpaas2();
    //初始化 $options必填
    //70字内（含70字）计一条，超过70字，按67字/条计费，超过长度短信平台将会自动分割为多条发送。分割后的多条短信将按照具体占用条数计费。
    $acsResponse = $Ucpaas2->SendSms($mobiles,$templateid, $smscode);
    $acsResponse = json_decode($acsResponse);
    return $acsResponse;
}

/**
 * 发送越南短信
 * @param $phonenumber
 * @param $code
 * @param $templatecode
 * @return mixed
 * @throws \GuzzleHttp\Exception\GuzzleException
 */
function send_sms_new($phonenumber, $code, $templatecode = 'muamau_otp_web'){
    $client = new GuzzleHttp\Client();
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
    return json_decode($res, true);
}


/**
 *  发送邮箱验证码
 * @param
 * @return object
 * @author:Damow
 */
function send_email($email, $code)
{
//    vendor('phpmailer.PHPMailerAutoload'); // 引入
    require_once(__DIR__.'/../vendor/phpmailer/phpmailer/src/Exception.php') ;
    require_once(__DIR__.'/../vendor/phpmailer/phpmailer/src/PHPMailer.php') ;
    require_once(__DIR__.'/../vendor/phpmailer/phpmailer/src/SMTP.php') ;
    $toemail = $email;
    $mail = new PHPMailer\PHPMailer\PHPMailer(); // 新建
    $mail->isSMTP();  //  开启SMTP
    $mail->CharSet = 'utf8';  // 设置编码
    $mail->Host = get_config_value('email_host'); // SMTP服务器
    $mail->SMTPAuth = true;  // smtp需要鉴权 这个必须是true
    $mail->Username = get_config_value('email_name'); // 发信人的账号
    $mail->Password = get_config_value('email_smtp'); // 密码，非邮箱密码，是SMTP生成的密码
    $mail->From = get_config_value('email_name'); // 发信人的地址
    $mail->SMTPSecure = 'ssl';  // 采用ssl协议
    $mail->Port = get_config_value('email_port'); // 端口号
    $mail->FromName = get_config_value('webtitle'); // 发件人昵称
    $mail->addAddress($toemail); // 收信人地址
    $mail->addReplyTo(get_config_value('web_email'));//回复的时候回复的邮箱，建议和发信人一样
    $mail->isHTML(true);
    $mail->Subject = "You have a new verification code"; // 邮件主题
//    $mail->Body = "Your verification code is ".$code.", valid for ".get_config_value('mess_valid_time')." minutes, please do not reply to this email!";  // 邮件内容
    $mail->Body = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verification Code Email</title>
</head>
<body style="font-family: Helvetica Neue, Arial, sans-serif; background-color: #f6f6f6; margin: 0; padding: 0;">
    <div class="container" style="max-width: 600px; margin: 40px auto; background-color: #ffffff; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); border: 1px solid #e6e6e6;">
        <div class="header" style="text-align: center; padding: 20px 0; border-bottom: 1px solid #eaeaea;">
            <img src="https://global-shop.s3.ap-southeast-1.amazonaws.com/logo/logo-with-name.jpg" alt="Muamau" style="max-width: 300px;">
            <!-- <h1>Muamau</h1> -->
        </div>
        <div class="content" style="padding: 20px 0; text-align: center;">
            <h1 style="color: #333333; font-size: 24px; margin-bottom: 20px;">Please Verify Your Email Address</h1>
            <p style="color: #666666; font-size: 16px; line-height: 1.6;">Dear Customer,</p>
            <p style="color: #666666; font-size: 16px; line-height: 1.6;">Thank you for registering with Muamau! To ensure the security of your account and complete your registration, we need to verify your email address.</p>
            <div class="code" style="display: inline-block; padding: 15px 25px; background-color: #9232d1; color: #ffffff; font-size: 28px; font-weight: bold; letter-spacing: 2px; border-radius: 5px; margin-top: 20px;">'.$code.'</div>
            <p style="color: #666666; font-size: 16px; line-height: 1.6;">Please use this verification code within 30 minutes to complete the verification. If you did not request this email, please ignore this message, and your account will not be affected.</p>
        </div>
        <div class="footer" style="text-align: center; padding: 20px 0; color: #999999; font-size: 12px; border-top: 1px solid #eaeaea;">
            <p>If you have any questions or need assistance, please feel free to <a href="mailto:support@muamau.vn" style="color: #007bff; text-decoration: none;">contact our customer support team</a>.</p>
            <p>&copy; 2024 Muamau. All rights reserved.</p>
        </div>
    </div>
</body>
</html>';
    $status = $mail->send();
    return json_decode($status);
}

function send_email_order($email, $order_json)
{
//    vendor('phpmailer.PHPMailerAutoload'); // 引入
    require_once(__DIR__.'/../vendor/phpmailer/phpmailer/src/Exception.php') ;
    require_once(__DIR__.'/../vendor/phpmailer/phpmailer/src/PHPMailer.php') ;
    require_once(__DIR__.'/../vendor/phpmailer/phpmailer/src/SMTP.php') ;
    $toemail = $email;
    $mail = new PHPMailer\PHPMailer\PHPMailer(); // 新建
    $mail->isSMTP();  //  开启SMTP
    $mail->CharSet = 'utf8';  // 设置编码
    $mail->Host = get_config_value('email_host'); // SMTP服务器
    $mail->SMTPAuth = true;  // smtp需要鉴权 这个必须是true
    $mail->Username = get_config_value('email_name'); // 发信人的账号
    $mail->Password = get_config_value('email_smtp'); // 密码，非邮箱密码，是SMTP生成的密码
    $mail->From = get_config_value('email_name'); // 发信人的地址
    $mail->SMTPSecure = 'ssl';  // 采用ssl协议
    $mail->Port = get_config_value('email_port'); // 端口号
    $mail->FromName = 'Muamau'; // 发件人昵称
    // $mail->addReplyTo(get_config_value('web_email'));//回复的时候回复的邮箱，建议和发信人一样
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];
    $mail->addAddress($toemail); // 收信人地址
    $mail->Subject = "MUAMAU Product order confirmation"; // 邮件主题
    $mail->isHTML(true);
    $order = json_decode($order_json,true);
    $mail->Body = '<!DOCTYPE html>
                    <html lang="en">
                    <head>
                      <meta charset="UTF-8">
                      <meta name="viewport" content="width=device-width, initial-scale=1.0">
                      <title>Verification Code Email</title>
                    </head>
                    <body style="font-family: Helvetica Neue, Arial, sans-serif; background-color: #f6f6f6; margin: 0; padding: 0;">
                    <div class="container" style="max-width: 1280px; margin: 40px auto; background-color: #ffffff; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); border: 1px solid #e6e6e6;">
                      <div class="cs-invoice cs-style1">
                        <div class="cs-invoice_in" id="download_section">
                          <div class="cs-invoice_head cs-type1 cs-mb25" style="display: flex; justify-content: space-between; padding-bottom: 25px; border-bottom: 1px solid #eaeaea;">
                            <div class="cs-invoice_left" style="max-width: 55%;">
                              <p class="cs-invoice_number cs-primary_color cs-mb5 cs-f16" style="margin-bottom: 5px; font-size: 16px; color: #bf05df;"><b class="cs-primary_color" style="color: #bf05df;">Order ID:</b> #'.$order['ordernumber'].'</p>
                              <p class="cs-invoice_date cs-primary_color cs-m0" style="margin: 0; color: #bf05df;"><b class="cs-primary_color" style="color: #bf05df;">Date: </b>'.$order['create_date'].'</p>
                            </div>
                            <div class="cs-invoice_right cs-text_right" style="text-align: right;">
                              <div class="cs-logo cs-mb5" style="margin-bottom: 5px;margin-right: 26px;">
                                <a href="https://www.muamau.com"><img src="https://s3.ap-southeast-1.amazonaws.com/global-shop/uploads/news/20240815/472fcba2569f3555e6fd1ededacc7a32.jpg"></a>
                              </div>
                            </div>
                          </div>
                          <div class="cs-invoice_head cs-mb10" style="margin-bottom: 10px;">
                            <div class="cs-invoice_left" style="max-width: 55%;">
                              <b class="cs-primary_color" style="color: #bf05df;">Receiving information:</b>
                              <p style="color: #878787;">
                                '.$order['memberName'].' <br>
                                +'.$order['phoneCode'].' '.$order['phoneNumber'].'<br>
                                '.$order['address'].'
                              </p>
                            </div>
                          </div>
                          <div class="cs-table cs-style1" style="padding: 10px 30px;">
                            <div class="cs-round_border" style="border: 1px solid #eaeaea; overflow: hidden; border-radius: 6px;">
                              <div class="cs-table_responsive" style="overflow-x: auto;">
                                <table style="min-width: 600px; width: 100%; border-collapse: collapse;">
                                  <thead>
                                  <tr>
                                    <th class="cs-width_3 cs-semi_bold cs-primary_color cs-focus_bg" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df;">Item</th>
                                    <th class="cs-width_2 cs-semi_bold cs-primary_color cs-focus_bg" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df;">Qty</th>
                                    <th class="cs-width_1 cs-semi_bold cs-primary_color cs-focus_bg" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df;">Price</th>
                                    <th class="cs-width_2 cs-semi_bold cs-primary_color cs-focus_bg cs-text_right" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df; text-align: right;">Total</th>
                                  </tr>
                                  </thead>
                                  <tbody>
                                  <tr>
                                    <td class="cs-width_3" style="padding: 10px 15px; border-top: 1px solid #eaeaea;color: #878787;">'.$order['goodsName'].'</td>
                                    <td class="cs-width_2" style="padding: 10px 15px; border-top: 1px solid #eaeaea;color: #878787;text-align: center;">'.$order['goodsNum'].'</td>
                                    <td class="cs-width_1" style="padding: 10px 15px; border-top: 1px solid #eaeaea;color: #878787;text-align: center;">'.$order['currency'].$order['goodsPrice'].'</td>
                                    <td class="cs-width_2 cs-text_right" style="padding: 10px 15px; border-top: 1px solid #eaeaea; text-align: right;color: #878787;">'.$order['currency'].$order['goodsTotal'].'</td>
                                  </tr>
                                  </tbody>
                                </table>
                              </div>
                              <div class="cs-invoice_footer cs-border_top" style="display: flex; border-top: 1px solid #eaeaea;">
                                <div class="cs-left_footer cs-mobile_hide" style="width: 55%; padding: 10px 15px;width: 125%;">
                                  <p class="cs-mb0" style="margin-bottom: 0;"><b class="cs-primary_color" style="color: #bf05df;">Additional Information:</b></p>
                                  <p class="cs-m0" style="margin: 0;">No information</p>
                                </div>
                                <div class="cs-right_footer" style="width: 100%;">
                                  <table style="width: 100%; border-collapse: collapse;">
                                    <tbody>
                                    <tr class="cs-border_left" style="border-left: 1px solid #eaeaea;">
                                      <td class="cs-width_3 cs-semi_bold cs-primary_color cs-focus_bg" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df;">Subtotal</td>
                                      <td class="cs-width_3 cs-semi_bold cs-focus_bg cs-primary_color cs-text_right" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df; text-align: right;">'.$order['currency'].$order['goodsTotal'].'</td>
                                    </tr>
                                    <tr class="cs-border_left" style="border-left: 1px solid #eaeaea;">
                                      <td class="cs-width_3 cs-semi_bold cs-primary_color cs-focus_bg" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df;">Tax</td>
                                      <td class="cs-width_3 cs-semi_bold cs-focus_bg cs-primary_color cs-text_right" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df; text-align: right;">-'.$order['currency'].$order['taxPrice'].'</td>
                                    </tr>
                                    <tr class="cs-border_left" style="border-left: 1px solid #eaeaea;">
                                      <td class="cs-width_3 cs-semi_bold cs-primary_color cs-focus_bg" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df;">Shipping Fee</td>
                                      <td class="cs-width_3 cs-semi_bold cs-focus_bg cs-primary_color cs-text_right" style="padding: 10px 15px; background: #f6f6f6; color: #bf05df; text-align: right;">-'.$order['currency'].$order['shippingPrice'].'</td>
                                    </tr>
                                    </tbody>
                                  </table>
                                </div>
                              </div>
                            </div>
                            <div class="cs-invoice_footer" style="display: flex;">
                              <div class="cs-left_footer cs-mobile_hide"></div>
                              <div class="cs-right_footer" style="width: 46%;">
                                <table style="width: 100%; border-collapse: collapse;">
                                  <tbody>
                                  <tr class="cs-border_none" style="border: none;">
                                    <td class="cs-width_3 cs-border_top_0 cs-bold cs-f16 cs-primary_color" style="padding: 10px 15px; font-size: 16px; font-weight: bold; color: #bf05df;">Total Amount</td>
                                    <td class="cs-width_3 cs-border_top_0 cs-bold cs-f16 cs-primary_color cs-text_right" style="padding: 10px 15px; font-size: 16px; font-weight: bold; color: #bf05df; text-align: right;">'.$order['currency'].$order['totalPrice'].'</td>
                                  </tr>
                                  </tbody>
                                </table>
                              </div>
                            </div>
                          </div>
                          <div class="cs-note" style="margin-top: 40px;">
                            <div class="cs-note_right">
                              <p class="cs-m0" style="margin: 0;">Thank you for your business. Should you have any questions or concerns, please don\'t hesitate to contact us.</p>
                            </div>
                          </div>
                        </div>
                        <div class="cs-invoice_btns cs-hide_print" style="display: flex; justify-content: center; margin-top: 30px;">
                          <a href="https://www.muamau.com" class="cs-invoice_btn cs-color2" style="display: inline-flex; align-items: center; border: none; font-weight: 600; padding: 8px 20px; cursor: pointer; color: #fff; background: #bf05df; border-radius: 5px; text-decoration: none;">Go to our website</a>
                        </div>
                      </div>
                    </div>
                    </body>
                    </html>';
    $status = $mail->send();
    return json_decode($status);
}

/**
 * 对象转数组
 *
 * @param object $obj 对象
 * @return array
 */
function object_to_array($obj)
{
    $obj = (array)$obj;
    foreach ($obj as $k => $v) {
        if (gettype($v) == 'resource') {
            return;
        }
        if (gettype($v) == 'object' || gettype($v) == 'array') {
            $obj[$k] = (array)object_to_array($v);
        }
    }
    return $obj;
}


/**
 * 二维数组根据某个字段排序
 * @param array $proszarray 要排序的数组
 * @param string $prokeys 要排序的键字段
 * @param string $prosort 排序类型  SORT_ASC     SORT_DESC
 * @return array 排序后的数组
 */
function array_sort($proszarray, $prokeys, $prosort = SORT_DESC)
{
    $keysValue = array_column($proszarray, $prokeys);
    array_multisort($keysValue, $prosort, $proszarray);
    return $proszarray;
}

// 获取用户角色
function get_user_role($userId)
{
    $userInfo = db('member')->find($userId);
    if ($userInfo['shop_id'] > 0) {
        $role = "shop";
    }
    if ($userInfo['pid'] > 0) {
        $role = 'service';
    }
    if ($userInfo['shop_id'] == 0 && $userInfo['pid'] == 0) {
        $role = 'user';
    }
    return $role;
}

/**
 * 头像 url
 *
 * @param string $url
 * @param string $prefix
 * @param string $rule
 * @return string
 */
function head_img_url(?string $url, string $prefix = '', string $rule = ''):string
{
    if (empty($url)) {
        $url = 'https://global-shop.s3.ap-southeast-1.amazonaws.com/images/default-head-image.jpg'; // 默认头像
    }

    return url_format($url, $prefix, $rule);
}

/**
 * url格式化
 * @param string $url 需要格式化的url字符串
 * @param string $prefix url前缀
 * @param string $rule 使用第三方存储时，可传入图片处理规则
 * @return string 返回最终的url字符串
 */
function url_format($url, $prefix = '', $rule = '')
{
    if (empty($url)) {
        return '';
        // return 'https://s3.ap-southeast-1.amazonaws.com/global-shop/uploads/default.png';
        // return $prefix . '/uploads/default.jpg';
    }
    if (substr($url, 0, 4) == 'http') {
        return $url.$rule;
    } else {
        if($prefix){
            if(substr($url,0,2) == '//'){
                return $url;
            }elseif(substr($url,0,1) == '/'){
                return $prefix . $url;
            }else{
                return $prefix .'/'. $url;
            }
        }else{
            return $url;
        }
    }
}


function get_config_info($id)
{
    $res = Db::name('config')->where('id', $id)->field('ename,value,values')->cache(60)->find();
    return $res;
}

//获取配置信息
function get_config_value($ename)
{
    $res = Db::name('config')->where('ename', $ename)->cache(60)->value('value');
    return $res;
}

//手机号验证
function is_mobile($mobile)
{
    $rule   = '/^1(3|4|5|7|8)[0-9]\d{8}$/';
    $result = preg_match($rule, $mobile);
    if ($result) {
        return true;
    } else {
        return false;
    }
}

//支付方式
function get_pay_type($type)
{
    switch ($type) {
        case 1:
            $payType = '支付宝';
            break;
        case 2:
            $payType = '微信支付';
            break;
        case 3:
            $payType = '余额支付';
            break;
        case 4:
            $payType = '朋友代付';
            break;
        case 5:
            $payType = '银行卡支付';
            break;
        case 6:
            $payType = 'USDTTRC20支付';
            break;
        case 7:
            $payType = 'USDTERC20支付';
            break;
        default:
            $payType = '-';
            break;
    }
    return lang($payType);
}

function pwdEncrypt($pwd, $salt = '')
{
    if (!empty($salt)) {
        return md5($pwd . md5($salt));
    } else {
        return md5($pwd);
    }
}

function get_withdraw_type_name($type)
{
    switch ($type) {
        case 1:
            $typeNme = '余额提现';
            break;
        case 2:
            $typeNme = '佣金提现';
            break;
        default:
            $typeNme = '-';
            break;
    }
    return $typeNme;
}

function get_areas()
{

    $file = ROOT_PATH . '/public/static/admin/js/area/AreaNew.xml';
    $fileStr = file_get_contents($file);
    $areas = json_decode(json_encode(simplexml_load_string($fileStr)), true);
    if (!empty($areas['province'])) {
        foreach ($areas['province'] as $k => &$row) {
            if (0 < $k) {
                if (empty($row['city'][0])) {
                    $row['city'][0]['@attributes'] = $row['city']['@attributes'];
                    $row['city'][0]['county'] = $row['city']['county'];
                    unset($row['city']['@attributes']);
                    unset($row['city']['county']);
                }
            }
            else {
                unset($areas['province'][0]);
            }

            foreach ($row['city'] as $k1 => $v1) {
                if (empty($v1['county'][0])) {
                    $row['city'][$k1]['county'][0]['@attributes'] = $v1['county']['@attributes'];
                    unset($row['city'][$k1]['county']['@attributes']);
                }
            }
        }

        unset($row);
    }

    return $areas;
}

function ihttp_request($url, $data = null)
{
    $curl = curl_init();
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
    if (!empty($data)) {
        curl_setopt($curl, CURLOPT_POST, 1);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
    }
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
    $info = curl_exec($curl);
    curl_close($curl);
    return $info;
}

// 混淆手机号，中间5位用*代替
function mix_phone($phone){
    if(config('mix_phone')){
        if(strpos($phone,'@') !== false){
            $endindex = strpos($phone,'@');
            $startindex= $endindex -3;
            $phone = substr_replace($phone,"***",$startindex,3);
        }else{
            if(empty($phone)){
                $phone = "*****";
            }else{
                $phone = substr($phone,0,3)."*****".substr($phone,8);
            }
        }
        return $phone;
    }else{
        return $phone;
    }
}

function mix_email($email)
{
    if($email) {
        $endPos = strpos($email, '@');
        if ($endPos > 0) {
            $email = substr_replace($email, '*****', 1, $endPos-2);
        }
    }
    return $email;
}

// 过滤掉emoji表情
function filterEmoji($str)
{
    $str = preg_replace_callback(    //执行一个正则表达式搜索并且使用一个回调进行替换
        '/./u',
        function (array $match) {
            return strlen($match[0]) >= 4 ? '' : $match[0];
        },
        $str);
    return $str;
}


//查找字符串
function cut($begin,$end,$str){
    $b = mb_strpos($str,$begin) + mb_strlen($begin);
    $e = mb_strpos($str,$end,$b) - $b;
    return mb_substr($str,$b,$e);
}


//获取用户的ip
function getIP(){
    if(!empty($_SERVER["HTTP_CLIENT_IP"])){
        $cip = $_SERVER["HTTP_CLIENT_IP"];
    }
    elseif(!empty($_SERVER["HTTP_X_FORWARDED_FOR"])){
        $cip = $_SERVER["HTTP_X_FORWARDED_FOR"];
    }
    elseif(!empty($_SERVER["REMOTE_ADDR"])){
        $cip = $_SERVER["REMOTE_ADDR"];
    }
    else{
        $cip = "Unknown";
    }
    return $cip;
}


/**
 * 查看平台是否安装了某某插件
 */
function isplugin($name){
    $where['name'] = $name;
    $where['status'] = 1;
    $where['isclose'] = 1;
    $is_plugin = Db::name("plugin")->where($where)->find();
    if($is_plugin){
        return true;
    }else{
        return false;
    }
}


/**
 * 为用户添加平台消息
 */
function notification($title,$introduce,$content,$user_id,$type){
    $data['title'] = $title;
    $data['introduce'] = $introduce;
    $data['content'] = $content;
    $data['create_time'] = time();
    $data['type'] = $type;
    $data['status'] = 1;
    $data['edit_time'] = time();
    $data['user_id'] = $user_id;
    Db::name("notification")->insert($data);
}


/**
 * 模拟 http 请求
 * @param  String $url  请求网址
 * @param  Array  $data 数据
 */
function https_request($url, $data = null, $header = null){
    // curl 初始化
    $curl = curl_init();
    // curl 设置
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, FALSE);
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, FALSE);
    // 判断 $data get  or post
    if ( !empty($data) ) {
        curl_setopt($curl, CURLOPT_POST, 1);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
    }
    if(!empty($header)){
        $hd = [];
        foreach ($header as $k => $v) {
            $hd[] = $k . ':' . $v;
        }
        curl_setopt($curl, CURLOPT_HTTPHEADER, $hd);
    }
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
    // 执行
    $res = curl_exec($curl);
    curl_close($curl);
    return $res;
}

function getFormDate($seconds, $isString=true){
    $day = 0;
    $hour = 0;
    $minutes = 0;
    if($seconds>24*3600){
        $day = floor($seconds/(24*3600));
        $seconds = $seconds%(24*3600);
    }
    if($seconds>3600){
        $hour = floor($seconds/(3600));
        $seconds = $seconds%(3600);
    }
    if($seconds>60){
        $minutes = floor($seconds/(60));
        $seconds = $seconds%(60);
    }
    $date = "";
    if($day) $date .= $day.':';
    if($hour) $date .= $hour.':';
    if($minutes) $date .= $minutes.':';
    $date .= $seconds.'';
    if($isString){
        return $date;
    }else{
        return [
          'day' => $day,
          'hour' => $hour,
          'minutes' => $minutes,
          'seconds' => $seconds,
        ];
    }
}

function getGoodsLangName($goodsId,$langCode){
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

// 生成用户邀请码
if (!function_exists('createMemberInviteCode')) {
    function createMemberInviteCode(): string
    {
        $letters = 'ABCDEFGHJKLMNOPQRSTUVWXYZ';
        for ($i = 0; $i < 10; $i++) {
            $code = implode([
                $letters[mt_rand(0, strlen($letters) - 1)], $letters[mt_rand(0, strlen($letters) - 1)],
                rand(100000, 999999),
            ]);
            if ((int) Db::name('member')->where('recode', $code)->count() === 0) {
                return $code;
            }
        }
        throw new RuntimeException('Failed to generate unique code.');
    }
}

// 生成店铺邀请码
if (!function_exists('createShopInviteCode')) {
    function createShopInviteCode(): string
    {
        $letters = 'ABCDEFGHJKLMNOPQRSTUVWXYZ';
        for ($i = 0; $i < 10; $i++) {
            $code = implode([
                $letters[mt_rand(0, strlen($letters) - 1)], $letters[mt_rand(0, strlen($letters) - 1)],
                rand(100000, 999999),
            ]);
            if ((int) Db::name('shops')->where('recode', $code)->count() === 0) {
                return $code;
            }
        }
        throw new RuntimeException('Failed to generate unique code.');
    }
}

function getCateLangName($cateId,$langCode){
    $langId = Db::name('lang')->where('lang_code',$langCode)->value('id');
    if(!$langId){
        datamsg(400,'语种不存在');
    }
    $cate_name = Db::name('category_lang')->where(['cate_id'=>$cateId,'lang_id'=>$langId])->value('cate_name');
    if(!$cate_name){
        $cate_name = Db::name('category')->where('id',$cateId)->value('cate_name');
    }
    return $cate_name;
}


if (!function_exists('dd')) {
    function dd(...$vars)
    {
        if (!in_array(\PHP_SAPI, ['cli', 'phpdbg'], true) && !headers_sent()) {
            header('HTTP/1.1 500 Internal Server Error');
        }

        foreach ($vars as $v) {
            \Symfony\Component\VarDumper\VarDumper::dump($v);
        }
        exit(1);
    }
}

if (!function_exists('api_return')) {
    function api_return($data = [], $msg = 'success', $status = 200, array $headers = []): array
    {
//        if ($msg != 'success'){
//            $msg = lang($msg);
//        }
        $res = [
            'status' => 200,
            'mess' => $msg,
            'data' => $data,
        ];
        header('Content-Type: application/json');
        echo json_encode($res);
        die;
    }
}

if (!function_exists('api_throw')) {
    function api_throw($msg = 'error', $status = 400, $data = [])
    {
        $msg = lang($msg);
        $res = [
            'status' => $status,
            'mess' => $msg,
            'data' => $data,
        ];
        header('Content-Type: application/json');
        echo json_encode($res);
        die;
    }
}

function getExpressList($ps_num, $ps_company_code, $ps_phone)
{
    $express_list = [];
    if (strstr($ps_num, 'YF')) {
        $res = json_decode(https_request('https://api.fanoq.com/api/trackingInfo/search?code=' . $ps_num), true);
        foreach ($res['data']['info']['trackingInfo'] as $k => $item) {
            $express_list[$k]['dateTime'] = $item['planTime'];
            $express_list[$k]['message'] = $item['message'];
            $express_list[$k]['message'] = translateExpress($express_list[$k]['message']);
        }

    } else {
        $data['tracking_number'] = $ps_num;
        $data['courier_code'] = $ps_company_code;
        $data['tracking_postal_code'] = $ps_phone;
        $header['Content-Type'] = 'application/json';
        $header['Tracking-Api-Key'] = '13gd740m-gsnn-lsnx-4w9d-lweh2f552ym8';
        $list = json_decode(https_request('https://api.51Tracking.com/v4/trackings/get?tracking_numbers=' . $ps_num, [], $header), true);
        if ($list['data']['rejected'][0]['rejectedCode'] == 4102) {
            $res = json_decode(https_request('https://api.51Tracking.com/v4/trackings/create', json_encode($data), $header), true);
            if ($res['meta']['code'] == 200) {
                $list = json_decode(https_request('https://api.51Tracking.com/v4/trackings/get?tracking_numbers=' . $ps_num, [], $header), true);
            }
        }
        foreach ($list['data']['success'] as $val) {
            // if ($val['delivery_status'] == 'delivered') {
            foreach ($val['origin_info']['trackinfo'] as $k => $item) {
                $express_list[$k]['dateTime'] = date('Y-m-d H:i:s', strtotime($item['checkpoint_date']));
                $express_list[$k]['message'] = $item['tracking_detail'] . $item['location'];
                $express_list[$k]['message'] = $express_list[$k]['message'];
                $express_list[$k]['message'] = translateExpress($express_list[$k]['message']);
            }
            // }
        }
    }
    return $express_list;
}


/**
 * 越南手机号码验证   区号加电话号码，刚好10位
 * 一类以09开头号码为十位数，多属MOBIFONE网；一类以01开头，号码为十一位数，属Viettel网
 * 越南手机卡，目前有五个运营商，分别是：Viettel、VinaPhone、MobiFone、VIETNAMOBILE、GMOBILE_BEELINE
 * Viettel 运营商  号码区段：086 096 097 098 032 033   Vittel网络的0162、0163、0164、0165、0166、0167、0168、0169将对应降位为032、033、034、035、036、037、038、039。
 * VinaPhone 运营商   号码区段 ：091 094 081 082 083 084 085 088  VinaPhone网络的0123、0124、0125、0127、0129将对应降位为083、084、085、081、082。
 * MobiFone运营商  号码区段 ：089 090 093 070 076 077 078 079   MobiFone网络的0120、0121、0122、0126、0128将对应降位为070、079、077、076、078。
 * VIETNAMOBILE 运营商   Viet-namobile网络的0188、0186将对应降位为056、058
 * GMOBILE_BEELINE运营商  Gtel网络的0199将对应降位为059。
 *  在越南，无论是手机还是固定电话，手机号码都没有区号之分，可以直接拨打。如果在越南拨打该号码，其实际号码应该为01647091023，因为越南的手机号段以01或09开头，而在国际长途拨号时，0会被省略。
 * 如果要发送短信给越南的朋友，您可以直接使用+84作为开始，即+841647091023。这是因为国际短信发送时，会使用+号和国家代码来替代00，以确保全球范围内的兼容性
 * 自2016年3月1日起，越南所有11位数的手机号码将会缩短至10位数
 * 越南手机的10位数字(不能省去首位0)
 */
function vnPhoneCheck($phone)
{
//    if (strlen($phone) > 10 || strlen($phone) < 9) {
//        return false;
//    }
//    if (strlen($phone) == 9) {
//        $mode = "/^(3([2-9])|8([1-9])|7([0-9])|5([6-9])|9([0-8]))([0-9]{7})$/";
//        if (preg_match($mode, $phone, $arr)) {
//            return true;
//        } else {
//            return false;
//        }
//    } else {
//        if (substr($phone, 0, 1) != "0") {  //包含0才是10位数
//            return false;
//        }
//        $phone = substr($phone, 1);
//        $mode = "/^(3([2-9])|8([1-9])|7([0-9])|5([6-9])|9([0-8]))([0-9]{7})$/";
//        if (preg_match($mode, $phone, $arr)) {
//            return true;
//        } else {
//            return false;
//        }
//    }

    $mode = "/^0?[1-9]\d{8}$/";
    if (preg_match($mode, $phone, $arr)) {
        return true;
    } else {
        return false;
    }
}

/**
 * 美国电话号码手机验证
 * 固定10位  基本模式为 NXX - NXX - XXXX   “N” 代表 2 - 9 之间的数字，“X” 代表 0 - 9 之间的任意数字
 */
function usPhoneCheck($phone)
{
    if (strlen($phone) == 10) {
        $mode = "/^[2-9]\d{2}[2-9]\d{6}$/";
        if (preg_match($mode, $phone, $arr)) {
            return true;
        }else{
            return false;
        }
    } else {
        return false;
    }
}

/**
 * 验证电话，返回正确电话
 */
function phoneCheck($phone,$country_code){
    if ($country_code == '84') {  //越南
        if(preg_match('/^0?([1-9]\d{8})$/', $phone, $matchs)) {
            return $matchs[1];//不包括0的
        }else{
            return false;
        }
    }else{  //美国
        if(usPhoneCheck($phone)==false){
            return false;
        }else{
            return $phone;
        }
    }
}


function translateExpress($msg)
{
    $Words = [
        '/Đơn hàng đã ký nhận. Người ký nhận là/' => lang('Đơn hàng đã ký nhận. Người ký nhận là'),
        '/gọi khách hàng/' => lang('gọi khách hàng'),
        '/Nhân viên/' => lang('Nhân viên'),
        '/Bưu điện/' => lang('Bưu điện'),
        '/Hàng đã được chuyển đến/' => lang('Hàng đã được chuyển đến'),
        '/Bưu cục/' => lang('Bưu cục'),
        '/đang chuyển hàng đến/' => lang('đang chuyển hàng đến'),
        '/đã nhận hàng/' => lang('đã nhận hàng'),
        '/SĐT nhân viên nhận hàng/'=> lang('SĐT nhân viên nhận hàng'),
        '/của bưu cục/'=> lang('của bưu cục'),
        '/thời lượng gọi/'=> lang('thời lượng gọi'),
        '/khách hàng không nghe máy/'=> lang('khách hàng không nghe máy'),
        '/Đi khỏi bưu cục/'=> lang('Đi khỏi bưu cục'),
        '/Giao thành công/'=> lang('Giao thành công'),
        '/Giao bưu tá đi phát/'=> lang('Giao bưu tá đi phát'),
        '/Chấp nhận gửi/'=> lang('Chấp nhận gửi'),
        '/已发出/'=> lang('已发出'),
    ];
    $wordLang = preg_replace(array_keys($Words), array_values($Words), $msg);
    return $wordLang;
}

//固定按照越南货币，不考虑美元，切换语言也按照越南货币
function display_currency_html($amount): string
{
    return  vnd_format($amount);
}


function vnd_format($amount): string
{
    if (!is_numeric($amount)) {
        return '₫ -';
    }
    try {
        $money = vndFactory()->create((float)abs($amount));
        $format = $money->currency()->symbol() . $money->format();
        return $amount < 0 ? '-' . $format : $format;
    } catch (\Exception $e) {
        return '₫ -';
    }
}

/**
 * 获取金额 工厂
 * @return \app\Service\Money\MoneyFactory
 * @throws RuntimeException
 */
function vndFactory(): \app\Service\Money\VND\Factory
{
    try {
        return \app\Service\Money\VND\Factory::instance();
    } catch (\RuntimeException $e) {
        think\Log::error($e);
        throw $e;
    }
}

function truncateString($str, $maxLength, $ellipsis = '...') {
    if (mb_strlen($str, 'UTF-8') > $maxLength) {
        return mb_substr($str, 0, $maxLength, 'UTF-8') . $ellipsis;
    }
    return $str;
}

function removeEmoji($string) {
    // 匹配更全面的 Emoji 范围
    $regex = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u';
    return preg_replace($regex, '', $string);
}

function removeSymbols($string) {
     // 过滤掉其他符号和图片等
    $regex = '/[\x{1F300}-\x{1F5FF}]/u';
    return preg_replace($regex, '', $string);
}

function removeOthers($string) {
    // 过滤掉其他特殊符号
    $regex = '/[\x{1F300}-\x{1F5FF}]/u';
    return preg_replace($regex, '', $string);
}

function removeMisc($string) {
    // 过滤掉部分Unicode符号
    $regex = '/[\x{2600}-\x{26FF}]/u';
    return preg_replace($regex, '', $string);
}

function mysqlSpecialLikeStr($keyword)
{
    //转义mysql特殊字符
    $keyword = str_replace('\\', "\\\\", $keyword);
    $keyword = str_replace('%', '\%', $keyword);
    $keyword = str_replace('_', '\_', $keyword);
    $keyword = str_replace('"', '\"', $keyword);
    $keyword = str_replace("'", "\'", $keyword);
    return $keyword;
}

function checkMysqlSpecialLikeStr($keyword)
{
    if (strpos($keyword, '%') !== false || strpos($keyword, '\\') !== false  ||  strpos($keyword, '_') !== false  ) {
        return true;
    }
    if (strpos($keyword, '"') !== false || strpos($keyword, "'") !== false){
        return true;
    }
    return false;
}

function removeEmojiutf8mb4($string) {
    // 匹配更全面的 Emoji 范围
    $regex = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{1F900}-\x{1F9FF}\x{1FA70}-\x{1FAFF}]/u';
    return preg_replace($regex, '', $string);
}

//整数分成几块小数位如何处理
function decimalDeal($price, $num)
{
    $decimal = $price - intval($price);
    if ($decimal > 1 / $num) {
        return floor($price);
    } else {
        return ceil($price);
    }
}

function image()
{

}

if (!function_exists('generateOrderNumber')){
    /*
     * 通用订单号生成方法
     */
    function generateOrderNumber($prefix = '') {
        // 第一部分：2位随机数（00-99）
        $random1 = str_pad(mt_rand(0, 99), 2, '0', STR_PAD_LEFT);

        // 第二部分：10位时间戳（精确到秒）
        $timestamp = time(); // 当前Unix时间戳（10位）

        // 第三部分：4位随机数（0000-9999）
        $random2 = str_pad(mt_rand(0, 9999), 4, '0', STR_PAD_LEFT);

        return $prefix . $random1 . $timestamp . $random2;
    }
}