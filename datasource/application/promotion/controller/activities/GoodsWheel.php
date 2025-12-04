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

final class GoodsWheel extends Controller
{
    const ACTIVITY_TYPE = ChannelPromotion::ACTIVITY_TYPE_GOODS_WHEEL;

    private \app\promotion\model\activity\goodsWheel\GoodsWheel $goodsWheel;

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
        $goodsWheel = \app\promotion\model\activity\goodsWheel\GoodsWheel::get($activityID)
            ?: \app\promotion\model\activity\goodsWheel\GoodsWheel::get(function ($query) {
                $query->order('id', 'desc');
            });

        if ($goodsWheel === null) {
            datamsg(400, '获取活动数据失败，请刷新页面重试');
        }

        if (!isset($this->session)) {
            $this->session = parent::createSession($goodsWheel->id, $this->request->param('pkey/s', ''));
        } else {
            $this->session->activity_id   = $goodsWheel->id;
            $this->session->promotion_key = $this->request->param('pkey/s', '');
            $this->session->save();
        }
        $this->goodsWheel = $goodsWheel;
    }

    protected function checkSession()
    {
        if (!isset($this->session)) {
            datamsg(400, '获取活动数据失败，请刷新页面重试');
        }
        $goodsWheel = \app\promotion\model\activity\goodsWheel\GoodsWheel::get($this->session->activity_id);
        if ($goodsWheel === null) {
            datamsg(400, '获取活动数据失败，请刷新页面重试');
        }
        $this->goodsWheel = $goodsWheel;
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
        // 获取优惠券
        $coupon = Coupon::get($this->goodsWheel->coupon_id);
        if ($coupon === null || $coupon->valid() === false) {
            Log::error('商品转盘落地页 index:' . $coupon === null ? '优惠券不存在' : '优惠券已失效');
            datamsg(400, '活动已经结束');
        }

        datamsg(200, '获取信息成功', [
            'activity'      => [
                'id'         => $this->goodsWheel->id,
                'goods_list' => array_map(function ($goods) {
                    return [
                        'pic'            => $goods->pic(),
                        'original_price' => $goods->originalPrice(),
                        'discount_price' => $goods->discountPrice()
                    ];
                }, $this->goodsWheel->goods_list),
                'coupons'    => array_merge(
                    [
                        [
                            'id'        => $coupon->id,
                            'man_price' => $coupon->man_price,
                            'dec_price' => $coupon->dec_price,

                        ]
                    ],
                    array_map(function ($virtualCoupon, $i) use ($coupon) {
                        return [
                            'id'        => $coupon->id + 1 + $i,
                            'man_price' => $virtualCoupon->needsPrice(),
                            'dec_price' => $virtualCoupon->discountPrice(),
                        ];
                    }, $this->goodsWheel->virtual_coupons, array_keys($this->goodsWheel->virtual_coupons))
                ),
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

        // 获取优惠券
        $coupon = Coupon::get($this->goodsWheel->coupon_id);
        if ($coupon === null || $coupon->valid() === false) {
            Log::error('商品转盘落地页 draw:' . $coupon === null ? '优惠券不存在' : '优惠券已失效');
            datamsg(400, '活动已经结束');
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

    private function addRegisteredRecord(Member $member)
    {
        // 获取活动信息
        $goodsWheel = isset($this->session) && $this->session->activity_id !== null
            ? \app\promotion\model\activity\goodsWheel\GoodsWheel::get($this->session->activity_id)
            : null;

        // 获取推广信息
        $channelPromotion = isset($this->session) && $this->session->promotion_key !== null
            ? ChannelPromotion::get(['activity_type' => self::ACTIVITY_TYPE, 'activity_id' => $goodsWheel->id, 'promotion_key' => $this->session->promotion_key])
            : null;

        MemberRegistered::instance()->add(
            $member,
            self::ACTIVITY_TYPE,
            $goodsWheel !== null ? $goodsWheel->id : null,
            $goodsWheel !== null ? $goodsWheel->name : null,
            isset($this->session) && $this->session->promotion_key !== null ? $this->session->promotion_key : null,
            $channelPromotion !== null ? $channelPromotion->channel_name : null,
        );
    }
}