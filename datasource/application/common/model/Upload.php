<?php

namespace app\common\model;

use think\Model;
use Aws\S3\S3Client;
use Aws\S3\Exception\S3Exception;
use Aws\Credentials\Credentials;


class Upload extends Model
{
    private $configCateId = 17; // 第三方存储 参数分类ID
    private $videoMaxSize = 31457280; //30M
    private $videoType    = array('mp4', 'avi', 'rmvb', 'mkv');
    private $imageMaxSize = 10485760;  //10M  10485760
    private $imageType    = array('jpg','jpeg','gif','png');
    private $fileType     = ['wgt'];
    private $fileMaxSize  = 52428800; //50M
    public  $webUrl;

    private $bucket;
    private $ACCESS_KEY;
    private $SECRET_KEY;
    private $region;

    protected function initialize()
    {
        //设置访问参数
        $this->bucket     = 'global-shop';
        $this->ACCESS_KEY = 'AKIAZIZQJG2CT462FH4B';
        $this->SECRET_KEY = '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';
        $this->region     = 'ap-southeast-1';
        $this->webUrl     = 'https://global-shop.s3.ap-southeast-1.amazonaws.com/';
    }

    /**
     * @func 图片上传
     * @param $file 图片对象
     * @param $mkdirname 图片存放的目录
     * @param $maxNum最多上传图片的数量
     * @return array|string 返回上传图片的路径
     */
    public function uploadPic($file,$mkdirname='')
    {
        if (empty($file)) {
            return array('status' => 400, 'mess' => '请上传图片');
        }

        if(empty($mkdirname)){
            $mkdirname =  input('post.name', 'pic');
        }
        $uploadFolder = 'uploads/' . $mkdirname . '/'; // 上传文件路径
        $rule         = ['size' => $this->imageMaxSize, 'ext' => $this->imageType];

        $maxNum = 9;  //最大上传图片数量

        //验证及初始化S3存储桶
        $credentials = new Credentials($this->ACCESS_KEY,$this->SECRET_KEY);
        $s3Client = new S3Client([
            'credentials' => $credentials,
            'version' => 'latest',
            'region' => $this->region,
            'http' => ['verify' => false],
            "use_path_style_endpoint"=>true
        ]);

        if (is_array($file)) { // 多图片上传
            if (count($file) >= $maxNum) {
                datamsg(400, '最多上传' . $maxNum . '张图片');
            }
            $picArr = [];
            foreach ($file as $k => $v) {
                $checkFile = $file[$k]->check($rule);
                if ($checkFile !== true) {
                    return array('status' => 400, 'mess' => $file[$k]->getError());
                }
                try {
                    if ($file[$k]) {
                        //上传文件到服务器
                        $info = $file[$k]->move(ROOT_PATH . 'public/' . $uploadFolder);
                        //服务器文件地址
                        $filePath = ROOT_PATH . 'public/' . $uploadFolder.$info->getSaveName();
                        //文件后缀
                        $extension = strtolower(pathinfo($file[$k]->getInfo('name'), PATHINFO_EXTENSION));
                        //S3存储桶的文件地址
                        $keyName   = $uploadFolder . date('Ymd') . '/' . md5(uniqid(microtime(true), true)) . '.' . $extension;
                        //上传文件到S3存储桶
                        $re = $s3Client->putObject([
                            'Bucket' => $this->bucket,
                            'Key' => $keyName,
                            'SourceFile' => $filePath,
                        ]);
                        if ($re['@metadata']['statusCode'] != 200) {
                            return array('status' => 400, 'mess' => '上传失败', 'data' => '');
                        }
                        $data[] = array(
                            'path'      => $re['@metadata']['effectiveUri'],
                            'full_path' => $re['@metadata']['effectiveUri']
                        );
                        //文件上传到S3存储桶后，删除服务器本地文件
                        unlink($filePath);
                        unset($fileInfo);
                        unset($result);
                    } else {
                        return array('status' => 400, 'mess' => '读取不到上传文件，上传失败', 'data' => '');
                    }
                } catch (S3Exception $e) {
                    //出错时打印错误消息
                    echo $e->getMessage() . PHP_EOL;
                }
            }
            return array('status' => 200, 'mess' => '上传成功', 'data' => $data);
        } else {
            // 单图片上传
            $checkFile = $file->check($rule);
            if ($checkFile !== true) {
                return array('status' => 400, 'mess' => $file->getError());
            }
            try {
                if ($file) {
                    //上传文件到服务器
                    $info = $file->move(ROOT_PATH . 'public/' . $uploadFolder);
                    //服务器文件地址
                    $filePath = ROOT_PATH . 'public/' . $uploadFolder.$info->getSaveName(); // 本地文件地址
                    //文件后缀
                    $extension = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
                    //S3存储桶的文件地址
                    $keyName   = $uploadFolder . date('Ymd') . '/' . md5(uniqid(microtime(true), true)) . '.' . $extension;
                    //上传文件到S3存储桶
                    $re = $s3Client->putObject([
                        'Bucket' => $this->bucket,
                        'Key' => $keyName,
                        'SourceFile' => $filePath,
                    ]);
                    if ($re['@metadata']['statusCode'] != 200) {
                        return array('status' => 400, 'mess' => '上传失败', 'data' => '');
                    }
                    $data = array(
                        'path'      => $re['@metadata']['effectiveUri'],
                        'full_path' => $re['@metadata']['effectiveUri']
                    );
                    //文件上传到S3存储桶后，删除服务器本地文件
                    unlink($filePath);
                    unset($fileInfo);
                    unset($result);
                    return array('status' => 200, 'mess' => '上传成功', 'data' => $data);
                } else {
                    return array('status' => 400, 'mess' => '读取不到上传文件，上传失败', 'data' => '');
                }
            } catch (S3Exception $e) {
                //出错时打印错误消息
                echo $e->getMessage() . PHP_EOL;
            }
        }
    }


