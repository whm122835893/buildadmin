<?php

namespace app\admin\model\nft;

use think\facade\Db;
use think\model\relation\BelongsTo;
use think\Model;

/**
 * Collection 模型
 * 数据表：nft_collection
 */
class Collection extends Model
{
    protected $name = 'nft_collection';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    protected $type = ['attributes' => 'json'];

    // 追加计算字段：库存池拆解 + 优先购激活态（getter 见下）
    protected $append = ['pool', 'pre_active'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(Series::class, 'series_id');
    }

    /**
     * 库存池拆解（对齐 houtai pool 口径，与 Blindbox::occupyOf 一致）：
     * stock 即真实可售（订单/空投/盲盒开出均实际扣减）；盲盒奖池为「配置即账面占用」，
     * 需从 stock 预扣防止配置超发；空投净发放/回收/销毁为占用构成展示。
     */
    public function getPoolAttr($value, array $row): array
    {
        $cid = (int) ($row['id'] ?? 0);
        if ($cid <= 0) {
            return [];
        }
        // 盲盒账面占用：奖池配置量 − 已开出
        $bbin = (int) Db::name('nft_blindbox_prize')->where('collection_id', $cid)
            ->sum(Db::raw('quantity - sent'));
        // 空投净发放（藏品任务）：发放 − 撤销
        $airdropped = (int) Db::name('nft_airdrop')->where('target_type', 1)->where('collection_id', $cid)
            ->sum(Db::raw('sent_count - revoke_num'));
        // 回收（已回池，展示构成）/ 销毁（永久减量，展示构成）
        $recycled  = (int) Db::name('nft_user_collection')->where('collection_id', $cid)->where('status', 'recycled')->count();
        $destroyed = (int) Db::name('nft_user_collection')->where('collection_id', $cid)->where('status', 'burned')->count();
        $remain    = max(0, (int) ($row['stock'] ?? 0) - $bbin);
        return [
            'airdropped' => $airdropped,
            'bbin'       => $bbin,
            'destroyed'  => $destroyed,
            'recycled'   => $recycled,
            'remain'     => $remain,
        ];
    }

    /**
     * 优先购激活态：已配置资格 + 发售中 + 当前处于 [优先购开始, 开售) 窗口
     */
    public function getPreActiveAttr($value, array $row): int
    {
        $now = time();
        return ((int) ($row['pre_rule_type'] ?? 0) > 0
            && ($row['sale_status'] ?? '') === 'on_sale'
            && (int) ($row['pre_sale_time'] ?? 0) > 0
            && (int) ($row['start_time'] ?? 0) > 0
            && $now >= (int) $row['pre_sale_time'] && $now < (int) $row['start_time']) ? 1 : 0;
    }
}
