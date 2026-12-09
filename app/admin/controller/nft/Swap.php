<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Swap as SwapModel;
use app\admin\model\nft\StockLog;
use app\admin\model\nft\OperLog;

/**
 * 藏品置换（对齐 houtai swap 标准）
 *
 * 置换闭环：付出藏品持仓销毁 → 换入藏品扣库存发放新持仓 → 双向库存流水
 * 与 Merge（多合一连产物）不同，Swap 是 1:1/N:N 的等量置换
 */
class Swap extends Base
{
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'swap_no';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user', 'outCollection', 'inCollection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new SwapModel();
    }

    /**
     * 发起并执行置换（事务闭环）
     */
    public function create(): void
    {
        $userId   = $this->request->param('user_id/d', 0);
        $outCid   = $this->request->param('out_collection_id/d', 0);
        $outNum   = max(1, $this->request->param('out_num/d', 1));
        $inCid    = $this->request->param('in_collection_id/d', 0);
        $inNum    = max(1, $this->request->param('in_num/d', 1));
        $remark   = $this->request->param('remark/s', '');

        if ($userId <= 0) {
            $this->error('请选择置换用户');
        }
        if ($outCid <= 0 || $inCid <= 0) {
            $this->error('请选择付出与换入藏品');
        }
        if ($outCid === $inCid) {
            $this->error('付出与换入不能是同一藏品');
        }
        $user = Db::name('user')->where('id', $userId)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        $outCol = Db::name('nft_collection')->where('id', $outCid)->find();
        $inCol  = Db::name('nft_collection')->where('id', $inCid)->find();
        if (!$outCol || !$inCol) {
            $this->error('藏品不存在');
        }
        if ((int) $inCol['stock'] < $inNum) {
            $this->error('换入藏品「' . $inCol['name'] . '」库存不足（剩余 ' . (int) $inCol['stock'] . ' 份）');
        }
        // 付出持仓校验：可用（normal）数量
        $holds = Db::name('nft_user_collection')->where('user_id', $userId)
            ->where('collection_id', $outCid)->where('status', 'normal')
            ->order('id', 'asc')->limit($outNum)->select()->toArray();
        if (count($holds) < $outNum) {
            $this->error('该用户「' . $outCol['name'] . '」可用持仓仅 ' . count($holds) . ' 件，不足 ' . $outNum . ' 件');
        }

        Db::startTrans();
        try {
            $swapNo = 'SW' . date('YmdHis') . mt_rand(100, 999);
            $adminId = $this->auth->id ?? 0;

            // 1) 付出持仓销毁
            Db::name('nft_user_collection')->where('id', 'in', array_column($holds, 'id'))
                ->update(['status' => 'burned', 'updatetime' => time()]);

            // 2) 换入：扣库存 + 发放新持仓 + 链上记录（复用 grantReward 的发放逻辑语义，独立实现保证事务内可控）
            Db::name('nft_collection')->where('id', $inCid)->dec('stock', $inNum)->update();
            for ($i = 0; $i < $inNum; $i++) {
                $tokenId = '0x' . bin2hex(random_bytes(16));
                $ucId = Db::name('nft_user_collection')->insertGetId([
                    'user_id'       => $userId,
                    'collection_id' => $inCid,
                    'series_id'     => (int) ($inCol['series_id'] ?: 0),
                    'token_id'      => $tokenId,
                    'chain_address' => $inCol['chain_address'] ?? '',
                    'source'        => 'reward',
                    'quantity'      => 1,
                    'status'        => 'normal',
                    'createtime'    => time(),
                    'updatetime'    => time(),
                ]);
                Db::name('nft_chain_log')->insert([
                    'type'             => 'transfer',
                    'collection_id'    => $inCid,
                    'user_id'          => $userId,
                    'token_id'         => $tokenId,
                    'contract_address' => $inCol['chain_address'] ?? '',
                    'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                    'block_number'     => random_int(1000000, 9999999),
                    'status'           => 'success',
                    'chain_response'   => json_encode(['user_collection_id' => $ucId, 'swap_no' => $swapNo], JSON_UNESCAPED_UNICODE),
                    'remark'           => '置换发放，置换单号：' . $swapNo,
                    'createtime'       => time(),
                    'updatetime'       => time(),
                ]);
            }

            // 3) 库存动账流水（置换占用：仅换入端扣库存池；付出端销毁的是用户持仓，库存池不变，动账记于置换单本身）
            StockLog::record($inCid, 3, -$inNum, '置换单 ' . $swapNo, $adminId);

            // 4) 置换单落库
            $this->model->save([
                'swap_no'           => $swapNo,
                'user_id'           => $userId,
                'out_collection_id' => $outCid,
                'out_num'           => $outNum,
                'in_collection_id'  => $inCid,
                'in_num'            => $inNum,
                'status'            => 1,
                'remark'            => $remark,
                'admin_id'          => $adminId,
            ]);
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('置换失败：' . $e->getMessage());
        }

        OperLog::record('藏品置换', '执行置换', '置换单#' . $this->model->id,
            $outCol['name'] . 'x' . $outNum . ' 换 ' . $inCol['name'] . 'x' . $inNum);
        $this->success('置换完成', ['swap_no' => $swapNo]);
    }

    /**
     * 标记待处理单为失败（仅待处理可标记）
     */
    public function mark(): void
    {
        $id     = $this->request->param('id/d', 0);
        $status = $this->request->param('status/d', 0);
        if (!in_array($status, [2], true)) {
            $this->error('仅支持标记为「已失败」');
        }
        $row = $this->model->find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }
        if ((int) $row->status !== 0) {
            $this->error('仅「待处理」状态的置换单可标记');
        }
        $row->save(['status' => 2, 'admin_id' => $this->auth->id ?? 0]);
        OperLog::record('藏品置换', '标记失败', '置换单#' . $id, $row->swap_no);
        $this->success('已标记为失败');
    }
}
