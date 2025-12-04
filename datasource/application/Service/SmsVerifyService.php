<?php
declare(strict_types=1);

namespace app\Service;

use app\internal\model\Config;
use app\internal\model\SmsCode;
use app\internal\phoneNumber\PhoneNumber;
use app\Service\Exceptions\SmsCodeExpiredException;
use app\Service\Exceptions\SmsCodeInvalidException;
use app\Service\Exceptions\SmsDailySendLimitExceededException;
use app\Service\Exceptions\SmsIntervalSendLimitExceededException;
use app\Service\Exceptions\SmsSendFailedException;
use GuzzleHttp\Exception\GuzzleException;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\Exception;
use think\exception\DbException;
use think\Log;

class SmsVerifyService
{
    const DEFAULT_VERIFY_CODE_LENGTH = 6;

    const MAX_CHECK_COUNT = 10;

    const TYPE_REGISTER                = SmsCode::TYPE_REGISTER;
    const TYPE_SMS_LOGIN               = SmsCode::TYPE_SMS_LOGIN;
    const TYPE_FORGET_AND_SET_PASSWORD = SmsCode::TYPE_FORGET_AND_SET_PASSWORD;
    const TYPE_SECURITY_CERTIFICATE    = SmsCode::TYPE_BIND_SUB_ACCOUNT;
    const TYPE_CHANGE_PHONE            = SmsCode::TYPE_SET_PAY_PASSWORD;
    const TYPE_CHECK_PHONE             = SmsCode::TYPE_CHANGE_PHONE;

    const TYPE_MEMBER_REGISTER                = SmsCode::TYPE_MEMBER_REGISTER;
    const TYPE_MEMBER_SMS_LOGIN               = SmsCode::TYPE_MEMBER_SMS_LOGIN;
    const TYPE_MEMBER_FORGET_AND_SET_PASSWORD = SmsCode::TYPE_MEMBER_FORGET_AND_SET_PASSWORD;
    const TYPE_MEMBER_CHANGE_EMAIL            = SmsCode::TYPE_MEMBER_CHANGE_EMAIL;
    const TYPE_MEMBER_SET_PAY_PASSWORD        = SmsCode::TYPE_MEMBER_SET_PAY_PASSWORD;
    const TYPE_MEMBER_CHANGE_PHONE            = SmsCode::TYPE_MEMBER_CHANGE_PHONE;
    const TYPE_MEMBER_CHANGE_PHONE_NEW_PHONE  = SmsCode::TYPE_MEMBER_CHANGE_PHONE_NEW_PHONE;


    const OMNI_INCOM_TEMPLATE_CODE = 'muamau_otp_web';

    // 通用验证码
    const COMMON_VERIFY_CODE = '090966';

    private int $type;
    private int $dailyMaxSendTimes;
    private int $sendIntervalSeconds;
    private int $validDurationSeconds;

    /**
     * @param int $type
     * @param int $dailyMaxSendTimes 每日最大发送次数 0表示无限制
     * @param int $sendIntervalSeconds 发送间隔秒数
     * @param int $validDurationSeconds 验证码有效时长秒数 0表示无限制
     */
    private function __construct(int $type, int $dailyMaxSendTimes = 0, int $sendIntervalSeconds = 0, int $validDurationSeconds = 0)
    {
        $this->type                 = $type;
        $this->dailyMaxSendTimes    = $dailyMaxSendTimes;
        $this->sendIntervalSeconds  = $sendIntervalSeconds;
        $this->validDurationSeconds = $validDurationSeconds;
    }

    /**
     * @param int $type
     * @return self
     * @throws DataNotFoundException
     * @throws ModelNotFoundException
     * @throws DbException
     */
    public static function instance(int $type): self
    {
        static $instances = [];
        if (!isset($instances[$type])) {
            $instances[$type] = new self(
                $type,
                (int)Config::getValueByEName(Config::E_NAME_KEY_MAX_CODE_NUM),
                (int)Config::getValueByEName(Config::E_NAME_KEY_MESS_TIME),
                (int)Config::getValueByEName(Config::E_NAME_KEY_MESS_VALID_TIME) * 60
            );
        }

        return $instances[$type];
    }

    /**
     * 发送间隔秒数
     * @return int
     */
    public function sendIntervalSeconds(): int
    {
        return $this->sendIntervalSeconds;
    }

