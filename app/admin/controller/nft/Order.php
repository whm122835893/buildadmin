<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Order as OrderModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 订单管理
 */
class Order extends Base
{
    /**
     * @var object
     * @phpstan-var OrderModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'id,order_no';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user', 'collection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new OrderModel();
    }

    /**
     * 下单校验（参照 houtai 标准）：发售状态 / 库存 / 优先购窗口资格与限购 / 每人限购
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $this->checkPurchase($this->request->post());
        }
        parent::add();
    }

    /**
     * 购买规则校验
     * 优先购窗口 = 优先购开始时间 ~ 开售时间：窗口内仅资格用户可买，限购 pre_limit 份
     * 窗口外开售后：按藏品 max_per_user 每人限购（0 不限）
     */
    private function checkPurchase(array $data): void
    {
        $userId       = (int) ($data['user_id'] ?? 0);
        $collectionId = (int) ($data['collection_id'] ?? 0);
        $quantity     = max(1, (int) ($data['quantity'] ?? 1));
        if (!$userId) {
            $this->error('请选择下单用户');
        }
        // 未实名禁交易拦截（kyc_block_trade=1 时生效）
        if (($kycBlock = \app\common\library\Kyc::tradeBlockReason($userId)) !== '') {
            $this->error($kycBlock);
        }
        if (!$collectionId) {
            $this->error('请选择藏品');
        }
        $col = Db::name('nft_collection')->where('id', $collectionId)->find();
        if (!$col) {
            $this->error('藏品不存在，无法下单');
        }
        $name = (string) $col['name'];
        if ($col['sale_status'] === 'sold_out') {
            $this->error('藏品「' . $name . '」已售罄，无法下单');
        }
        if ($col['sale_status'] === 'ended') {
            $this->error('藏品「' . $name . '」已结束发售，无法下单');
        }
        if ($col['sale_status'] === 'not_started') {
            $this->error('藏品「' . $name . '」尚未发售，无法下单');
        }
        if ((int) $col['stock'] < $quantity) {
            $this->error('藏品「' . $name . '」库存不足（剩余 ' . (int) $col['stock'] . ' 份）');
        }

        $now      = time();
        $startTs  = (int) ($col['start_time'] ?? 0);
        $preTs    = (int) ($col['pre_sale_time'] ?? 0);
        $preType  = (int) ($col['pre_rule_type'] ?? 0);
        $bought   = $this->purchasedQty($userId, $collectionId);

        if ($startTs > 0 && $now < $startTs) {
            // 公开开售前：仅优先购窗口内的资格用户可买
            if ($preType > 0 && $preTs > 0) {
                if ($now < $preTs) {
                    $this->error('优先购窗口尚未开始（' . date('Y-m-d H:i', $preTs) . ' 起），公开开售时间：' . date('Y-m-d H:i', $startTs));
                }
                if (!$this->hasPreQualification($userId, $preType, $col)) {
                    $this->error('当前处于优先购窗口期，该用户暂无优先购资格');
                }
                $preLimit = max(1, (int) $col['pre_limit']);
                if ($bought + $quantity > $preLimit) {
                    $this->error('优先购窗口内每人限购 ' . $preLimit . ' 份，该用户已购 ' . $bought . ' 份');
                }
            } else {
                $this->error('藏品「' . $name . '」尚未开售（' . date('Y-m-d H:i', $startTs) . ' 开售）');
            }
        } else {
            // 公开开售后：每人限购
            $maxPer = (int) ($col['max_per_user'] ?? 0);
            if ($maxPer > 0 && $bought + $quantity > $maxPer) {
                $this->error('每人限购 ' . $maxPer . ' 份，该用户已购 ' . $bought . ' 份');
            }
        }
    }

    /**
     * 优先购资格校验：1=持有指定藏品（持有中即可）/ 2=白名单用户（全站白名单或指定藏品白名单）
     */
    private function hasPreQualification(int $userId, int $preType, array $col): bool
    {
        if ($preType === 1) {
            $ids = array_filter(array_map('intval', explode(',', (string) ($col['pre_rule_value'] ?? ''))));
            if (!$ids) {
                return false;
            }
            return (bool) Db::name('nft_user_collection')->where('user_id', $userId)
                ->where('collection_id', 'in', $ids)->where('status', 'normal')->count();
        }
        if ($preType === 2) {
            return (bool) Db::name('nft_whitelist')->where('user_id', $userId)->where('status', 'normal')
                ->where(function ($q) use ($col) {
                    $q->where('collection_id', 0)->whereOr('collection_id', (int) $col['id']);
                })->count();
        }
        return false;
    }

    /**
     * 用户对某藏品的有效购买量（待支付 + 已支付 + 已完成，取消/退款不计）
     */
    private function purchasedQty(int $userId, int $collectionId): int
    {
        return (int) Db::name('nft_order')->where('user_id', $userId)
            ->where('collection_id', $collectionId)
            ->where('status', 'in', ['pending', 'paid', 'completed'])
            ->sum('quantity');
    }

