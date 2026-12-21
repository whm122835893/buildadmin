<?php

namespace app\admin\controller\nft;

use think\facade\Db;
use app\admin\model\nft\StockLog as StockLogModel;

/**
 * 库存池动账流水（对齐 houtai stock_log 标准）
 * 全部库存变动通过 StockLog::record() 自动落流水，本控制器只读
 */
class Stocklog extends Base
{
    /**
     * 流水分页 + 筛选 + 汇总卡
     */
    public function index(): void
    {
        $collectionId = $this->request->get('collection_id/d', 0);
        $type         = $this->request->get('type/d', 0);
        $limit        = $this->request->get('limit/d', 10);
        $page         = $this->request->get('page/d', 1);

        $apply = function ($query) use ($collectionId, $type) {
            if ($collectionId > 0) {
                $query->where('sl.collection_id', $collectionId);
            }
            if ($type > 0) {
                $query->where('sl.type', $type);
            }
        };

        $listQuery = Db::name('nft_stock_log')->alias('sl')
            ->join('nft_collection c', 'c.id = sl.collection_id')
            ->join('user a', 'a.id = sl.admin_id', 'LEFT');
        $apply($listQuery);
        $total = (clone $listQuery)->count();
        $list = $listQuery
            ->field(['sl.*', 'c.name AS collection_name', 'a.nickname AS admin_name'])
            ->order('sl.id', 'desc')
            ->page($page, $limit)
            ->select()
            ->toArray();
        foreach ($list as &$row) {
            $row['type_text']   = StockLogModel::TYPE_MAP[$row['type']] ?? '未知';
            $row['admin_name']  = $row['admin_name'] ?: '系统';
            $row['is_increase'] = $row['num'] > 0 ? 1 : 0;
        }
        unset($row);

        // 汇总：各类型变动量（select() 查询，规避 find() 无条件短路问题）
        $sumQuery = Db::name('nft_stock_log')->alias('sl');
        $apply($sumQuery);
        $sums = $sumQuery->field([
            'COALESCE(SUM(CASE WHEN sl.type IN (1,3,5,6) THEN ABS(sl.num) ELSE 0 END),0) AS out_total',
            'COALESCE(SUM(CASE WHEN sl.type IN (2,4,7,8) AND sl.num > 0 THEN sl.num ELSE 0 END),0) AS in_total',
            'COUNT(*) AS total_rows',
        ])->select()->toArray();
        $sum = $sums[0] ?? ['out_total' => 0, 'in_total' => 0, 'total_rows' => 0];

        $this->success('', [
            'list'     => $list,
            'total'    => $total,
            'summary'  => [
                'out_total'  => (int) $sum['out_total'],
                'in_total'   => (int) $sum['in_total'],
                'total_rows' => (int) $sum['total_rows'],
            ],
            'type_map' => StockLogModel::TYPE_MAP,
        ]);
    }
}