    public function uploadVideo($file){

        $uploadFolder = 'uploads/' . input('post.name', 'video') . '/'; // 上传文件路径
        $rule         = ['size' => $this->videoMaxSize, 'ext' => $this->videoType];

        $checkFile = $file->check($rule);
        if ($checkFile !== true) {
            return array('status' => 400, 'mess' => $file->getError());
        }

        //验证及初始化S3存储桶
        $credentials = new Credentials($this->ACCESS_KEY,$this->SECRET_KEY);
        $s3Client = new S3Client([
            'credentials' => $credentials,
            'version' => 'latest',
            'region' => $this->region,
            'http' => ['verify' => false],
            "use_path_style_endpoint"=>true
        ]);

        try {
            if ($file) {
                //上传文件到服务器
                $info = $file->move(ROOT_PATH . 'public' . $uploadFolder);
                //服务器文件路径
                $filePath = ROOT_PATH . 'public/' . $uploadFolder.$info->getSaveName(); // 本地文件地址
                //获取文件后缀
                $extension = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
                //S3存储桶的文件路径
                $keyName = $uploadFolder . date('Ymd') . '/' . md5(uniqid(microtime(true), true)) . '.' . $extension;
                //上传文件到S3存储桶
                $re = $s3Client->putObject([
                    'Bucket' => $this->bucket,
                    'Key' => $keyName,
                    'SourceFile' => $filePath,
                ]);
                if ($re['@metadata']['statusCode'] != 200) {
                    return array('status' => 400, 'mess' => '上传失败', 'data' => '');
                }
                $data = array(
                    'path'      => $re['@metadata']['effectiveUri'],
                    'full_path' => $re['@metadata']['effectiveUri']
                );
                //文件上传到S3存储桶后，删除服务器本地文件
                unlink($filePath);
                return array('status' => 200, 'mess' => '上传成功', 'data' => $data);
            } else {
                return array('status' => 400, 'mess' => '读取不到上传文件，上传失败');
            }
        } catch (\Exception $e) {
            return array('status' => 400, 'mess' => '上传失败，' . $e->getMessage());
        }
    }

    public function listObjects($prefix){
        //验证及初始化S3存储桶
        $credentials = new Credentials($this->ACCESS_KEY,$this->SECRET_KEY);
        $s3Client = new S3Client([
            'credentials' => $credentials,
            'version' => 'latest',
            'region' => 'ap-northeast-1',
            'http' => ['verify' => false],
            "use_path_style_endpoint"=>true
        ]);
        $re = $s3Client->listObjects([
            'Bucket' => 'live-records-videos-1',
            'Prefix' => $prefix, //'ivs/v1/637367039621/wDiLbpTtX78F/2024/9/5/14/21/',
            'MaxKeys' => 1,
        ]);
        return $re;
    }

    public function uploadFile($file)
    {
        if (empty($file)) {
            return array('status' => 400, 'mess' => '请上传文件');
        }

        $mkdirname    =  input('post.name', 'file');
        $uploadFolder = 'uploads/' . $mkdirname . '/'; // 上传文件路径
        $rule         = ['size' => $this->fileMaxSize, 'ext' => $this->fileType];

        //验证及初始化S3存储桶
        $credentials = new Credentials($this->ACCESS_KEY,$this->SECRET_KEY);
        $s3Client = new S3Client([
            'credentials' => $credentials,
            'version' => 'latest',
            'region' => $this->region,
            'http' => ['verify' => false],
            "use_path_style_endpoint"=>true
        ]);

        // 单图片上传
        $checkFile = $file->check($rule);
        if ($checkFile !== true) {
            return array('status' => 400, 'mess' => $file->getError());
        }
        try {
            if ($file) {
                //上传文件到服务器
                $info = $file->move(ROOT_PATH . 'public/' . $uploadFolder);
                //服务器文件地址
                $filePath = ROOT_PATH . 'public/' . $uploadFolder.$info->getSaveName(); // 本地文件地址
                //文件后缀
                $extension = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
                //S3存储桶的文件地址
                $keyName   = $uploadFolder . date('Ymd') . '/' . md5(uniqid(microtime(true), true)) . '.' . $extension;
                //上传文件到S3存储桶
                $re = $s3Client->putObject([
                    'Bucket' => $this->bucket,
                    'Key' => $keyName,
                    'SourceFile' => $filePath,
                ]);
                if ($re['@metadata']['statusCode'] != 200) {
                    return array('status' => 400, 'mess' => '上传失败', 'data' => '');
                }
                $data = array(
                    'path'      => $re['@metadata']['effectiveUri'],
                    'full_path' => $re['@metadata']['effectiveUri']
                );
                //文件上传到S3存储桶后，删除服务器本地文件
                unlink($filePath);
                unset($fileInfo);
                unset($result);
                return array('status' => 200, 'mess' => '上传成功', 'data' => $data);
            } else {
                return array('status' => 400, 'mess' => '读取不到上传文件，上传失败', 'data' => '');
            }
        } catch (S3Exception $e) {
            //出错时打印错误消息
            echo $e->getMessage() . PHP_EOL;
        }
    }
}