    /**
     * 订单详情
     */
    public function detail(): void
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->model->with(['user', 'collection'])->find($id);
        if (!$row) {
            $this->error('订单不存在');
        }
        $this->success('', ['row' => $row]);
    }

    /**
     * 批量确认支付（线下/链上支付到账核对后手动确认，使订单进入可发货状态）
     */
    public function pay(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择订单');
        }
        $count = $this->model->where('id', 'in', $ids)
            ->where('status', 'pending')
            ->where('pay_status', 'unpaid')
            ->update(['status' => 'paid', 'pay_status' => 'paid', 'pay_time' => time(), 'updatetime' => time()]);
        if (!$count) {
            $this->error('所选订单均不是待支付状态，无法确认支付');
        OperLog::record('订单管理', '确认支付', '订单#' . implode(',', $ids), '共确认支付 ' . $count . ' 笔');
        }
        $this->success('操作成功，共确认支付 ' . $count . ' 笔订单');
    }

    /**
     * 批量完成（完成即发货：按数量逐件发放用户藏品）
     */
    public function complete(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择订单');
        }
        $rows = $this->model->where('id', 'in', $ids)->where('status', 'paid')->select();
        if ($rows->isEmpty()) {
            $this->error('所选订单均不是已支付状态（待支付订单请先「确认支付」）');
        }
        $count = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                $collection = Db::name('nft_collection')->where('id', $row->collection_id)->find();
                if (!$collection) {
                    $this->error('订单 ' . $row->order_no . '：藏品不存在，无法发放');
                }
                $quantity = max(1, (int)$row->quantity);
                for ($i = 0; $i < $quantity; $i++) {
                    $tokenId = '0x' . bin2hex(random_bytes(16));
                    $ucId    = Db::name('nft_user_collection')->insertGetId([
                        'user_id'        => $row->user_id,
                        'collection_id'  => $row->collection_id,
                        'series_id'      => $row->series_id,
                        'token_id'       => $tokenId,
                        'chain_address'  => $collection['chain_address'],
                        'owner_address'  => $collection['creator_address'],
                        'source'         => 'purchase',
                        'source_id'      => $row->id,
                        'purchase_price' => $row->price,
                        'quantity'       => 1,
                        'status'         => 'normal',
                        'createtime'     => time(),
                        'updatetime'     => time(),
                    ]);
                    Db::name('nft_chain_log')->insert([
                        'type'             => 'transfer',
                        'collection_id'    => $row->collection_id,
                        'user_id'          => $row->user_id,
                        'token_id'         => $tokenId,
                        'contract_address' => $collection['chain_address'],
                        'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                        'block_number'     => random_int(1000000, 9999999),
                        'status'           => 'success',
                        'chain_response'   => json_encode(['user_collection_id' => $ucId, 'order_no' => $row->order_no], JSON_UNESCAPED_UNICODE),
                        'remark'           => '订单发放，订单号：' . $row->order_no,
                        'createtime'       => time(),
                        'updatetime'       => time(),
                    ]);
                }
                // 销量累计（空投/转赠不计入销量）
                Db::name('nft_collection')->where('id', $row->collection_id)->inc('sold_count', $quantity)->update();
                // 库存售罄自动转态
                $stock = Db::name('nft_collection')->where('id', $row->collection_id)->value('stock');
                if ((int)$stock <= 0) {
                    Db::name('nft_collection')->where('id', $row->collection_id)
                        // 售罄自动转态（售罄≠结束：不写 end_time，藏品仍展示，仅停止购买；可补货后重新开售）
                        ->where('sale_status', 'on_sale')->update(['sale_status' => 'sold_out', 'updatetime' => time()]);
                }
                $row->save(['status' => 'completed', 'updatetime' => time()]);
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('操作失败：' . $e->getMessage());
        OperLog::record('订单管理', '完成', '订单#' . implode(',', $ids), '共完成 ' . $count . ' 笔并发放藏品');
        }
        $this->success('操作成功，共完成 ' . $count . ' 笔订单并发放藏品');
    }

    /**
     * 批量取消（回滚库存）
     */
    public function cancel(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择订单');
        }
        $list = $this->model->where('id', 'in', $ids)->where('status', 'pending')->select();
        if ($list->isEmpty()) {
            $this->error('所选订单均不是待支付状态，无法取消');
        }
        $count = 0;
        Db::startTrans();
        try {
            foreach ($list as $row) {
                $row->save(['status' => 'cancelled', 'updatetime' => time()]);
                Db::name('nft_collection')->where('id', $row->collection_id)->inc('stock', (int)$row->quantity)->update();
                \app\admin\model\nft\StockLog::record((int) $row->collection_id, 7, (int) $row->quantity, '订单 ' . $row->order_no . ' 回补');
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('操作失败：' . $e->getMessage());
        OperLog::record('订单管理', '取消', '订单#' . implode(',', $ids), '共取消 ' . $count . ' 笔');
        }
        $this->success('操作成功，共取消 ' . $count . ' 笔订单，库存已回滚');
    }

    /**
     * 批量退款（已发放的藏品同步回收）
     */
    public function refund(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择订单');
        }
        $list = $this->model->where('id', 'in', $ids)->where('status', 'in', ['paid', 'completed'])->select();
        if ($list->isEmpty()) {
            $this->error('所选订单均不是已支付/已完成状态，无法退款');
        }
        $count = 0;
        Db::startTrans();
        try {
            foreach ($list as $row) {
                $row->save(['status' => 'refunded', 'pay_status' => 'refunded', 'updatetime' => time()]);
                // 库存回滚
                Db::name('nft_collection')->where('id', $row->collection_id)->inc('stock', (int)$row->quantity)->update();
                \app\admin\model\nft\StockLog::record((int) $row->collection_id, 7, (int) $row->quantity, '订单 ' . $row->order_no . ' 回补');
                // 已发放的藏品（完成订单）回收销毁
                $issued = Db::name('nft_user_collection')
                    ->where('source', 'purchase')
                    ->where('source_id', $row->id)
                    ->where('user_id', $row->user_id)
                    ->where('status', 'normal')
                    ->select();
                foreach ($issued as $uc) {
                    Db::name('nft_user_collection')->where('id', $uc['id'])->update([
                        'status' => 'burned', 'updatetime' => time(),
                    ]);
                    Db::name('nft_chain_log')->insert([
                        'type'             => 'burn',
                        'collection_id'    => $row->collection_id,
                        'user_id'          => $row->user_id,
                        'token_id'         => $uc['token_id'],
                        'contract_address' => $uc['chain_address'],
                        'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                        'block_number'     => random_int(1000000, 9999999),
                        'status'           => 'success',
                        'chain_response'   => json_encode(['refund_order_no' => $row->order_no], JSON_UNESCAPED_UNICODE),
                        'remark'           => '退款回收藏品，订单号：' . $row->order_no,
                        'createtime'       => time(),
                        'updatetime'       => time(),
                    ]);
                }
                // 销量回退（防止 unsigned 下溢）
                $refundCount = count($issued);
                if ($refundCount > 0) {
                    Db::name('nft_collection')->where('id', $row->collection_id)
                        ->where('sold_count', '>=', $refundCount)->dec('sold_count', $refundCount)->update();
                }
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('退款失败：' . $e->getMessage());
        OperLog::record('订单管理', '退款', '订单#' . implode(',', $ids), '共退款 ' . $count . ' 笔');
        }
        $this->success('操作成功，共退款 ' . $count . ' 笔订单，库存已回滚，已发放藏品已回收');
    }

    /**
     * 导出订单列表 CSV（按筛选，上限 5000 条）
     */
    public function export(): void
    {
        $keyword = $this->request->get('keyword/s', '');
        $status  = $this->request->get('status/s', '');
        $where = [];
        if ($keyword !== '') {
            $kw = str_replace('%', '\%', $keyword);
            $userIds = Db::name('user')->whereLike('nickname|username|mobile', '%' . $kw . '%')->column('id');
            $colIds  = Db::name('nft_collection')->whereLike('name', '%' . $kw . '%')->column('id');
            $where[] = ['order_no', 'like', '%' . $kw . '%'];
        }
        $q = OrderModel::order('id', 'desc')->limit(5000);
        if ($status !== '') {
            $q = $q->where('status', $status);
        }
        if ($keyword !== '') {
            $q = $q->where(function ($query) use ($kw, $userIds, $colIds) {
                $query->whereOr('order_no', 'like', '%' . $kw . '%');
                if ($userIds) $query->whereOr('user_id', 'in', $userIds);
                if ($colIds) $query->whereOr('collection_id', 'in', $colIds);
            });
        }
        $rows = $q->select()->toArray();
        $userMap = Db::name('user')->column('nickname', 'id');
        $colMap  = Db::name('nft_collection')->column('name', 'id');
        $stMap   = ['pending'=>'待支付','paid'=>'已支付','cancelled'=>'已取消','refunding'=>'退款中','refunded'=>'已退款','completed'=>'已完成'];
        $payMap  = ['balance'=>'余额','alipay'=>'支付宝','wechat'=>'微信','chain'=>'链上'];
        $payStMap= ['unpaid'=>'未支付','paid'=>'已支付','refunded'=>'已退款'];
        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                $r['id'], $r['order_no'], $userMap[$r['user_id']] ?? ('#' . $r['user_id']),
                $colMap[$r['collection_id']] ?? ('#' . $r['collection_id']),
                $r['quantity'], $r['total_price'], $r['discount'], $r['pay_price'],
                $payMap[$r['pay_type']] ?? $r['pay_type'],
                $payStMap[$r['pay_status']] ?? $r['pay_status'],
                $stMap[$r['status']] ?? $r['status'],
                $r['pay_time'] ? date('Y-m-d H:i:s', (int) $r['pay_time']) : '-',
                $r['createtime'] ? date('Y-m-d H:i:s', (int) $r['createtime']) : '-',
            ];
        }
        $this->exportCsv('订单列表', ['ID','订单号','买家','藏品','数量','总价(元)','优惠(元)','实付(元)','支付方式','支付状态','订单状态','支付时间','下单时间'], $data);
    }
}
