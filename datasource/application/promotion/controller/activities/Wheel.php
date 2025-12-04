<?php
declare(strict_types=1);

namespace app\promotion\controller\activities;

use app\api\model\Member;
use app\promotion\common\Auth;
use app\promotion\common\MemberRegister;
use app\promotion\common\MURL;
use app\promotion\common\Record\MemberRegistered;
use app\promotion\model\ChannelPromotion;
use app\promotion\model\Coupon;
use think\Log;

final class Wheel extends Controller
{
    const ACTIVITY_TYPE = ChannelPromotion::ACTIVITY_TYPE_WHEEL;
    const COUPON_NUM    = 6;

    private \app\promotion\model\activity\Wheel $wheel;

    protected $beforeActionList = [
        'initSession'  => ['only' => 'index'],
        'checkSession' => ['only' => 'draw']
    ];

    protected function activityType(): string
    {
        return self::ACTIVITY_TYPE;
    }

    protected function initSession()
    {
        $activityID = isset($this->session) && $this->session->activity_id !== null
            ? $this->session->activity_id
            : $this->request->param('id/d', 0);

        // 获取活动信息
        $wheel = \app\promotion\model\activity\Wheel::get($activityID)
            ?: \app\promotion\model\activity\Wheel::get(function ($query) {
                $query->order('id', 'desc');
            });

        if ($wheel === null) {
            datamsg(400, '获取活动数据失败，请刷新页面重试');
        }

        if (!isset($this->session)) {
            $this->session = $this->createSession($wheel->id, $this->request->param('pkey/s', ''));
        } else {
            $this->session->activity_id   = $wheel->id;
            $this->session->promotion_key = $this->request->param('pkey/s', '');
            $this->session->save();
        }
        $this->wheel = $wheel;
    }

    protected function checkSession()
    {
        if (!isset($this->session)) {
            datamsg(400, '获取活动数据失败，请刷新页面重试');
        }
        $wheel = \app\promotion\model\activity\Wheel::get($this->session->activity_id);
        if ($wheel === null) {
            datamsg(400, '获取活动数据失败，请刷新页面重试');
        }
        $this->wheel = $wheel;
    }

    /**
     * 活动配置
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function index()
    {
        // 获取优惠券列表
        try {
            $coupons = $this->coupons();
        } catch (\RuntimeException $e) {
            Log::error($e->getMessage());
            datamsg(400, '活动已经结束');
        }

        datamsg(200, '获取信息成功', [
            'activity'      => [
                'id'      => $this->wheel->id,
                'desc'    => $this->wheel->description,
                'coupons' => array_map(function ($coupon) {
                    return [
                        'id'        => $coupon->id,
                        'man_price' => $coupon->man_price,
                        'dec_price' => $coupon->dec_price,
                        'shop_id'   => $coupon->shop_id,
                    ];
                }, $this->coupons()),
            ],
            'session_token' => $this->session->token,
        ]);
    }

    /**
     * 抽取
     * @return void
     */
    public function draw()
    {
        if (!request()->isPost()) {
            datamsg(400, '请求方式不正确');
        }

        if ($this->session->getPayloadData('drawn') !== null) {
            datamsg(400, '您已经抽取过优惠券了');
        }

        try {
            $coupon = $this->drawCoupon();
        } catch (\RuntimeException $e) {
            datamsg(400, '活动已经结束');
        }

        if ($coupon === null) {
            datamsg(400, '获取活动数据失败，请刷新页面重试');
        }

        $this->session->setPayloadData(
            'drawn',
            [
                'coupon_id' => $coupon->id,
                'shop_id'   => $coupon->shop_id,
                'time'      => time()
            ]
        );
        $this->session->save();

        datamsg(200, '获取信息成功', ['coupon' => [
            'id'        => $coupon->id,
            'man_price' => $coupon->man_price,
            'dec_price' => $coupon->dec_price,
            'shop_id'   => $coupon->shop_id,
        ]]);
    }

