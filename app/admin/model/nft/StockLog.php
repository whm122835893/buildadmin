<?php

namespace app\admin\model\nft;

use think\facade\Db;
use think\Model;

/**
 * 库存池动账流水模型（对齐 houtai stock_log 标准）
 *
 * 全局库存记账入口：任何库存变动都应通过 record() 落流水，
 * 流水含变动前后快照，保证库存可追溯可对账。
 */
class StockLog extends Model
{
    protected $name = 'nft_stock_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = false;

    public const TYPE_MAP = [
        1 => '销毁',
        2 => '回收',
        3 => '置换占用',
        4 => '置换回补',
        5 => '活动发放',
        6 => '订单扣减',
        7 => '退款回补',
        8 => '后台调整',
        9 => '盲盒开出',
    ];

    /**
     * 库存记账（约定：在库存变动之后、同一事务内调用；快照按本次 num 反推变动前值）
     *
     * @param int    $collectionId 藏品ID
     * @param int    $type         变动类型（见 TYPE_MAP）
     * @param int    $num          变动数量（正=增加，负=减少，与真实库存变动方向一致）
     * @param string $ref          关联单据/说明
     * @param int    $adminId      操作管理员（0=系统）
     */
    public static function record(int $collectionId, int $type, int $num, string $ref = '', int $adminId = 0): void
    {
        if ($num === 0) {
            return;
        }
        // 调用时机约定为「变动后」，当前库存即变动后值
        $after  = (int) Db::name('nft_collection')->where('id', $collectionId)->value('stock');
        $before = $after - $num;
        Db::name('nft_stock_log')->insert([
            'collection_id' => $collectionId,
            'type'          => $type,
            'num'           => $num,
            'before_stock'  => $before,
            'after_stock'   => $after,
            'ref'           => mb_substr($ref, 0, 100),
            'admin_id'      => $adminId,
            'createtime'    => time(),
        ]);
    }
}
