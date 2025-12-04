<?php

namespace app\api\model;

use app\internal\model\ShopAdmin;
use app\internal\model\traits\fetcher\IDFetcher;
use app\internal\model\traits\ModelName;
use app\internal\model\traits\NewModelQuery;
use think\Db;
use think\db\exception\DataNotFoundException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;
use think\Exception;
use think\exception\DbException;
use think\exception\PDOException;

/**
 * 店铺
 *
 * @method Query|static whereByOpened() 营业中 查询范围
 * @use static::scopeWhereByOpened()
 *
 * @method Query|static whereByEntryDepositPaid() 缴纳了入驻保证金 查询范围
 * @use static::scopeWhereByEntryDepositPaid()
 */
final class Shops extends \app\internal\model\Shops
{
    use IDFetcher, NewModelQuery, ModelName;

    /**
     * 定义全局的查询范围
     *
     * @param Query $query
     * @return void
     */
    protected static function base(Query $query): void
    {
        $query->where('normal', self::NORMAL_TRUE);
    }

    /**
     * 店铺入驻保证金已缴纳 查询范围
     *
     * @param Query $query
     * @return void
     */
    public function scopeWhereByEntryDepositPaid(Query $query): void
    {
        $alias = self::modelName();
        $query->alias($alias)->where(function (Query $query) use ($alias) {
            $query->whereExists(
                (new ShopAdmin)
                    ->fetchSql()
                    ->whereByEntryDepositPaid()
                    ->whereExp('shop_id', "= `{$alias}`.`id`")
                    ->column('1')
            );
        });
    }

    /**
     * 店铺 销售量 增加
     *
     * @param int $id
     * @param int $volume
     * @return void
     * @throws PDOException
     * @throws Exception
     */
    public static function incrSalesVolume(int $id, int $volume): void
    {
        if ($volume <= 0) {
            throw new \InvalidArgumentException('volume must be greater than 0');
        }

        $db = (new self)->db();
        $db->startTrans();
        try {
            (new self)->where('id', $id)->setInc('sale_num', $volume);
            $db->commit();
        } catch (\Exception $e) {
            $db->rollback();
            throw $e;
        }
    }

    /**
     * 获取 推荐店铺列表
     *
     * @param int $rows
     * @return array
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public static function fetchListByRecommend(int $rows = 10): array
    {
        if ($rows <= 0) {
            throw new \InvalidArgumentException('rows must be greater than 0');
        }
        return (new self)->whereByOpened()
            ->order('sort', 'desc')
            ->order('id', 'desc')
            ->limit($rows)
            ->select();
    }

    // 旧

    public function getRecommendShops($num)
    {
        $shops = Db::name('shops')
            ->field('id,shop_name,contacts,telephone,zalo,logo,sale_num')
            ->where(['open_status' => 1, 'normal' => 1])
            ->order('sort', 'desc')
            ->order('update_time', 'desc')
            ->limit($num)
            ->select();

        return $shops;
    }

    public function getRecommendShops1($num)
    {
        $myShop = Db::name("shops")
            ->where(['open_status' => 1, 'normal' => 1])
            ->whereIn('id', [39, 40])
            ->order('update_time', 'desc')
            ->select();
        if ($myShop) {
            $num = 10;
        }
        dump($myShop);
        die;
        $allShop = Db::name('shops')
            ->where(['open_status' => 1, 'normal' => 1])
            ->order('update_time', 'desc')
            ->limit($num)
            ->select();
        if ($myShop && $allShop) {
            $shops = array_merge($myShop, $allShop);
        } else {
            $shops = $allShop;
        }
        return $shops;
    }


    public function isHoliday($shop_id)
    {
        return Db::name('shop_date')->alias('a')
            ->join('shop_vacation b', 'a.vacation_id=b.id')
            ->where(['a.date' => date('Y-m-d'), 'b.shop_id' => $shop_id, 'b.is_end' => 0])
            ->find() ? 1 : 0;
    }

    public function getShopBanner($shop_id, $type)
    {
        return Db::name('shop_banner')->where(['shop_id' => $shop_id, 'status' => 1, 'is_on' => 1, 'type' => $type])->order('sort asc')->select();
    }

    public function isFollowShop($shop_id, $user_id)
    {
        return Db::name('coll_shops')->where(['user_id' => $user_id, 'shop_id' => $shop_id])->find() ? 1 : 0;
    }

    public function getShopIcon($tag_id)
    {
        return Db::name('shop_tag')->where(['id' => $tag_id])->value('img');
    }
}