    /**
     * 注册
     * @return void
     * @throws \think\exception\DbException
     */
    public function register()
    {
        if (!request()->isPost()) {
            datamsg(400, '请求方式不正确');
        }

        $validate = validate('Register');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        $email     = trim(input('email'));
        $emailCode = trim(input('email_code'));
        $password  = trim(input('password'));

        // 验证邮箱验证码
        try {
            MemberRegister::instance()->checkEmailVerifyCode($email, $emailCode);
        } catch (\RuntimeException $e) {
            datamsg(400, $e->getMessage());
        }

        try {
            $member = MemberRegister::instance()->register(
                $email,
                $password,
                request()->ip()
            );
        } catch (\RuntimeException $e) {
            datamsg(400, $e->getMessage());
        }

        if (isset($this->session) && $this->session->getPayloadData('drawn') !== null) {
            // 发放优惠券
            $drawn = $this->session->getPayloadData('drawn');
            // 优惠券未发放
            if (!isset($drawn['member_id'])) {
                $memberCoupon = \app\promotion\common\Coupon::instance()->issueTo($drawn['coupon_id'], $drawn['shop_id'], $member->id);
                $drawn        = array_merge($drawn, ['member_id' => $member->id]);
                $this->session->setPayloadData('drawn', $drawn);
                $this->session->save();
            }
        }

        // 自动登录
        $memberToken = Auth::instance()->getMemberToken($member->id);

        try {
            $this->addRegisteredRecord($member);
        } catch (\RuntimeException $e) {
            Log::error($e->getMessage());
        }

        datamsg(200, '注册成功', [
            'token'        => $memberToken,
            'user'         => [
                'id'       => $member->id,
                'username' => $member->user_name,
            ],
            'redirect_url' => isset($memberCoupon)
                ? MURL::instance()->shop($memberCoupon->shop_id)
                : MURL::instance()->home(),
        ]);
    }

    /**
     * 发送 邮箱验证码
     * @return void
     */
    public function sendRegisterEmailCode()
    {
        $validate = validate('SendRegisterEmailCode');
        if (!$validate->check(input('post.'))) {
            datamsg(400, $validate->getError());
        }
        unset($validate);

        try {
            MemberRegister::instance()->sendEmailVerifyCode($this->request->post('email'));
        } catch (\RuntimeException $e) {
            datamsg(400, $e->getMessage());
        }

        datamsg(200, '验证码发送成功');
    }

    /**
     * 获取优惠券列表
     * @param array $ids
     * @return Coupon[]
     * @throws \RuntimeException
     */
    private function coupons(): array
    {
        $coupons = array_values(array_filter(
            Coupon::all(function ($query) {
                $query->where('id', 'in', $this->wheel->coupon_ids)
                    ->order('id', 'asc');
            }),
            function (Coupon $coupon) {
                return $coupon->valid();
            }
        ));

        if (count($coupons) === 0) {
            throw new \RuntimeException('优惠券不足');
        }

        if (count($coupons) < self::COUPON_NUM) {
            $padLen = self::COUPON_NUM - count($coupons);
            for ($i = 0; $i < $padLen; $i++) {
                $coupons[] = $coupons[$i % $padLen];
            }
        }

        return $coupons;
    }

    /**
     * 抽取优惠券
     * @return Coupon|null
     * @throws \think\Exception
     */
    private function drawCoupon(): ?Coupon
    {
        $coupons = array_values(array_filter(
            Coupon::all(function ($query) {
                $query->where('id', 'in', $this->wheel->coupon_ids)
                    ->order('id', 'asc');
            }),
            function (Coupon $coupon) {
                return $coupon->valid();
            }
        ));

        if (count($coupons) === 0) {
            throw new \RuntimeException('优惠券不足');
        }

        $coupon = $coupons[array_rand($coupons)];
        if ((bool)$coupon->setDec('num') === true) {
            return $coupon;
        };

        return null;
    }

    private function addRegisteredRecord(Member $member)
    {
        // 获取活动信息
        $wheel = isset($this->session) && $this->session->activity_id !== null
            ? \app\promotion\model\activity\Wheel::get($this->session->activity_id)
            : null;

        // 获取推广信息
        $channelPromotion = isset($this->session) && $this->session->promotion_key !== null
            ? ChannelPromotion::get(['activity_type' => self::ACTIVITY_TYPE, 'activity_id' => $wheel->id, 'promotion_key' => $this->session->promotion_key])
            : null;

        MemberRegistered::instance()->add(
            $member,
            self::ACTIVITY_TYPE,
            $wheel !== null ? $wheel->id : null,
            $wheel !== null ? $wheel->name : null,
            isset($this->session) && $this->session->promotion_key !== null ? $this->session->promotion_key : null,
            $channelPromotion !== null ? $channelPromotion->channel_name : null,
        );
    }
}