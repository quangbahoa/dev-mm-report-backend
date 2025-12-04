<?php

namespace app\api\controller;

use app\api\model\Goods as GoodsModel;
use app\api\model\GoodsOption;
use app\api\model\GoodsSpecItem as GoodsSpecItemModel;
use app\api\model\Shops as ShopModel;
use app\Service\ConfigService;
use app\Service\LockService;
use app\Service\LotteryService;
use think\Db;

class Lottery extends Common
{
    public function prizeList()
    {
        $list = LotteryService::getPrizes();
        api_return($list);
    }

    public function lottery()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $user_id = $tokenRes['user_id'] ? $tokenRes['user_id'] : 0;
        }
        $lock_key = 'lottery:' . $user_id;
        LockService::checkLock($lock_key, 1);

        // 查询用户抽奖信息
        $lottery_count = LotteryService::getUserLotteryCount($user_id);

        // 检查是否有抽奖机会
        if ($lottery_count <= 0) {
            api_throw('Số lần quay thưởng đã hết.');
        }

        // 获取奖项和概率
        $prizes = LotteryService::getPrizesWithProbability();
        $prize  = LotteryService::getRandomPrize($prizes);

        // 减少用户抽奖次数
        Db::name('lottery')->where('user_id', $user_id)->setDec('lottery_count');

        // 生成折扣，限时10分钟
        $discount_valid_until = time() + 10 * 60;
        Db::name('discounts')->insert([
            'user_id'     => $user_id,
            'prize_id'    => $prize['id'],
            'valid_until' => $discount_valid_until,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
        api_return([
            'name'                => $prize['prize_name'],
            'discount_percentage' => $prize['discount_percentage'],
        ], 'Rút thăm may mắn thành công');
    }

    public function getConfig()
    {
        $user_id = 0;
        $token = input('token');
        if ($token != ''){
            $tokenRes = $this->checkToken();
            if ($tokenRes['status'] == 400) {
                datamsg(400, $tokenRes['mess'], $tokenRes['data']);
            }
            $user_id = $tokenRes['user_id'];
        }

        api_return([
            'start_time'    => ConfigService::getAdminConfig('lottery_start_time'),
            'end_time'      => ConfigService::getAdminConfig('lottery_end_time'),
            'description'   => ConfigService::getAdminConfig('lottery_description'),
            'lottery_count' => LotteryService::getUserLotteryCount($user_id),
            'prize'         => LotteryService::getUserPrizeCanNull($user_id),
        ]);
    }

    public function discountList()
    {
        $list = [
            "sa****  trúng Giảm giá 70%",
            "zg****  trúng Giảm giá 70%",
            "xq****  trúng Voucher 100K",
            "yv****  trúng Voucher 50K",
            "pa****  trúng Giảm giá 80%",
            "qk****  trúng Voucher 50K",
            "wq****  trúng Voucher 50K",
            "zr****  trúng Giảm giá 90%",
            "yi****  trúng Giảm giá 90%",
            "xj****  trúng Giảm giá 90%",
            "ku****  trúng Voucher 50K",
            "jw****  trúng Giảm giá 90%",
            "th****  trúng Giảm giá 80%",
            "mz****  trúng Voucher 100K",
            "vz****  trúng Voucher 100K",
            "af****  trúng Voucher 100K",
            "yj****  trúng Giảm giá 80%",
            "fo****  trúng Giảm giá 70%",
            "wv****  trúng Voucher 100K",
            "qo****  trúng Giảm giá 80%",
            "jz****  trúng Giảm giá 70%",
            "ra****  trúng Giảm giá 90%",
            "zv****  trúng Giảm giá 80%",
            "na****  trúng Voucher 50K",
            "xg****  trúng Voucher 100K",
            "fo****  trúng Giảm giá 80%",
            "yf****  trúng Voucher 100K",
            "eo****  trúng Voucher 50K",
            "ci****  trúng Giảm giá 80%",
            "ku****  trúng Giảm giá 80%",
            "vq****  trúng Giảm giá 80%",
            "jz****  trúng Voucher 100K",
            "zr****  trúng Voucher 50K",
            "qo****  trúng Voucher 50K",
            "pa****  trúng Voucher 50K",
            "zv****  trúng Voucher 100K",
            "wv****  trúng Giảm giá 70%",
            "xw****  trúng Giảm giá 70%",
            "qk****  trúng Giảm giá 80%",
            "mz****  trúng Giảm giá 90%",
            "zq****  trúng Voucher 50K",
            "af****  trúng Giảm giá 70%",
            "yi****  trúng Giảm giá 80%",
            "xj****  trúng Giảm giá 70%",
            "vz****  trúng Giảm giá 80%",
            "th****  trúng Voucher 50K",
            "wz****  trúng Voucher 100K",
            "zj****  trúng Giảm giá 80%",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Giảm giá 70%",
            "zg****  trúng Giảm giá 80%",
            "sa****  trúng Giảm giá 70%",
            "yv****  trúng Giảm giá 70%",
            "yj****  trúng Giảm giá 70%",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Voucher 100K",
            "wq****  trúng Voucher 50K",
            "na****  trúng Voucher 50K",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Giảm giá 80%",
            "yf****  trúng Giảm giá 70%",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Voucher 50K",
            "vq****  trúng Voucher 50K",
            "jz****  trúng Giảm giá 80%",
            "zr****  trúng Voucher 100K",
            "qo****  trúng Voucher 100K",
            "pa****  trúng Voucher 50K",
            "zv****  trúng Voucher 100K",
            "wv****  trúng Giảm giá 70%",
            "xw****  trúng Voucher 50K",
            "qk****  trúng Voucher 50K",
            "mz****  trúng Giảm giá 90%",
            "zq****  trúng Giảm giá 70%",
            "af****  trúng Voucher 50K",
            "yi****  trúng Giảm giá 80%",
            "xj****  trúng Giảm giá 90%",
            "vz****  trúng Giảm giá 80%",
            "th****  trúng Giảm giá 80%",
            "wz****  trúng Voucher 100K",
            "zj****  trúng Voucher 100K",
            "ra****  trúng Giảm giá 90%",
            "yq****  trúng Voucher 100K",
            "zg****  trúng Giảm giá 90%",
            "sa****  trúng Giảm giá 90%",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Voucher 50K",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Giảm giá 70%",
            "wq****  trúng Voucher 50K",
            "na****  trúng Giảm giá 80%",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Voucher 100K",
            "yf****  trúng Voucher 100K",
            "eo****  trúng Giảm giá 90%",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Giảm giá 70%",
            "vq****  trúng Giảm giá 70%",
            "jz****  trúng Giảm giá 90%",
            "zr****  trúng Giảm giá 80%",
            "qo****  trúng Giảm giá 80%",
            "pa****  trúng Giảm giá 90%",
            "zv****  trúng Voucher 50K",
            "wv****  trúng Voucher 50K",
            "xw****  trúng Giảm giá 80%",
            "qk****  trúng Giảm giá 90%",
            "mz****  trúng Giảm giá 70%",
            "zq****  trúng Voucher 50K",
            "af****  trúng Voucher 100K",
            "yi****  trúng Voucher 50K",
            "xj****  trúng Giảm giá 70%",
            "vz****  trúng Giảm giá 80%",
            "th****  trúng Giảm giá 70%",
            "wz****  trúng Giảm giá 80%",
            "zj****  trúng Voucher 50K",
            "ra****  trúng Giảm giá 70%",
            "yq****  trúng Giảm giá 90%",
            "zg****  trúng Voucher 100K",
            "sa****  trúng Giảm giá 70%",
            "yv****  trúng Voucher 50K",
            "yj****  trúng Voucher 100K",
            "qy****  trúng Voucher 50K",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Voucher 100K",
            "na****  trúng Giảm giá 90%",
            "xg****  trúng Giảm giá 80%",
            "fo****  trúng Voucher 100K",
            "yf****  trúng Giảm giá 80%",
            "eo****  trúng Voucher 50K",
            "ci****  trúng Giảm giá 90%",
            "ku****  trúng Giảm giá 90%",
            "vq****  trúng Voucher 100K",
            "jz****  trúng Giảm giá 80%",
            "zr****  trúng Giảm giá 90%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Giảm giá 80%",
            "zv****  trúng Voucher 100K",
            "wv****  trúng Giảm giá 80%",
            "xw****  trúng Giảm giá 70%",
            "qk****  trúng Giảm giá 90%",
            "mz****  trúng Voucher 50K",
            "zq****  trúng Voucher 100K",
            "af****  trúng Voucher 50K",
            "yi****  trúng Voucher 50K",
            "xj****  trúng Giảm giá 90%",
            "vz****  trúng Voucher 100K",
            "th****  trúng Giảm giá 80%",
            "wz****  trúng Giảm giá 70%",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Voucher 100K",
            "yq****  trúng Giảm giá 70%",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Giảm giá 80%",
            "yv****  trúng Giảm giá 80%",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Giảm giá 80%",
            "xu****  trúng Voucher 100K",
            "wq****  trúng Voucher 50K",
            "na****  trúng Giảm giá 80%",
            "xg****  trúng Giảm giá 70%",
            "fo****  trúng Giảm giá 90%",
            "yf****  trúng Giảm giá 70%",
            "eo****  trúng Giảm giá 90%",
            "ci****  trúng Giảm giá 70%",
            "ku****  trúng Giảm giá 70%",
            "vq****  trúng Voucher 100K",
            "jz****  trúng Voucher 100K",
            "zr****  trúng Giảm giá 90%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Voucher 50K",
            "xw****  trúng Voucher 100K",
            "qk****  trúng Giảm giá 80%",
            "mz****  trúng Giảm giá 90%",
            "zq****  trúng Giảm giá 80%",
            "af****  trúng Giảm giá 80%",
            "yi****  trúng Voucher 100K",
            "xj****  trúng Giảm giá 90%",
            "vz****  trúng Giảm giá 80%",
            "th****  trúng Giảm giá 80%",
            "wz****  trúng Giảm giá 80%",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Voucher 100K",
            "yq****  trúng Giảm giá 70%",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Voucher 50K",
            "yv****  trúng Voucher 100K",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Giảm giá 90%",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Voucher 50K",
            "na****  trúng Voucher 50K",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Voucher 100K",
            "yf****  trúng Giảm giá 90%",
            "eo****  trúng Giảm giá 90%",
            "ci****  trúng Voucher 50K",
            "ku****  trúng Voucher 100K",
            "vq****  trúng Giảm giá 80%",
            "jz****  trúng Giảm giá 80%",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Voucher 50K",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Voucher 100K",
            "xw****  trúng Giảm giá 70%",
            "qk****  trúng Voucher 100K",
            "mz****  trúng Giảm giá 70%",
            "zq****  trúng Voucher 100K",
            "af****  trúng Giảm giá 90%",
            "yi****  trúng Giảm giá 90%",
            "xj****  trúng Giảm giá 70%",
            "vz****  trúng Giảm giá 90%",
            "th****  trúng Voucher 100K",
            "wz****  trúng Giảm giá 80%",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Voucher 50K",
            "zg****  trúng Voucher 100K",
            "sa****  trúng Giảm giá 70%",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Voucher 100K",
            "wq****  trúng Giảm giá 70%",
            "na****  trúng Giảm giá 80%",
            "xg****  trúng Voucher 100K",
            "fo****  trúng Giảm giá 80%",
            "yf****  trúng Giảm giá 90%",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Voucher 50K",
            "ku****  trúng Giảm giá 70%",
            "vq****  trúng Voucher 100K",
            "jz****  trúng Giảm giá 70%",
            "zr****  trúng Giảm giá 80%",
            "qo****  trúng Voucher 50K",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Voucher 100K",
            "xw****  trúng Giảm giá 80%",
            "qk****  trúng Voucher 50K",
            "mz****  trúng Voucher 50K",
            "zq****  trúng Voucher 50K",
            "af****  trúng Giảm giá 90%",
            "yi****  trúng Giảm giá 70%",
            "xj****  trúng Giảm giá 70%",
            "vz****  trúng Voucher 100K",
            "th****  trúng Giảm giá 90%",
            "wz****  trúng Giảm giá 80%",
            "zj****  trúng Giảm giá 90%",
            "ra****  trúng Giảm giá 90%",
            "yq****  trúng Voucher 50K",
            "zg****  trúng Voucher 50K",
            "sa****  trúng Giảm giá 70%",
            "yv****  trúng Voucher 100K",
            "yj****  trúng Voucher 50K",
            "qy****  trúng Giảm giá 80%",
            "xu****  trúng Giảm giá 80%",
            "wq****  trúng Voucher 50K",
            "na****  trúng Giảm giá 90%",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Voucher 50K",
            "yf****  trúng Giảm giá 90%",
            "eo****  trúng Voucher 50K",
            "ci****  trúng Giảm giá 70%",
            "ku****  trúng Giảm giá 90%",
            "vq****  trúng Voucher 50K",
            "jz****  trúng Voucher 50K",
            "zr****  trúng Voucher 100K",
            "qo****  trúng Voucher 100K",
            "pa****  trúng Giảm giá 90%",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Giảm giá 90%",
            "xw****  trúng Voucher 100K",
            "qk****  trúng Voucher 50K",
            "mz****  trúng Voucher 100K",
            "zq****  trúng Giảm giá 90%",
            "af****  trúng Voucher 100K",
            "yi****  trúng Giảm giá 80%",
            "xj****  trúng Giảm giá 80%",
            "vz****  trúng Giảm giá 90%",
            "th****  trúng Giảm giá 70%",
            "wz****  trúng Giảm giá 70%",
            "zj****  trúng Giảm giá 80%",
            "ra****  trúng Giảm giá 70%",
            "yq****  trúng Voucher 50K",
            "zg****  trúng Voucher 100K",
            "sa****  trúng Giảm giá 90%",
            "yv****  trúng Giảm giá 70%",
            "yj****  trúng Giảm giá 80%",
            "qy****  trúng Giảm giá 70%",
            "xu****  trúng Giảm giá 70%",
            "wq****  trúng Voucher 100K",
            "na****  trúng Giảm giá 70%",
            "xg****  trúng Giảm giá 70%",
            "fo****  trúng Giảm giá 80%",
            "yf****  trúng Voucher 100K",
            "eo****  trúng Giảm giá 70%",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Giảm giá 90%",
            "vq****  trúng Voucher 100K",
            "jz****  trúng Giảm giá 70%",
            "zr****  trúng Voucher 100K",
            "qo****  trúng Giảm giá 90%",
            "pa****  trúng Voucher 50K",
            "zv****  trúng Giảm giá 80%",
            "wv****  trúng Giảm giá 90%",
            "xw****  trúng Giảm giá 90%",
            "qk****  trúng Giảm giá 80%",
            "mz****  trúng Giảm giá 80%",
            "zq****  trúng Giảm giá 70%",
            "af****  trúng Giảm giá 80%",
            "yi****  trúng Giảm giá 90%",
            "xj****  trúng Voucher 100K",
            "vz****  trúng Voucher 100K",
            "th****  trúng Voucher 50K",
            "wz****  trúng Giảm giá 90%",
            "zj****  trúng Voucher 100K",
            "ra****  trúng Giảm giá 90%",
            "yq****  trúng Giảm giá 80%",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Giảm giá 70%",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Giảm giá 80%",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Voucher 50K",
            "na****  trúng Giảm giá 70%",
            "xg****  trúng Voucher 100K",
            "fo****  trúng Giảm giá 90%",
            "yf****  trúng Giảm giá 80%",
            "eo****  trúng Giảm giá 70%",
            "ci****  trúng Giảm giá 80%",
            "ku****  trúng Giảm giá 80%",
            "vq****  trúng Giảm giá 80%",
            "jz****  trúng Giảm giá 90%",
            "zr****  trúng Voucher 50K",
            "qo****  trúng Voucher 50K",
            "pa****  trúng Giảm giá 80%",
            "zv****  trúng Giảm giá 80%",
            "wv****  trúng Voucher 100K",
            "xw****  trúng Giảm giá 70%",
            "qk****  trúng Giảm giá 70%",
            "mz****  trúng Giảm giá 70%",
            "zq****  trúng Voucher 50K",
            "af****  trúng Giảm giá 70%",
            "yi****  trúng Voucher 50K",
            "xj****  trúng Voucher 50K",
            "vz****  trúng Giảm giá 80%",
            "th****  trúng Giảm giá 80%",
            "wz****  trúng Giảm giá 70%",
            "zj****  trúng Voucher 50K",
            "ra****  trúng Giảm giá 70%",
            "yq****  trúng Voucher 50K",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Giảm giá 80%",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Giảm giá 70%",
            "qy****  trúng Giảm giá 80%",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Giảm giá 70%",
            "na****  trúng Voucher 50K",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Giảm giá 80%",
            "yf****  trúng Giảm giá 80%",
            "eo****  trúng Giảm giá 80%",
            "ci****  trúng Giảm giá 70%",
            "ku****  trúng Giảm giá 70%",
            "vq****  trúng Voucher 50K",
            "jz****  trúng Voucher 100K",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Voucher 100K",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Giảm giá 70%",
            "xw****  trúng Giảm giá 80%",
            "qk****  trúng Giảm giá 90%",
            "mz****  trúng Voucher 100K",
            "zq****  trúng Giảm giá 70%",
            "af****  trúng Giảm giá 90%",
            "yi****  trúng Voucher 100K",
            "xj****  trúng Voucher 100K",
            "vz****  trúng Giảm giá 90%",
            "th****  trúng Giảm giá 70%",
            "wz****  trúng Voucher 50K",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Voucher 50K",
            "zg****  trúng Voucher 100K",
            "sa****  trúng Giảm giá 90%",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Giảm giá 80%",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Giảm giá 70%",
            "wq****  trúng Giảm giá 90%",
            "na****  trúng Voucher 50K",
            "xg****  trúng Voucher 50K",
            "fo****  trúng Voucher 100K",
            "yf****  trúng Voucher 50K",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Giảm giá 80%",
            "ku****  trúng Giảm giá 80%",
            "vq****  trúng Voucher 100K",
            "jz****  trúng Giảm giá 70%",
            "zr****  trúng Voucher 100K",
            "qo****  trúng Voucher 50K",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Voucher 100K",
            "wv****  trúng Giảm giá 90%",
            "xw****  trúng Voucher 100K",
            "qk****  trúng Giảm giá 90%",
            "mz****  trúng Giảm giá 90%",
            "zq****  trúng Giảm giá 80%",
            "af****  trúng Giảm giá 70%",
            "yi****  trúng Voucher 50K",
            "xj****  trúng Giảm giá 70%",
            "vz****  trúng Giảm giá 90%",
            "th****  trúng Giảm giá 90%",
            "wz****  trúng Giảm giá 80%",
            "zj****  trúng Giảm giá 90%",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Voucher 100K",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Giảm giá 70%",
            "yv****  trúng Voucher 100K",
            "yj****  trúng Giảm giá 70%",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Giảm giá 70%",
            "na****  trúng Voucher 50K",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Giảm giá 70%",
            "yf****  trúng Voucher 50K",
            "eo****  trúng Giảm giá 80%",
            "ci****  trúng Giảm giá 80%",
            "ku****  trúng Voucher 100K",
            "vq****  trúng Giảm giá 80%",
            "jz****  trúng Giảm giá 90%",
            "zr****  trúng Voucher 50K",
            "qo****  trúng Giảm giá 80%",
            "pa****  trúng Giảm giá 90%",
            "zv****  trúng Giảm giá 90%",
            "wv****  trúng Voucher 50K",
            "xw****  trúng Voucher 100K",
            "qk****  trúng Giảm giá 90%",
            "mz****  trúng Voucher 50K",
            "zq****  trúng Giảm giá 70%",
            "af****  trúng Giảm giá 70%",
            "yi****  trúng Giảm giá 90%",
            "xj****  trúng Giảm giá 70%",
            "vz****  trúng Giảm giá 80%",
            "th****  trúng Giảm giá 90%",
            "wz****  trúng Giảm giá 70%",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Giảm giá 70%",
            "yq****  trúng Voucher 50K",
            "zg****  trúng Giảm giá 80%",
            "sa****  trúng Voucher 100K",
            "yv****  trúng Voucher 50K",
            "yj****  trúng Voucher 50K",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Voucher 50K",
            "na****  trúng Giảm giá 80%",
            "xg****  trúng Giảm giá 80%",
            "fo****  trúng Giảm giá 80%",
            "yf****  trúng Giảm giá 80%",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Giảm giá 90%",
            "ku****  trúng Voucher 100K",
            "vq****  trúng Giảm giá 70%",
            "jz****  trúng Giảm giá 90%",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Giảm giá 80%",
            "pa****  trúng Voucher 50K",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Voucher 100K",
            "xw****  trúng Giảm giá 70%",
            "qk****  trúng Giảm giá 80%",
            "mz****  trúng Giảm giá 80%",
            "zq****  trúng Voucher 100K",
            "af****  trúng Giảm giá 90%",
            "yi****  trúng Voucher 100K",
            "xj****  trúng Giảm giá 90%",
            "vz****  trúng Voucher 50K",
            "th****  trúng Voucher 50K",
            "wz****  trúng Voucher 50K",
            "zj****  trúng Giảm giá 80%",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Giảm giá 80%",
            "zg****  trúng Voucher 50K",
            "sa****  trúng Voucher 50K",
            "yv****  trúng Voucher 50K",
            "yj****  trúng Giảm giá 80%",
            "qy****  trúng Giảm giá 80%",
            "xu****  trúng Giảm giá 80%",
            "wq****  trúng Voucher 50K",
            "na****  trúng Giảm giá 80%",
            "xg****  trúng Giảm giá 80%",
            "fo****  trúng Voucher 100K",
            "yf****  trúng Giảm giá 90%",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Giảm giá 90%",
            "vq****  trúng Giảm giá 90%",
            "jz****  trúng Giảm giá 70%",
            "zr****  trúng Giảm giá 90%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Giảm giá 80%",
            "wv****  trúng Giảm giá 90%",
            "xw****  trúng Voucher 50K",
            "qk****  trúng Giảm giá 80%",
            "mz****  trúng Voucher 50K",
            "zq****  trúng Giảm giá 90%",
            "af****  trúng Voucher 100K",
            "yi****  trúng Giảm giá 70%",
            "xj****  trúng Giảm giá 90%",
            "vz****  trúng Voucher 100K",
            "th****  trúng Giảm giá 70%",
            "wz****  trúng Voucher 50K",
            "zj****  trúng Giảm giá 80%",
            "ra****  trúng Voucher 50K",
            "yq****  trúng Giảm giá 90%",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Giảm giá 90%",
            "yv****  trúng Voucher 50K",
            "yj****  trúng Giảm giá 70%",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Giảm giá 90%",
            "wq****  trúng Giảm giá 90%",
            "na****  trúng Giảm giá 70%",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Voucher 50K",
            "yf****  trúng Giảm giá 70%",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Giảm giá 70%",
            "ku****  trúng Giảm giá 70%",
            "vq****  trúng Voucher 50K",
            "jz****  trúng Giảm giá 90%",
            "zr****  trúng Voucher 50K",
            "qo****  trúng Giảm giá 90%",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Voucher 100K",
            "wv****  trúng Voucher 50K",
            "xw****  trúng Giảm giá 90%",
            "qk****  trúng Voucher 50K",
            "mz****  trúng Voucher 50K",
            "zq****  trúng Giảm giá 90%",
            "af****  trúng Giảm giá 90%",
            "yi****  trúng Giảm giá 80%",
            "xj****  trúng Voucher 100K",
            "vz****  trúng Voucher 100K",
            "th****  trúng Giảm giá 80%",
            "wz****  trúng Giảm giá 90%",
            "zj****  trúng Giảm giá 80%",
            "ra****  trúng Voucher 50K",
            "yq****  trúng Giảm giá 80%",
            "zg****  trúng Voucher 50K",
            "sa****  trúng Giảm giá 70%",
            "yv****  trúng Giảm giá 70%",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Giảm giá 70%",
            "na****  trúng Giảm giá 80%",
            "xg****  trúng Voucher 50K",
            "fo****  trúng Voucher 50K",
            "yf****  trúng Giảm giá 70%",
            "eo****  trúng Giảm giá 90%",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Voucher 100K",
            "vq****  trúng Giảm giá 70%",
            "jz****  trúng Voucher 50K",
            "zr****  trúng Voucher 50K",
            "qo****  trúng Giảm giá 90%",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Giảm giá 70%",
            "xw****  trúng Giảm giá 90%",
            "qk****  trúng Giảm giá 70%",
            "mz****  trúng Giảm giá 90%",
            "zq****  trúng Giảm giá 70%",
            "af****  trúng Giảm giá 80%",
            "yi****  trúng Voucher 100K",
            "xj****  trúng Voucher 100K",
            "vz****  trúng Voucher 50K",
            "th****  trúng Voucher 100K",
            "wz****  trúng Voucher 50K",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Giảm giá 90%",
            "yq****  trúng Voucher 100K",
            "zg****  trúng Voucher 100K",
            "sa****  trúng Giảm giá 80%",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Giảm giá 70%",
            "qy****  trúng Giảm giá 80%",
            "xu****  trúng Giảm giá 70%",
            "wq****  trúng Giảm giá 70%",
            "na****  trúng Giảm giá 90%",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Giảm giá 80%",
            "yf****  trúng Giảm giá 90%",
            "eo****  trúng Giảm giá 80%",
            "ci****  trúng Giảm giá 90%",
            "ku****  trúng Giảm giá 80%",
            "vq****  trúng Giảm giá 90%",
            "jz****  trúng Voucher 50K",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Voucher 100K",
            "pa****  trúng Voucher 50K",
            "zv****  trúng Giảm giá 90%",
            "wv****  trúng Voucher 100K",
            "xw****  trúng Giảm giá 70%",
            "qk****  trúng Giảm giá 70%",
            "mz****  trúng Giảm giá 80%",
            "zq****  trúng Giảm giá 80%",
            "af****  trúng Giảm giá 90%",
            "yi****  trúng Giảm giá 90%",
            "xj****  trúng Giảm giá 80%",
            "vz****  trúng Giảm giá 70%",
            "th****  trúng Voucher 100K",
            "wz****  trúng Giảm giá 90%",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Voucher 50K",
            "yq****  trúng Giảm giá 90%",
            "zg****  trúng Voucher 50K",
            "sa****  trúng Voucher 50K",
            "yv****  trúng Voucher 100K",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Giảm giá 80%",
            "wq****  trúng Giảm giá 90%",
            "na****  trúng Giảm giá 70%",
            "xg****  trúng Voucher 100K",
            "fo****  trúng Voucher 50K",
            "yf****  trúng Giảm giá 90%",
            "eo****  trúng Giảm giá 80%",
            "ci****  trúng Voucher 50K",
            "ku****  trúng Giảm giá 70%",
            "vq****  trúng Giảm giá 90%",
            "jz****  trúng Giảm giá 90%",
            "zr****  trúng Giảm giá 90%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Voucher 100K",
            "zv****  trúng Giảm giá 90%",
            "wv****  trúng Giảm giá 70%",
            "xw****  trúng Voucher 50K",
            "qk****  trúng Giảm giá 80%",
            "mz****  trúng Giảm giá 90%",
            "zq****  trúng Giảm giá 90%",
            "af****  trúng Giảm giá 80%",
            "yi****  trúng Voucher 100K",
            "xj****  trúng Voucher 100K",
            "vz****  trúng Voucher 100K",
            "th****  trúng Giảm giá 80%",
            "wz****  trúng Giảm giá 90%",
            "zj****  trúng Giảm giá 90%",
            "ra****  trúng Voucher 100K",
            "yq****  trúng Giảm giá 80%",
            "zg****  trúng Giảm giá 80%",
            "sa****  trúng Voucher 50K",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Voucher 50K",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Voucher 100K",
            "na****  trúng Voucher 50K",
            "xg****  trúng Voucher 50K",
            "fo****  trúng Voucher 50K",
            "yf****  trúng Giảm giá 80%",
            "eo****  trúng Giảm giá 80%",
            "ci****  trúng Voucher 50K",
            "ku****  trúng Giảm giá 80%",
            "vq****  trúng Voucher 100K",
            "jz****  trúng Voucher 100K",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Voucher 50K",
            "pa****  trúng Giảm giá 70%",
            "zv****  trúng Giảm giá 80%",
            "wv****  trúng Giảm giá 90%",
            "xw****  trúng Voucher 100K",
            "qk****  trúng Voucher 50K",
            "mz****  trúng Giảm giá 80%",
            "zq****  trúng Giảm giá 70%",
            "af****  trúng Voucher 100K",
            "yi****  trúng Giảm giá 80%",
            "xj****  trúng Voucher 50K",
            "vz****  trúng Giảm giá 70%",
            "th****  trúng Voucher 100K",
            "wz****  trúng Giảm giá 80%",
            "zj****  trúng Giảm giá 70%",
            "ra****  trúng Giảm giá 70%",
            "yq****  trúng Giảm giá 80%",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Giảm giá 90%",
            "yv****  trúng Voucher 50K",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Giảm giá 90%",
            "xu****  trúng Giảm giá 80%",
            "wq****  trúng Giảm giá 90%",
            "na****  trúng Giảm giá 90%",
            "xg****  trúng Voucher 100K",
            "fo****  trúng Giảm giá 90%",
            "yf****  trúng Giảm giá 80%",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Voucher 100K",
            "vq****  trúng Voucher 100K",
            "jz****  trúng Giảm giá 70%",
            "zr****  trúng Voucher 100K",
            "qo****  trúng Giảm giá 90%",
            "pa****  trúng Voucher 100K",
            "zv****  trúng Giảm giá 90%",
            "wv****  trúng Voucher 50K",
            "xw****  trúng Voucher 100K",
            "qk****  trúng Voucher 100K",
            "mz****  trúng Giảm giá 90%",
            "zq****  trúng Voucher 50K",
            "af****  trúng Voucher 50K",
            "yi****  trúng Giảm giá 70%",
            "xj****  trúng Giảm giá 80%",
            "vz****  trúng Voucher 100K",
            "th****  trúng Voucher 50K",
            "wz****  trúng Voucher 100K",
            "zj****  trúng Giảm giá 90%",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Giảm giá 80%",
            "zg****  trúng Voucher 100K",
            "sa****  trúng Giảm giá 90%",
            "yv****  trúng Giảm giá 70%",
            "yj****  trúng Voucher 100K",
            "qy****  trúng Giảm giá 90%",
            "xu****  trúng Voucher 50K",
            "wq****  trúng Giảm giá 90%",
            "na****  trúng Voucher 50K",
            "xg****  trúng Giảm giá 90%",
            "fo****  trúng Voucher 50K",
            "yf****  trúng Giảm giá 70%",
            "eo****  trúng Giảm giá 90%",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Voucher 100K",
            "vq****  trúng Giảm giá 70%",
            "jz****  trúng Voucher 100K",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Giảm giá 90%",
            "zv****  trúng Voucher 100K",
            "wv****  trúng Giảm giá 80%",
            "xw****  trúng Voucher 50K",
            "qk****  trúng Giảm giá 90%",
            "mz****  trúng Voucher 100K",
            "zq****  trúng Voucher 50K",
            "af****  trúng Giảm giá 70%",
            "yi****  trúng Giảm giá 90%",
            "xj****  trúng Voucher 100K",
            "vz****  trúng Giảm giá 70%",
            "th****  trúng Giảm giá 90%",
            "wz****  trúng Voucher 50K",
            "zj****  trúng Giảm giá 80%",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Giảm giá 80%",
            "zg****  trúng Giảm giá 70%",
            "sa****  trúng Giảm giá 80%",
            "yv****  trúng Giảm giá 80%",
            "yj****  trúng Voucher 100K",
            "qy****  trúng Voucher 100K",
            "xu****  trúng Voucher 100K",
            "wq****  trúng Giảm giá 80%",
            "na****  trúng Voucher 50K",
            "xg****  trúng Voucher 100K",
            "fo****  trúng Voucher 50K",
            "yf****  trúng Voucher 100K",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Giảm giá 90%",
            "vq****  trúng Voucher 50K",
            "jz****  trúng Giảm giá 70%",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Giảm giá 90%",
            "pa****  trúng Voucher 50K",
            "zv****  trúng Voucher 100K",
            "wv****  trúng Giảm giá 90%",
            "xw****  trúng Giảm giá 70%",
            "qk****  trúng Giảm giá 90%",
            "mz****  trúng Giảm giá 70%",
            "zq****  trúng Voucher 50K",
            "af****  trúng Voucher 100K",
            "yi****  trúng Giảm giá 90%",
            "xj****  trúng Giảm giá 80%",
            "vz****  trúng Giảm giá 90%",
            "th****  trúng Giảm giá 80%",
            "wz****  trúng Giảm giá 80%",
            "zj****  trúng Voucher 50K",
            "ra****  trúng Voucher 100K",
            "yq****  trúng Voucher 50K",
            "zg****  trúng Giảm giá 90%",
            "sa****  trúng Voucher 100K",
            "yv****  trúng Giảm giá 80%",
            "yj****  trúng Giảm giá 90%",
            "qy****  trúng Voucher 50K",
            "xu****  trúng Giảm giá 90%",
            "wq****  trúng Giảm giá 70%",
            "na****  trúng Voucher 100K",
            "xg****  trúng Giảm giá 70%",
            "fo****  trúng Giảm giá 90%",
            "yf****  trúng Voucher 100K",
            "eo****  trúng Giảm giá 70%",
            "ci****  trúng Voucher 100K",
            "ku****  trúng Giảm giá 80%",
            "vq****  trúng Giảm giá 90%",
            "jz****  trúng Giảm giá 90%",
            "zr****  trúng Giảm giá 70%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Voucher 50K",
            "zv****  trúng Giảm giá 70%",
            "wv****  trúng Voucher 100K",
            "xw****  trúng Giảm giá 90%",
            "qk****  trúng Voucher 50K",
            "mz****  trúng Giảm giá 80%",
            "zq****  trúng Giảm giá 80%",
            "af****  trúng Voucher 50K",
            "yi****  trúng Voucher 100K",
            "xj****  trúng Giảm giá 90%",
            "vz****  trúng Giảm giá 80%",
            "th****  trúng Voucher 50K",
            "wz****  trúng Giảm giá 70%",
            "zj****  trúng Voucher 50K",
            "ra****  trúng Giảm giá 80%",
            "yq****  trúng Giảm giá 70%",
            "zg****  trúng Giảm giá 80%",
            "sa****  trúng Giảm giá 80%",
            "yv****  trúng Giảm giá 90%",
            "yj****  trúng Voucher 100K",
            "qy****  trúng Giảm giá 70%",
            "xu****  trúng Giảm giá 80%",
            "wq****  trúng Giảm giá 90%",
            "na****  trúng Giảm giá 70%",
            "xg****  trúng Giảm giá 70%",
            "fo****  trúng Giảm giá 70%",
            "yf****  trúng Giảm giá 70%",
            "eo****  trúng Voucher 100K",
            "ci****  trúng Voucher 50K",
            "ku****  trúng Voucher 100K",
            "vq****  trúng Giảm giá 80%",
            "jz****  trúng Giảm giá 70%",
            "zr****  trúng Giảm giá 90%",
            "qo****  trúng Giảm giá 70%",
            "pa****  trúng Giảm giá 90%",
            "zv****  trúng Giảm giá 90%",
            "wv****  trúng Voucher 100K",
            "xw****  trúng Giảm giá 80%",
            "qk****  trúng Voucher 50K",
            "mz****  trúng Giảm giá 80%",
        ];
        api_return($list);
    }

    public function getGoodsList()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $user_id = $tokenRes['user_id'] ? $tokenRes['user_id'] : 0;
        }
        $pagenum  = max((int)input('post.page'), 1);
        $perpage  = min(max((int)input('post.size', 10), 1), 100);
        $offset   = ($pagenum - 1) * $perpage;
        $discount = LotteryService::getUserPrize($user_id);
        $list     = Db::name('lottery_goods')->alias('lg')
            ->where('prize_id', $discount['prize']['id'])
            ->join('goods', 'goods.id = lg.goods_id', 'LEFT')
            ->field('goods_id,goods.goods_name,goods.market_price,goods.thumb_url')->limit($offset, $perpage)->select();
        api_return([
            'list'                => $list,
            'discount_percentage' => $discount['prize']['discount_percentage'],
            'valid_until'         => $discount['valid_until'],
        ]);
    }

    public function goodsInfo()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $uid = $tokenRes['user_id'] ? $tokenRes['user_id'] : 0;
        }
        $discount = LotteryService::getUserPrize($uid);
        $id       = input('post.id');
        if (empty($id)) datamsg(400, '请输入关联id', ['status' => 400]);

        $lottery_goods = Db::name('lottery_goods')
            ->where('goods_id', $id)
            ->where('prize_id', $discount['prize']['id'])
            ->find();
        if ($lottery_goods == null) {
            datamsg(400, 'This product is not associated with this award.', ['status' => 400]);
        }
        //商品信息
        $goods                    = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id = b.id')
            // ->field('a.id,a.goods_id,a.shop_id,a.price,a.sale,b.cate_id,b.market_price,b.sku,b.hasoption,b.tax_price,b.thumb_url,b.total')
            // 税费 改为 税率
            ->field('a.id,a.goods_id,a.shop_id,a.price,a.sale,b.cate_id,b.market_price,b.sku,b.hasoption,b.tax_rate,b.thumb_url,b.total')
            ->where(['a.id' => $id, 'a.status' => 1])
            ->find();
        $goods['goods_name']      = $this->getGoodsLangName($goods['goods_id'], $this->langCode);//多语言商品名称
        $goods['goods_desc']      = $this->getGoodsLangDescription($goods['goods_id'], $this->langCode);//多语言商品详情
        $goods['goods_parameter'] = $this->getGoodsLangParameter($goods['goods_id'], $this->langCode);//多语言商品参数
        $goods['banner']          = Db::name('goods_pic')->where('goods_id', $goods['goods_id'])->column('img_url');//banner
        $goods['gpres']           = Db::name('goods_pic')->where('goods_id', $goods['goods_id'])->select();
        $goods['discount_ratio']  = bcmul(bcdiv($goods['market_price'] - $goods['price'], $goods['market_price'], 4), 100, 2);
        // 税费 改为 税率
        $goods['tax_price'] = GoodsModel::tax_price((float)$goods['price'], (float)$goods['tax_rate']);

        //多规格
        $goods['attr'] = $goods['attr_price'] = $goods['formatSkuList'] = [];
        if ($goods['hasoption'] > 0) {
            $attr  = [];
            $specs = Db::name('goods_spec')->where('goods_id', $goods['goods_id'])->order('sort ASC')->select();
            foreach ($specs as $k => $v) {
                $attr[$k]['spec'] = $v['title'];
                $attr[$k]['item'] = Db::name('goods_spec_item')
                    ->field('id as item_id,spec_id,title')
                    ->where('spec_id', $v['id'])->select();
            }
            $goods['attr'] = set_lang($attr);

            $goods['attr_price'] = Db::name('goods_option_shop')->alias('a')
                ->join('goods_option b', 'a.option_id = b.id')
                ->field('a.id,a.goods_id,a.shop_id,a.price,b.title,b.specs as item_id,b.stock,b.sku,b.market_price')
                ->where(['a.goods_id' => $goods['goods_id'], 'a.shop_id' => $goods['shop_id']])
                ->select();
            foreach ($goods['attr_price'] as $key => $val) {
                $goods['attr_price'][$key]['discount_ratio'] = bcmul(bcdiv($val['market_price'] - $val['price'], $val['market_price'], 4), 100, 2);
                // 税费 改为 税率
                $goods['attr_price'][$key]['tax_price'] = GoodsModel::tax_price((float)$val['price'], (float)$goods['tax_rate']);
                $item_id                                     = explode('_', $goods['attr_price'][$key]['item_id']);
                if ($item_id[0] < $item_id[1]) {
                    $goods['attr_price'][$key]['item_id'] = $item_id[1] . '_' . $item_id[0];
                }
            }
            $goodsModel             = new GoodsModel();
            $formatSkuList          = $goodsModel->getFormatSkuList($goods['goods_id']);
            $goods['formatSkuList'] = $formatSkuList;
        }

        $goods['default_freight'] = Db::name('config')->where('ename', 'default_freight')->value('value');

        //店铺信息
        $shop           = Db::name('shops')->field('id,shop_name,logo,zonghe_fen,open_status,tag_id,sale_num,telephone,zalo')->where('id', $goods['shop_id'])->find();
        $shop['goods']  = Db::name('goods_shop')->alias('a')
            ->join('goods b', 'a.goods_id = b.id')
            ->field('a.id,a.goods_id,a.shop_id,b.goods_name,b.thumb_url')
            ->where(['a.shop_id' => $shop['id'], 'a.status' => 1])
            ->limit(4)
            ->select();
        $shop['coupon'] = Db::name('coupon')
            // mysql 时区转换有问题
            // ->field("id,man_price,dec_price,start_time,end_time,from_unixtime(start_time,'%Y-%m-%d') as start_time_date,from_unixtime(end_time,'%Y-%m-%d') as end_time_date")
            ->field("id,man_price,dec_price,start_time,end_time")
            ->where('shop_id', $goods['shop_id'])
            ->where('end_time', '>', time())
            ->where(['onsale' => 1, 'checked' => 1, 'is_recycle' => 0])
            ->order('sort', 'ASC')
            ->select();
        foreach ($shop['coupon'] as &$vv) {
            $vv['start_time_date'] = date('Y-m-d', $vv['start_time']);
            $vv['end_time_date']   = date('Y-m-d', $vv['end_time']);
            //用户是否领取优惠券
            $vv['is_have'] = Db::name('member_coupon')
                ->where(['user_id' => $uid, 'coupon_id' => $vv['id'], 'shop_id' => $shop['id'], 'is_sy' => 0])
                ->find() ? 1 : 0;
        }
        $shopModel = new ShopModel();
        //是否关注
        $shop['is_follow'] = $shopModel->isFollowShop($shop['id'], $uid);
        //是否假期中
        $shop['is_holiday'] = $shopModel->isHoliday($shop['id']);
        //店铺标签图片
        $shop['shop_icon'] = $shop['tag_id'] > 0 ? $shopModel->getShopIcon($shop['tag_id']) : '';
        //店铺服务项
