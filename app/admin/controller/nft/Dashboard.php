<?php

namespace app\admin\controller\nft;

use think\facade\Db;
use app\common\controller\Backend;

/**
 * 数字藏品数据看板
 */
class Dashboard extends Base
{
    protected array $noNeedPermission = ['stats', 'trend', 'recent', 'status', 'tracking'];

    /**
     * 统计数据（总成交额、用户数、在售藏品、链上藏品 + 近 7 日趋势 + 同比）
     */
    public function stats(): void
    {
        $days       = $this->request->get('days/d', 7);
        $days       = in_array($days, [7, 30, 365]) ? $days : 7;
        $totalSales = (float)Db::name('nft_order')->where('status', 'in', ['paid', 'completed'])->sum('pay_price');
        $userCount  = (int)Db::name('user')->where('status', 'enable')->count();
        $onSale     = (int)Db::name('nft_collection')->where('sale_status', 'on_sale')->count();
        $chainCount = (int)Db::name('nft_user_collection')->where('status', 'normal')->count();

        $trendKeys = [
            'revenue'     => ['nft_order', 'createtime', ['status', 'in', ['paid', 'completed']], 'pay_price'],
            'users'       => ['user', 'join_time', null, null],
            'collections' => ['nft_collection', 'createtime', null, null],
            'chain'       => ['nft_user_collection', 'createtime', null, null],
        ];

        $trend  = [];
        $change = [];
        foreach ($trendKeys as $key => $cfg) {
            [$table, $field, $extraWhere, $sumField] = $cfg;
            $nowArr  = $this->dailyCount($table, $field, $extraWhere, $sumField, 0, $days);
            $prevArr = $this->dailyCount($table, $field, $extraWhere, $sumField, $days, $days);
            $trend[$key . '_trend'] = $nowArr;
            $now                    = array_sum($nowArr);
            $prev                   = array_sum($prevArr);
            if ($prev > 0) {
                $change[$key . '_change'] = round(($now - $prev) / $prev * 100, 1);
            } else {
                $change[$key . '_change'] = $now > 0 ? 100 : 0;
            }
        }

        $this->success('', [
            'total_sales'            => $totalSales,
            'user_count'             => $userCount,
            'on_sale_count'          => $onSale,
            'total_user_collections' => $chainCount,
        ] + $trend + $change);
    }

    /**
     * 趋势数据（近 7 天收入 / 退款）
     */
    public function trend(): void
    {
        $range  = $this->request->get('days/d', 7);
        $range  = in_array($range, [7, 30, 365]) ? $range : 7;
        $days   = [];
        $income = [];
        $outcome = [];
        for ($i = $range - 1; $i >= 0; $i--) {
            $start = strtotime(date('Y-m-d', strtotime('-' . $i . ' day')));
            $end   = $start + 86400;
            $days[] = date('m-d', $start);

            $income[] = (float)Db::name('nft_order')
                ->where('status', 'in', ['paid', 'completed'])
                ->where('createtime', 'between', [$start, $end])
                ->sum('pay_price');

            $refund = (float)Db::name('nft_order')
                ->where('status', 'in', ['refunding', 'refunded'])
                ->where('createtime', 'between', [$start, $end])
                ->sum('pay_price');
            $cancel = (float)Db::name('nft_order')
                ->where('status', 'cancelled')
                ->where('createtime', 'between', [$start, $end])
                ->sum('pay_price');
            $outcome[] = round($refund + $cancel, 2);
        }

        $this->success('', [
            'days'          => $days,
            'income'        => $income,
            'sales_amount'  => $income,
            'outcome'       => $outcome,
            'refund_amount' => $outcome,
        ]);
    }

    /**
     * 订单状态分布
     */
    public function status(): void
    {
        $this->success('', [
            'received' => (int)Db::name('nft_order')->where('status', 'completed')->count(),
            'booked'   => (int)Db::name('nft_order')->where('status', 'pending')->count(),
            'progress' => (int)Db::name('nft_order')->where('status', 'in', ['paid', 'refunding'])->count(),
            'canceled' => (int)Db::name('nft_order')->where('status', 'in', ['cancelled', 'refunded'])->count(),
        ]);
    }

    /**
     * 最新订单（手动补关联，避免 JOIN 的 id 歧义）
     */
    public function recent(): void
    {
        $orders = Db::name('nft_order')->order('id', 'desc')->limit(10)->select()->toArray();
        if (!$orders) {
            $this->success('', ['orders' => []]);
        }
        $userIds       = array_unique(array_column($orders, 'user_id'));
        $collectionIds = array_unique(array_column($orders, 'collection_id'));
        $nicknames     = Db::name('user')->where('id', 'in', $userIds)->column('nickname', 'id');
        $names         = Db::name('nft_collection')->where('id', 'in', $collectionIds)->column('name', 'id');

        foreach ($orders as &$order) {
            $order['user']       = ['nickname' => $nicknames[$order['user_id']] ?? ('用户#' . $order['user_id'])];
            $order['collection'] = ['name' => $names[$order['collection_id']] ?? ('藏品#' . $order['collection_id'])];
        }

        $this->success('', ['orders' => $orders]);
    }

    /**
     * 系列销量追踪 Top5
     */
    public function tracking(): void
    {
        $rows = Db::name('nft_order')
            ->field('series_id, SUM(pay_price) AS amount, COUNT(*) AS cnt')
            ->where('status', 'in', ['completed', 'paid', 'refunding'])
            ->group('series_id')
            ->order('amount', 'desc')
            ->limit(5)
            ->select()
            ->toArray();

        if (!$rows) {
            $rows = Db::name('nft_collection')
                ->field('id AS series_id')
                ->where('sale_status', 'in', ['on_sale', 'sold_out'])
                ->where('status', 'normal')
                ->order('weigh', 'desc')
                ->limit(5)
                ->select()
                ->toArray();
            foreach ($rows as &$r) {
                $r['amount'] = 0;
                $r['cnt']    = 0;
            }
        }

        $seriesIds = array_column($rows, 'series_id');
        $names     = Db::name('nft_series')->where('id', 'in', $seriesIds)->column('name', 'id');
        foreach ($rows as &$r) {
            $r['name']   = $names[$r['series_id']] ?? ('系列 #' . $r['series_id']);
            $r['amount'] = (float)$r['amount'];
        }

        $this->success('', ['items' => $rows]);
    }

    /**
     * 取某表近 7 天（或前 7 天）的每日汇总
     */
    private function dailyCount(string $table, string $field, ?array $extraWhere, ?string $sumField, int $offsetDays, int $days = 7): array
    {
        $res = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $start = strtotime(date('Y-m-d', strtotime('-' . ($i + $offsetDays) . ' day')));
            $end   = $start + 86400;
            $query = Db::name($table)->where($field, 'between', [$start, $end]);
            if ($extraWhere) {
                $query->where($extraWhere[0], $extraWhere[1], $extraWhere[2]);
            }
            $res[] = $sumField ? (float)$query->sum($sumField) : (int)$query->count();
        }
        return $res;
    }
}
