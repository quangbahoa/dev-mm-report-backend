<?php

namespace app\internal\model;

use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\exception\DbException;
use think\Model;

/**
 * 配置 基础类
 *
 * @property-read int $id ID
 * @property-read string $ename 英文名
 * @property-read string|null $value 值
 */
class Config extends Model
{
    const E_NAME_KEY_WEB_URL                     = 'weburl';
    const E_NAME_KEY_WEB_TITLE                   = 'webtitle';
    const E_NAME_KEY_MAX_CODE_NUM                = 'maxcodenum';      // 短信验证码每天最大请求次数
    const E_NAME_KEY_MESS_TIME                   = 'messtime';        // 短信发送间隔时间（秒）
    const E_NAME_KEY_MESS_VALID_TIME             = 'mess_valid_time'; // 短信验证码有效时间(分钟)
    const E_NAME_KEY_DEFAULT_FREIGHT             = 'default_freight';
    const E_NAME_KEY_WEB_EMAIL                   = 'web_eamil';
    const E_NAME_KEY_EMAIL_HOST                  = 'email_host';
    const E_NAME_KEY_EMAIL_PORT                  = 'email_port';
    const E_NAME_KEY_EMAIL_NAME                  = 'email_name';
    const E_NAME_KEY_EMAIL_SMTP                  = 'email_smtp';
    const E_NAME_KEY_BALANCE_WITHDRAW_MIN_AMOUNT = 'balance_withdraw_min_money';
    const E_NAME_KEY_BALANCE_WITHDRAW_MAX_NUMBER = 'balance_withdraw_max_number';


    // 只读字段
    protected $readonly = ['id', 'ename'];

    // 字段类型或者格式转换
    protected $type = [
        'id'    => 'integer',
        'ename' => 'string',  // 英文名
        'value' => 'string', // 值
    ];

    /**
     * 配置 缓存
     *
     * @var array
     */
    protected static array $_configs;

    const INDEX_KEY_ENAME_KEY = 'ename';
    /**
     * @var array<string, array<scalar, static>>
     */
    protected static array $_indices;

    /**
     * 获取配置
     *
     * @return static[]
     * @throws DbException
     */
    public static function configs(): array
    {
        if (!isset(static::$_configs)) {
            static::$_configs = static::all();
        }

        return static::$_configs;
    }

    /**
     * 获取 ename 值
     *
     * @param string $eNameKey
     * @param mixed $default
     * @return mixed
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function getValueByEName(string $eNameKey, $default = null)
    {
        if (!isset(static::$_indices[self::INDEX_KEY_ENAME_KEY])) {
            $configs = static::configs();

            static::$_indices[self::INDEX_KEY_ENAME_KEY] = array_reduce($configs, function (array $carry, Config $config) {
                $carry[$config->getAttr('ename')] = $config;
                return $carry;
            }, []);
        }

        $config = static::$_indices[self::INDEX_KEY_ENAME_KEY][$eNameKey];

        return $config ? $config->getAttr('value') : $default;
    }
}
