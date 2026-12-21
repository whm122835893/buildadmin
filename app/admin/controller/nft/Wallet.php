<?php

namespace app\admin\controller\nft;

use think\facade\Db;
use app\admin\model\nft\WalletLog;

/**
 * 钱包流水账本（对齐 houtai 标准：全部动账可查、可按会员/类型/时间筛选）
 */
class Wallet extends Base
{
    /**
     * 流水分页（关联会员昵称，支持会员/类型/关键词/时间范围筛选）
     */
    public function index(): void
    {
        $userId  = $this->request->get('user_id/d', 0);
        $type    = $this->request->get('type/s', '');
        $keyword = $this->request->get('keyword/s', '');
        $start   = $this->request->get('start/d', 0);
        $end     = $this->request->get('end/d', 0);
        $limit   = $this->request->get('limit/d', 10);
        $page    = $this->request->get('page/d', 1);

        $apply = function ($q) use ($userId, $type, $keyword, $start, $end) {
            if ($userId > 0) {
                $q->where('wl.user_id', $userId);
            }
            if ($type !== '') {
                $q->where('wl.type', $type);
            }
            if ($keyword !== '') {
                $q->where('u.nickname|u.username|u.mobile', 'like', '%' . str_replace('%', '\%', $keyword) . '%');
            }
            if ($start > 0) {
                $q->where('wl.createtime', '>=', $start);
            }
            if ($end > 0) {
                $q->where('wl.createtime', '<=', $end);
            }
        };

        $base = Db::name('nft_wallet_log')->alias('wl')->join('user u', 'u.id = wl.user_id');
        $apply($base);
        $total = $base->count();

        $listQuery = Db::name('nft_wallet_log')->alias('wl')->join('user u', 'u.id = wl.user_id');
        $apply($listQuery);
        $list = $listQuery->field('wl.*, u.nickname, u.username')
            ->order('wl.id', 'desc')
            ->page($page, $limit)
            ->select()->toArray();

        // 汇总（当前筛选条件下；注意 find() 无 where/order 会被框架短路跳过，必须用 select()）
        $sumQuery = Db::name('nft_wallet_log')->alias('wl')->join('user u', 'u.id = wl.user_id');
        $apply($sumQuery);
        $rows = $sumQuery->field([
            'COALESCE(SUM(CASE WHEN wl.amount > 0 THEN wl.amount ELSE 0 END),0)'  => 'income',
            'COALESCE(SUM(CASE WHEN wl.amount < 0 THEN -wl.amount ELSE 0 END),0)' => 'expense',
        ])->select()->toArray();
        $row = $rows[0] ?? null;
        $summary = is_array($row) ? array_intersect_key($row, ['income' => 1, 'expense' => 1]) : [];
        $summary = array_merge(['income' => 0, 'expense' => 0], $summary);

        $this->success('', ['list' => $list, 'total' => $total, 'summary' => $summary]);
    }
}
