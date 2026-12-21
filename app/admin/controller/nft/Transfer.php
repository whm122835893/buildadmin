<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Transfer as TransferModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 转赠管理
 */
class Transfer extends Base
{
    /**
     * @var object
     * @phpstan-var TransferModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'sn';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['fromUser', 'toUser'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new TransferModel();
    }

    /**
     * 通过转赠（校验持有人身份/藏品状态/锁定态/重复申请，通过后写入链上转移记录）
     */
    public function approve(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要处理的申请');
        }
        $rows = $this->model->where('id', 'in', $ids)->where('status', 'pending')->select();
        if ($rows->isEmpty()) {
            $this->error('所选申请均不是待审核状态');
        }
        // 校验放到事务外
        foreach ($rows as $row) {
            $uc = Db::name('nft_user_collection')->where('id', $row->user_collection_id)->find();
            if (!$uc) {
                $this->error('转赠申请 #' . $row->id . '：对应藏品不存在');
            }
            if ($uc['user_id'] != $row->from_user_id) {
                $this->error('转赠申请 #' . $row->id . '：发起人已不是该藏品持有人，请拒绝');
            }
            if ($uc['status'] != 'normal' || $uc['is_locked']) {
                $this->error('转赠申请 #' . $row->id . '：藏品当前状态不可转赠（寄售锁定/已转让/已销毁）');
            }
            if (!Db::name('user')->where('id', $row->to_user_id)->find()) {
                $this->error('转赠申请 #' . $row->id . '：接收用户不存在');
            }
            // 未实名禁交易拦截（kyc_block_trade=1 时生效）：发起方与接收方都需实名
            if (($kycBlockFrom = \app\common\library\Kyc::tradeBlockReason((int) $row->from_user_id)) !== '') {
                $this->error('转赠申请 #' . $row->id . ' 发起方：' . $kycBlockFrom);
            }
            if (($kycBlockTo = \app\common\library\Kyc::tradeBlockReason((int) $row->to_user_id)) !== '') {
                $this->error('转赠申请 #' . $row->id . ' 接收方：' . $kycBlockTo);
            }
        }
        $count = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                $uc = Db::name('nft_user_collection')->where('id', $row->user_collection_id)->find();
                if (!$uc || $uc['user_id'] != $row->from_user_id || $uc['status'] != 'normal' || $uc['is_locked']) {
                    // 事务中二次校验，防止并发状态下被其他操作抢先处理
                    continue;
                }
                Db::name('nft_user_collection')->where('id', $uc['id'])->update([
                    'user_id'    => $row->to_user_id,
                    'source'     => 'transfer',
                    'updatetime' => time(),
                ]);
                Db::name('nft_chain_log')->insert([
                    'type'             => 'transfer',
                    'collection_id'    => $uc['collection_id'],
                    'user_id'          => $row->to_user_id,
                    'token_id'         => $uc['token_id'],
                    'contract_address' => $uc['chain_address'],
                    'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                    'block_number'     => random_int(1000000, 9999999),
                    'status'           => 'success',
                    'chain_response'   => json_encode(['from_user_id' => $row->from_user_id, 'to_user_id' => $row->to_user_id], JSON_UNESCAPED_UNICODE),
                    'remark'           => '后台审核转赠，申请单号：' . $row->sn,
                    'createtime'       => time(),
                    'updatetime'       => time(),
                ]);
                $row->save([
                    'status'        => 'success',
                    'chain_tx_hash' => '0x' . bin2hex(random_bytes(32)),
                    'updatetime'    => time(),
                ]);
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('操作失败：' . $e->getMessage());
        }
        OperLog::record('转赠管理', '审核通过', '转赠#' . implode(',', $ids), '共通过 ' . $count . ' 条');
        $this->success('操作成功，已通过 ' . $count . ' 条转赠申请');
    }

    /**
     * 拒绝转赠
     */
    public function reject(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要处理的申请');
        }
        $count = $this->model->where('id', 'in', $ids)
            ->where('status', 'pending')
            ->update(['status' => 'rejected', 'updatetime' => time()]);
        OperLog::record('转赠管理', '拒绝', '转赠#' . implode(',', $ids), '共拒绝 ' . $count . ' 条');
        $this->success('操作成功，已拒绝 ' . $count . ' 条转赠申请');
    }

    /**
     * 撤销转赠（对齐 houtai 标准：仅「转赠成功」可撤销；校验接收方仍持有且未再次流转；
     * 撤销后持仓回收至转出方，原因必填落审计）
     */
    public function revoke(): void
    {
        $id     = $this->request->post('id/d', 0);
        $reason = trim((string) $this->request->post('reason/s', ''));
        if ($reason === '' || mb_strlen($reason) > 100) {
            $this->error('请填写撤销原因（100 字以内）');
        }
        $t = $this->model->find($id);
        if (!$t) {
            $this->error('转赠记录不存在');
        }
        if ($t->status !== 'success') {
            $this->error('仅「转赠成功」的转赠可撤销');
        }
        $uc = Db::name('nft_user_collection')->where('id', $t->user_collection_id)->find();
        if (!$uc) {
            $this->error('对应藏品持仓不存在，无法撤销');
        }
        if ($uc['user_id'] != $t->to_user_id) {
            $this->error('接收方已不再持有该藏品，无法撤销');
        }
        if ($uc['status'] != 'normal') {
            $this->error('藏品当前状态不可撤销（已销毁/已转赠/已回收）');
        }
        if ($uc['is_locked']) {
            $this->error('藏品已被锁定（寄售中/交易处理中），请先处理再撤销');
        }
        $pending = $this->model->where('user_collection_id', $t->user_collection_id)
            ->where('status', 'pending')->where('id', '<>', $t->id)->find();
        if ($pending) {
            $this->error('该藏品存在待处理的转赠申请（#' . $pending->id . '），请先处理');
        }

        Db::startTrans();
        try {
            // 持仓回收至转出方
            Db::name('nft_user_collection')->where('id', $uc['id'])->update([
                'user_id'    => $t->from_user_id,
                'updatetime' => time(),
            ]);
            // 链上回转记录
            Db::name('nft_chain_log')->insert([
                'type'             => 'transfer',
                'collection_id'    => $uc['collection_id'],
                'user_id'          => $t->from_user_id,
                'token_id'         => $uc['token_id'],
                'contract_address' => $uc['chain_address'],
                'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                'block_number'     => random_int(1000000, 9999999),
                'status'           => 'success',
                'chain_response'   => json_encode(['from_user_id' => $t->to_user_id, 'to_user_id' => $t->from_user_id, 'revoke' => true], JSON_UNESCAPED_UNICODE),
                'remark'           => '管理员撤销转赠，单号：' . $t->sn . '，原因：' . $reason,
                'createtime'       => time(),
                'updatetime'       => time(),
            ]);
            $t->save([
                'status'        => 'revoked',
                'revoke_reason' => $reason,
                'updatetime'    => time(),
            ]);
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('撤销失败：' . $e->getMessage());
        }
        OperLog::record('转赠管理', '撤销转赠', '转赠#' . $t->id, '单号 ' . $t->sn . '，原因：' . $reason);
        $this->success('转赠已撤销，持仓已回收至转出方');
    }
}