    /**
     * @param PhoneNumber $phoneNumber
     * @param string $ip
     * @throws DataNotFoundException
     * @throws DbException
     * @throws Exception
     * @throws ModelNotFoundException
     * @throws SmsDailySendLimitExceededException
     * @throws SmsIntervalSendLimitExceededException
     * @throws SmsSendFailedException
     */
    public function sendCode(PhoneNumber $phoneNumber, string $ip): void
    {
        // 验证频率限制
        $this->validateSendRate($phoneNumber);

        $verifyCode = self::createVerifyCode();
        if (!$this->sendSms($phoneNumber, $verifyCode)) {
            throw new SmsSendFailedException(lang("验证码发送失败"));
        };

        try {
            SmsCode::create([
                'phone'       => $phoneNumber->number(),
                'sms_code'    => $verifyCode,
                'create_time' => time(),
                'type'        => $this->type,
                'ip'          => $ip,
            ]);
        } catch (\Exception $e) {
            Log::notice($e->getTraceAsString());
            throw new SmsSendFailedException(lang("验证码发送失败"));
        }
    }

    /**
     * 发送短信
     * @param PhoneNumber $phoneNumber
     * @param string $verifyCode
     * @return bool
     */
    private function sendSms(PhoneNumber $phoneNumber, string $verifyCode): bool
    {
        // 发送发送验证码
        try {
            $res = send_sms_new("{$phoneNumber->countryCode()}{$phoneNumber->number()}", $verifyCode, self::OMNI_INCOM_TEMPLATE_CODE);
            if ($res['code'] !== "Success") {
                Log::notice(sprintf("验证码发送失败：%s", json_encode($res)));
                return false;
            }
        } catch (GuzzleException $e) {
            Log::notice($e->getTraceAsString());
            return false;
        }

        return true;
    }

    /**
     * 验证码校验
     * @param PhoneNumber $phoneNumber
     * @param int $type
     * @param string $verifyCode
     * @return void
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \RuntimeException
     * @throws SmsCodeExpiredException
     */
    public function checkCode(PhoneNumber $phoneNumber, string $verifyCode): void
    {
//        if ($verifyCode === self::COMMON_VERIFY_CODE) {
//            return;
//        }

        /** @var SmsCode[] $smsCodes */
        $smsCodes = SmsCode::newModelQuery()
            ->where('phone', $phoneNumber->number())
            ->where('type', $this->type)
            ->order('id', 'DESC')
            ->limit(self::MAX_CHECK_COUNT)
            ->select();

        foreach ($smsCodes as $smsCode) {
            if ($smsCode->checkCode($verifyCode)) {
                if ($smsCode->isExpired($this->validDurationSeconds)) {
                    throw new SmsCodeExpiredException(lang('验证码已过期'));
                }
                return;
            }
        }

        throw new SmsCodeInvalidException(lang('验证码错误'));
    }

    /**
     * 标记验证码已使用
     * @param PhoneNumber $phoneNumber
     * @param string $verifyCode
     * @return void
     */
    public function smsCodeUsed(PhoneNumber $phoneNumber, string $verifyCode): void
    {
        SmsCode::markSmsCodeAsUsed($phoneNumber->number(), $verifyCode);
    }

    /**
     * 验证发送频率
     * @param PhoneNumber $phoneNumber
     * @return void
     * @throws DataNotFoundException
     * @throws DbException
     * @throws Exception
     * @throws ModelNotFoundException
     * @throws SmsDailySendLimitExceededException
     * @throws SmsIntervalSendLimitExceededException
     */
    private function validateSendRate(PhoneNumber $phoneNumber): void
    {
        if ($this->dailyMaxSendTimes > 0) {
            $phoneTodaySendTimes = SmsCode::fetchTodayCountByPhone($phoneNumber->number());
            if ($phoneTodaySendTimes >= $this->dailyMaxSendTimes) {
                throw new SmsDailySendLimitExceededException(lang('发送失败，今日发送次数已达到最大限制'));
            }
        }

        if ($this->sendIntervalSeconds > 0) {
            $lastSmsCode = SmsCode::fetchLastByPhone($phoneNumber->number(), $this->type);
            if ($lastSmsCode && (time() - $lastSmsCode->create_time) < $this->sendIntervalSeconds) {
                throw new SmsIntervalSendLimitExceededException($this->sendIntervalSeconds, lang('发送失败') . ',' . $this->sendIntervalSeconds . lang('s内只能发送一次'));
            }
        }
    }

    /**
     * 生成验证码
     * @return string
     */
    private static function createVerifyCode(): string
    {
        return (string)rand(
            pow(10, (self::DEFAULT_VERIFY_CODE_LENGTH - 1)),
            pow(10, self::DEFAULT_VERIFY_CODE_LENGTH) - 1
        );
    }
}