//        $shop['fuwu'] = Db::name('sertion')->field('ser_name,ser_remark')->whereIn('id',$shop['serve_id'])->select();
//        $shop['fuwu'] = set_lang($shop['fuwu']);

        //添加用户访问记录
        $date       = date('Y-m-d');
        $is_records = Db::name('browse_records')->where(['user_id' => $uid, 'shop_id' => $shop['id'], 'date' => $date])->find();
        if (empty($is_records)) {
            Db::name('browse_records')->insert(['user_id' => $uid, 'shop_id' => $shop['id'], 'date' => $date, 'time' => time()]);
        }

        datamsg(200, '成功', ['goodsinfo' => $goods, 'shopinfos' => $shop, 'valid_until' => $discount['valid_until'], 'discount_percentage' => $discount['prize']['discount_percentage']]);
    }

    public function getShareLink()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $user_id = $tokenRes['user_id'] ? $tokenRes['user_id'] : 0;
        }
        $link = LotteryService::shareLink($user_id);
        api_return($link);
    }

    public function pursure()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }
        $discount = LotteryService::getUserPrize($userId);
        if (!input('post.pur_id')) {
            datamsg(400, '缺少购买商品参数');
        }

        $pur_id          = input('post.pur_id');
        $discount_amount = 0;//折扣金额
        //收货地址
        $addressId = input('post.address_id');
        if (!empty($addressId)) {
            $addressWhere['id'] = $addressId;
        } else {
            $addressWhere['is_default'] = 1;
        }
        $address = Db::name('address')
            ->field('id,contacts,phone,address,province,cty_id,pro_id')
            ->where('user_id', $userId)
            ->where($addressWhere)
            ->find();
        if (!$address) {
            $address = '';
        }

        $shop_array  = Db::name('purch')->field('shop_id')
            ->where('user_id', $userId)
            ->where('id', $pur_id)
            ->select();
        $shop_array  = array_column($shop_array, 'shop_id');
        $goodsModel  = new GoodsModel();
        $couponModel = new Coupon();

        foreach ($shop_array as $k => $v) {
            $shop[$k]['shop_id']   = $v;
            $shop_data             = Db::name('shops')->where('id', $v)->find();
            $shop[$k]['shop_name'] = $shop_data['shop_name'];
            $shop[$k]['shop_logo'] = $shop_data['logo'];
            $shop[$k]['goods']     = Db::name('purch')->alias('a')
                ->join('goods_shop b', 'a.goods_shop_id = b.id')
                ->join('goods c', 'a.goods_id = c.id')
                // ->field('a.id as pur_id,a.goods_attr,a.num,a.goods_id,a.shop_id,a.goods_shop_id,b.price,c.goods_name,c.thumb_url,c.tax_price,c.cate_id,c.shop_id as owner_id')
                // 税费 改为 税率
                ->field('a.id as pur_id,a.goods_attr,a.num,a.goods_id,a.shop_id,a.goods_shop_id,b.price,c.goods_name,c.thumb_url,c.tax_rate,c.cate_id,c.shop_id as owner_id')
                ->where(['a.id' => $pur_id, 'a.user_id' => $userId])
                ->select();
            if (!$shop[$k]['goods']) {
                datamsg(400, '找不到相关商品信息');
            }
            //总金额,运费,税费
            $total_price = $transport_price = $tax_price = 0;
            foreach ($shop[$k]['goods'] as $kk => &$vv) {
                //库存
                $vv['stock']      = $goodsModel->getGoodsOptionStock($vv['goods_id'], $vv['goods_attr']);
                $vv['goods_name'] = $this->getGoodsLangName($vv['goods_id'], $this->langCode);
                if ($vv['num'] > $vv['stock']) {
                    datamsg(400, $vv['goods_name'] . lang('库存不足'));
                }

                //多规格
                if (!empty($vv['goods_attr'])) {
                    //价格
                    // $option      = Db::name('goods_option')->where('specs', $vv['goods_attr'])->find();
                    $option = (new GoodsOption())->getGoodsOption($vv['goods_id'], $vv['goods_attr']);
                    $vv['price'] = Db::name('goods_option_shop')->where(['option_id' => $option['id'], 'shop_id' => $shop_data['id']])->value('price');

                    //规格名称
                    $vv['goods_attr'] = explode('_', $vv['goods_attr']);
                    $spec_item        = Db::name('goods_spec_item')->whereIn('id', $vv['goods_attr'])->column('title');
                    $vv['goods_attr'] = implode(',', $spec_item);
                }
                // 税费 改为 税率
                $vv['tax_price'] = GoodsModel::tax_price($vv['price'], $vv['tax_rate']);

                $price             = $vv['price'] * $discount['prize']['discount_percentage'];
                $vv['total_price'] = $vv['price'] * $vv['num'];//商品总金额
                $discount_amount   += $vv['total_price'] - $price;
                $total_price       += $price;
                //总运费
                if ($address) {
                    $vv['transport_price'] = floatval($goodsModel->getDeliveryFee($vv['cate_id'], $vv['owner_id'], $address['cty_id'], $address['pro_id'], $vv['num']));
                    $transport_price       += $vv['transport_price'];
                }
                //总税费
                $tax_price += $vv['tax_price'] * $vv['num'];
            }
            $shop[$k]['goods_price_total'] = $total_price;
            $shop[$k]['transport_price']   = $transport_price;
            $shop[$k]['tax_price']         = $tax_price;
            $shop[$k]['total_price']       = bcadd($total_price + $transport_price, $tax_price, 2);
            $shop[$k]['discount_amount']   = $discount_amount;

        }

        $data = [
            'address' => $address,
            'shop'    => $shop,
        ];
        datamsg(200, '获取商品信息成功', $data);
    }

    public function puraddorder()
    {
        $tokenRes = $this->checkToken();
        if ($tokenRes['status'] == 400) {
            datamsg(400, $tokenRes['mess'], $tokenRes['data']);
        } else {
            $userId = $tokenRes['user_id'];
        }

        if (!input('post.pur_id')) {
            datamsg(400, '缺少立即购买商品参数', ['status' => 400]);
        }
        if (!input('post.dz_id')) {
            datamsg(400, '缺少地址信息', ['status' => 400]);
        }
        $discount = LotteryService::getUserPrize($userId);

        $address = Db::name('address')->where(['id' => input('post.dz_id'), 'user_id' => $userId])->find();
        if (!$address) {
            datamsg(400, '地址信息错误', ['status' => 400]);
        }

        $pur_id = input('post.pur_id');
        $purchs = Db::name('purch')->alias('a')
            // ->field('a.*,b.goods_name,b.thumb_url,b.cate_id,b.tax_price,b.shop_id as supplier_id,d.price,c.shop_name,d.fenxiao')
            // 税费 改为 税率
            ->field('a.*,b.goods_name,b.thumb_url,b.cate_id,b.tax_rate,b.shop_id as owner_id,d.price,c.shop_name,d.fenxiao')
            ->join('sp_goods b', 'a.goods_id = b.id')
            ->join('sp_shops c', 'a.shop_id = c.id')
            ->join('goods_shop d', 'a.goods_shop_id = d.id')
            ->where(['a.id' => $pur_id, 'a.user_id' => $userId])
            ->find();
        if (!$purchs) {
            datamsg(400, '找不到相关商品信息', ['status' => 400]);
        }

        $goodsModel = new GoodsModel();
        $stock      = $goodsModel->getGoodsOptionStock($purchs['goods_id'], $purchs['goods_attr']);
        if ($purchs['num'] > 0 && $purchs['num'] <= $stock) {
            if ($purchs['goods_attr']) {
                $goodsSpecItemModel = new GoodsSpecItemModel();
                $goodsSpecItemIdArr = explode('_', $purchs['goods_attr']);
                $specItemInfo       = $goodsSpecItemModel->getGoodsSpecAndSpecItemInfo($goodsSpecItemIdArr);
                unset($goodsSpecItemIdArr);
                $goods_attr_str = '';
                foreach ($specItemInfo as $key => $val) {
                    $str            = $key == count($specItemInfo) - 1 ? '' : ';';
                    $goods_attr_str .= $val->goodsSpec->title . ':' . $val->title . $str;
                }

                //多规格价格
                // $option          = Db::name('goods_option')->where('specs', $purchs['goods_attr'])->find();
                $option = (new GoodsOption())->getGoodsOption($purchs['goods_id'], $purchs['goods_attr']);
                $purchs['price'] = Db::name('goods_option_shop')->where(['option_id' => $option['id'], 'shop_id' => $purchs['shop_id']])->value('price');
            } else {
                $goods_attr_str = '';
            }
        } else {
            datamsg(400, $purchs['goods_name'] . lang('库存不足'));
        }

        // 税费 改为 税率
        $purchs['tax_price'] = GoodsModel::tax_price($purchs['price'], $purchs['tax_rate']);

        //总运费,总优惠券金额
        $transport_price = $coupon_price = 0;
        $goods_price     = $purchs['price'] * $purchs['num'];//商品总金额
        $tax_price       = $purchs['tax_price'] * $purchs['num'];//总税费
        $coupon_price    = $goods_price - $goods_price * $discount['prize']['discount_percentage'];
        //总运费
        if ($address) {
            $transport_price = floatval($goodsModel->getDeliveryFee($purchs['cate_id'], $purchs['supplier_id'], $address['cty_id'], $address['pro_id'], $purchs['num']));
        }

        //优惠券
        $coupon_info['coupon_id']    = 0;
        $coupon_info['coupon_price'] = $coupon_price;
        $coupon_info['coupon_str']   = '';
        $coupon_info['youhui_price'] = $coupon_price;

        //创建订单
        $orderNumber = 'Z' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);
        $dingdan     = Db::name('order_zong')->where('order_number', $orderNumber)->find();
        if ($dingdan) {
            datamsg(400, '创建订单失败');
        }
        //订单超时配置
        $out_order = Db::name('order_timeout')->where('id', 1)->value('normal_out_order');
        if (empty($out_order)) {
            $out_order = 24;
        }

        // 启动事务
        Db::startTrans();
        try {
            //总订单
            $zong_info['order_number'] = $orderNumber;
            $zong_info['total_price']  = $goods_price + $tax_price + $transport_price - $coupon_price;
            $zong_info['state']        = 0;
            $zong_info['user_id']      = $userId;
            $zong_info['addtime']      = time();
            $zong_info['time_out']     = time() + ($out_order * 3600);
            $zong_id                   = Db::name('order_zong')->insertGetId($zong_info);

            if ($zong_id) {
                $shop_ordernum = 'D' . date('YmdHis') . substr(implode(NULL, array_map('ord', str_split(substr(uniqid(), 7, 13), 1))), 0, 8);

                $order_data = [
                    'ordernumber'  => $shop_ordernum,
                    'contacts'     => $address['contacts'],
                    'telephone'    => $address['phone'],
                    'country'      => $address['country'],
                    'province'     => $address['province'],
                    'city'         => $address['city'],
                    'area'         => $address['area'],
                    'address'      => $address['address'],
                    'goods_price'  => $goods_price,
                    'freight'      => $transport_price,
                    'tax_price'    => $tax_price,
                    'coupon_id'    => $coupon_info['coupon_id'],
                    'coupon_price' => $coupon_info['coupon_price'],
                    'coupon_str'   => $coupon_info['coupon_str'],
                    'youhui_price' => $coupon_info['youhui_price'],
                    'total_price'  => $goods_price + $tax_price + $transport_price - $coupon_price,
                    'user_id'      => $userId,
                    'zong_id'      => $zong_id,
                    'shop_id'      => $purchs['shop_id'],
                    'addtime'      => time(),
                    'time_out'     => time() + ($out_order * 3600),
                    'supplier_id'  => $purchs['supplier_id'],
                    'invite_code'  => $purchs['invite_code'],
                ];
                if ($purchs['invite_code'] && $purchs['fenxiao'] == 2) {
                    $fenxiao_ratio                      = Db::name('shops')->where('id', $purchs['shop_id'])->value('fenxiao_ratio');
                    $order_data['invite_profit_amount'] = bcmul($order_data['total_price'], $fenxiao_ratio / 100, 2);
                }
                //店铺订单
                $order_id = Db::name('order')->insertGetId($order_data);

                //创建商品订单详情
                Db::name('order_goods')->insert([
                    'goods_id'       => $purchs['goods_id'],
                    'shop_id'        => $purchs['shop_id'],
                    'order_id'       => $order_id,
                    'goods_shop_id'  => $purchs['goods_shop_id'],
                    'goods_name'     => $purchs['goods_name'],
                    'thumb_url'      => $purchs['thumb_url'],
                    'goods_attr_id'  => $purchs['goods_attr'] ? $purchs['goods_attr'] : '',
                    'goods_attr_str' => $goods_attr_str,
                    'price'          => $purchs['price'],
                    'goods_num'      => $purchs['num'],
                    'supplier_id'    => $purchs['supplier_id'],
                ]);

                // // todo 发送邮件
                // 未支付不需要发送邮件
                // $order_email['ordernumber'] =  $shop_ordernum;
                // $order_email['create_date'] =  date('d.m.Y');
                // $order_email['memberName'] =  $address['contacts'];
                // $order_email['phoneCode'] =  $address['code'];
                // $order_email['phoneNumber'] =  $address['phone'];
                // $order_email['address'] =  $address['address'].','.$address['area'].','.$address['city'].','.$address['province'].','.$address['country'];
                // $order_email['goodsName'] =  $purchs['goods_name'];
                // $order_email['goodsNum'] =  $purchs['num'];
                // $order_email['currency'] =  '₫';
                // $order_email['goodsPrice'] =  number_format($purchs['price']);
                // $order_email['goodsTotal'] =  number_format($purchs['price']*$purchs['num']);
                // $order_email['taxPrice'] =  $tax_price>0?number_format($tax_price):0;
                // $order_email['shippingPrice'] =  $transport_price>0?number_format($transport_price):0;
                // $order_email['couponPrice'] =  $coupon_price>0?number_format($coupon_price):0;
                // $order_email['totalPrice'] =  number_format($goods_price + $tax_price + $transport_price - $coupon_price);
                // $email = Db::name('member')->where(['id'=>$userId])->value('email');
                // $sendRes = ihttp_request('https://yyunion.bbcubest.com/common/upload/send_email_order',['email'=>$email,'order_json'=>json_encode($order_email)]);

                //TODO 减少库存
                // 获取商品规格信息
                unset($goods_option);
                if ($purchs['goods_attr']) {
                    $goods_option = (new GoodsOption())->getGoodsOption($purchs['goods_id'], $purchs['goods_attr']);
                }

                //减少商品表库存
                Db::name('goods')->where('id', $purchs['goods_id'])->setDec('total', $purchs['num']);
                //减少商品规格表库存
                // if ($purchs['goods_attr']) {
                //     Db::name('goods_option')->where('specs', $purchs['goods_attr'])->setDec('stock', $purchs['num']);
                // }
                if (isset($goods_option)) {
                    Db::name('goods_option')->where('id', $goods_option['id'])->setDec('stock', $purchs['num']);
                }

                //todo 增加销量
                //商品表销量
                Db::name('goods')->where('id', $purchs['goods_id'])->setInc('sale_num', $purchs['num']);
                //商品规格表销量
                // Db::name('goods_option')->where('specs', $purchs['goods_attr_id'])->setInc('sale', $purchs['num']);
                if (isset($goods_option)) {
                    Db::name('goods_option')->where('id', $goods_option['id'])->setInc('sale', $purchs['num']);
                }
                //店铺商品表销量
                Db::name('goods_shop')->where('goods_id', $purchs['goods_id'])->where('shop_id', $purchs['shop_id'])->setInc('sale', $purchs['num']);
                //店铺商品规格表销量
                // $goods_option_id = Db::name('goods_option')->where('specs', $purchs['goods_attr_id'])->value('id');
                // Db::name('goods_option_shop')->where('option_id', $goods_option_id)->where('goods_id', $purchs['goods_id'])->where('shop_id', $purchs['shop_id'])->setInc('sale', $purchs['num']);
                if (isset($goods_option)) {
                    Db::name('goods_option_shop')->where('option_id', $goods_option['id'])->where('goods_id', $purchs['goods_id'])->where('shop_id', $purchs['shop_id'])->setInc('sale', $purchs['num']);
                }
                //店铺销量
                Db::name('shops')->where('id', $purchs['shop_id'])->setInc('sale_num', $purchs['num']);

                //删除立即购买
                Db::name('purch')->where('id', $pur_id)->delete();
            }

            // 提交事务
            Db::commit();
            $orderinfos = ['order_number' => $orderNumber];
            datamsg(200, '创建订单成功', $orderinfos);
        } catch (\Exception $e) {
            // 回滚事务
            Db::rollback();
            datamsg(400, '创建订单失败' . $e->getMessage());
        }

    }
}