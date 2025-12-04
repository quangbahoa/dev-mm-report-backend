<?php

namespace app\Service;

use think\Db;
use function EasyWeChat\Kernel\Support\str_random;

class LotteryService
{
    // 获取奖项列表和概率
    public static function getPrizes()
    {
        return Db::name('prizes')->field('prize_name,image')->select();
    }

    public static function getPrizesWithProbability()
    {
        return Db::name('prizes')->field('id,prize_name,image,probability,discount_percentage')->select();
    }

    // 根据概率获取随机奖项
    public static function getRandomPrize($prizes)
    {
        $rand                   = mt_rand() / mt_getrandmax(); // 生成0-1之间的小数
        $accumulatedProbability = 0;

        foreach ($prizes as $prize) {
            $accumulatedProbability += $prize['probability'];
            if ($rand <= $accumulatedProbability) {
                return $prize;
            }
        }

        // 默认返回最后一个奖项
        return end($prizes);
    }

    // 生成分享链接
    public static function shareLink($user_id)
    {
    }

    // 点击分享链接逻辑，增加抽奖机会
    public static function shareClick($uid)
    {
        Db::name('users')->where('id', $uid)->setInc('lottery_count'); // 增加抽奖次数
        Db::name('share_logs')->insert(['user_id' => $uid, 'clicked_at' => time()]);

        return json(['status' => 200, 'message' => '分享点击成功，该用户获得一次抽奖机会']);
    }

    // 检查折扣是否仍然有效
    public static function checkDiscount($user_id)
    {
        $discount = Db::name('discounts')->where('user_id', $user_id)->order('id DESC')->find();

        if (!$discount) {
            return ['status' => 400, 'message' => '没有找到折扣'];
        }

        if (time() > strtotime($discount['valid_until'])) {
            return ['status' => 400, 'message' => '折扣已过期'];
        }

        return ['status' => 200, 'discount' => $discount];
    }


    //获取用户抽奖次数
    public static function getUserLotteryCount($user_id)
    {
        if ($user_id == 0){
            return 0;
        }
        $lottery = Db::name('lottery')->where('user_id', $user_id)->find();
        if ($lottery == null) {
            $lottery = [
                'user_id'       => $user_id,
                'lottery_count' => 1,
            ];
            Db::name('lottery')->insert($lottery);
        }
        return $lottery['lottery_count'];
    }

    public static function getUserPrize($user_id)
    {
        $discount = Db::name('discounts')
            ->where('user_id', $user_id)
            ->where('valid_until', '>', time())
            ->find();
        if ($discount == null) {
            api_throw("You don't have any discount");
        }
        $discount['prize'] = Db::name('prizes')->where('id', $discount['prize_id'])->find();
        return $discount;
    }

    public static function getUserPrizeCanNull($user_id)
    {
        $discount = Db::name('discounts')
            ->where('user_id', $user_id)
            ->where('valid_until', '>', time())
            ->find();
        if ($discount == null) {
            return null;
        }
        return Db::name('prizes')->field('prize_name,discount_percentage')->where('id', $discount['prize_id'])->find();
    }
}
