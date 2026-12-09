<?php

namespace app\admin\model\nft;

use think\facade\Db;
use think\Model;

/**
 * Blindbox 模型（对齐 houtai blindbox 标准）
 * 数据表：nft_blindbox
 *
 * 库存模型：奖池配置即账面占用（Σ(quantity-sent)），不实际扣藏品库存；
 * 剩余可投 = total_supply - sold_count - airdropped（airdropped 为独立账）
 */
class Blindbox extends Model
{
    protected $name = 'nft_blindbox';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    protected $append = ['remaining', 'status_text'];

    public function getStatusTextAttr($value, array $data): string
    {
        return (int) ($data['status'] ?? 0) === 1 ? '在售' : '停售';
    }

    public function getRemainingAttr($value, array $data): int
    {
        return max(0, (int) ($data['total_supply'] ?? 0) - (int) ($data['sold_count'] ?? 0) - (int) ($data['airdropped'] ?? 0));
    }

    /**
     * 藏品的盲盒账面占用（未开出部分，保存校验库存池时使用）
     */
    public static function occupyOf(int $collectionId, int $excludeBoxId = 0): int
    {
        $query = Db::name('nft_blindbox_prize')->alias('p')
            ->join('nft_blindbox b', 'b.id = p.box_id')
            ->where('p.collection_id', $collectionId)
            ->where('p.status', 1)
            ->where('b.is_deleted', 0)
            ->whereColumn('p.quantity', '>', 'p.sent');
        if ($excludeBoxId > 0) {
            $query->where('p.box_id', '<>', $excludeBoxId);
        }
        $rows = $query->field(['COALESCE(SUM(p.quantity - p.sent),0) AS total'])->select()->toArray();
        return (int) ($rows[0]['total'] ?? 0);
    }
}
