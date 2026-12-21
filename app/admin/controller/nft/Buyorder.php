<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\BuyOrder as BuyOrderModel;
use app\admin\model\nft\WalletLog;
use app\admin\model\nft\OperLog;

/**
 * 求购单管理（对齐 houtai market_buy 标准）
 * C 端求购产生；管理端列表查看 + 作废求购中订单 + 撮合成交（C2C 闭环）
 */
class Buyorder extends Base
{
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user', 'collection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new BuyOrderModel();
    }

    /**
     * 作废求购单（仅求购中可作废）
     */
    public function cancel(): void
    {
        $id  = $this->request->param('id/d', 0);
        $row = $this->model->find($id);
        if (!$row) {
            $this->error('求购单不存在');
        }
        if ((int) $row->status !== 0) {
            $this->error('仅「求购中」状态的求购单可作废');
        }
        $row->status = 2;
        $row->save();
        OperLog::record('求购单', '作废', '求购单#' . $id, '用户#' . $row->user_id . '，价格 ' . $row->price);
        $this->success('求购单已作废');
    }

    /**
     * 撮合成交（C2C 闭环）：买家按求购价付款 → 卖家收款 → 持仓过户
     *
     * @param id      求购单ID
     * @param hold_id 卖家持仓ID（normal 状态、同藏品）
     */
    public function match(): void
    {
        $id     = $this->request->param('id/d', 0);
        $holdId = $this->request->param('hold_id/d', 0);

        $row = $this->model->find($id);
        if (!$row) {
            $this->error('求购单不存在');
        }
        if ((int) $row->status !== 0) {
            $this->error('仅「求购中」状态的求购单可撮合');
        }
        $hold = Db::name('nft_user_collection')->alias('uc')
            ->join('user seller', 'seller.id = uc.user_id')
            ->field(['uc.*', 'seller.nickname AS seller_name'])
            ->where('uc.id', $holdId)->find();
        if (!$hold) {
            $this->error('持仓记录不存在');
        }
        if ($hold['status'] !== 'normal') {
            $this->error('该持仓不是可用状态（当前：' . $hold['status'] . '），无法过户');
        }
        if ((int) $hold['collection_id'] !== (int) $row->collection_id) {
            $this->error('持仓藏品与求购藏品不一致');
        }
        if ((int) $hold['user_id'] === (int) $row->user_id) {
            $this->error('买家与卖家不能是同一用户');
        }
        $price = (float) $row->price;
        if ($price <= 0) {
            $this->error('求购价格异常');
        }
        // 未实名禁交易拦截（kyc_block_trade=1 时生效）
        if (($kycBlock = \app\common\library\Kyc::tradeBlockReason((int) $row->user_id)) !== '') {
            $this->error('买家：' . $kycBlock);
        }
        if (($kycBlockSeller = \app\common\library\Kyc::tradeBlockReason((int) $hold['user_id'])) !== '') {
            $this->error('卖家：' . $kycBlockSeller);
        }

        Db::startTrans();
        try {
            // 1) 买家余额扣减（行锁 + 余额校验）
            $buyer = Db::name('user')->where('id', $row->user_id)->lock(true)->find();
            if (!$buyer) {
                throw new \Exception('买家不存在');
            }
            $bBefore = (float) $buyer['balance'];
            $bAfter  = round($bBefore - $price, 2);
            if ($bAfter < 0) {
                throw new \Exception('买家余额不足（余额 ' . $bBefore . ' 元，需支付 ' . $price . ' 元）');
            }
            Db::name('user')->where('id', $row->user_id)->update([
                'balance'       => $bAfter,
                'total_expense' => round((float) $buyer['total_expense'] + $price, 2),
            ]);
            WalletLog::create([
                'user_id'    => $row->user_id,
                'type'       => 'expense',
                'related_no' => 'BUY#' . $row->id,
                'amount'     => -$price,
                'before'     => $bBefore,
                'after'      => $bAfter,
                'remark'     => '求购成交支出：' . $row->collection_id . ' 号藏品 x1',
            ]);

            // 2) 卖家余额入账
            $seller = Db::name('user')->where('id', $hold['user_id'])->lock(true)->find();
            if (!$seller) {
                throw new \Exception('卖家不存在');
            }
            $sBefore = (float) $seller['balance'];
            $sAfter  = round($sBefore + $price, 2);
            Db::name('user')->where('id', $hold['user_id'])->update([
                'balance'      => $sAfter,
                'total_income' => round((float) $seller['total_income'] + $price, 2),
            ]);
            WalletLog::create([
                'user_id'    => $hold['user_id'],
                'type'       => 'income',
                'related_no' => 'BUY#' . $row->id,
                'amount'     => $price,
                'before'     => $sBefore,
                'after'      => $sAfter,
                'remark'     => '求购成交收款：' . $row->collection_id . ' 号藏品 x1',
            ]);

            // 3) 持仓过户：原持仓转出态 + 买家新增持仓
            Db::name('nft_user_collection')->where('id', $hold['id'])
                ->update(['status' => 'transferred', 'updatetime' => time()]);
            Db::name('nft_user_collection')->insert([
                'user_id'        => $row->user_id,
                'collection_id'  => $hold['collection_id'],
                'series_id'      => $hold['series_id'],
                'token_id'       => $hold['token_id'],
                'chain_address'  => $hold['chain_address'],
                'source'         => 'transfer',
                'source_id'      => $hold['id'],
                'purchase_price' => $price,
                'quantity'       => 1,
                'status'         => 'normal',
                'createtime'     => time(),
                'updatetime'     => time(),
            ]);

            // 4) 求购单完成
            $row->status = 1;
            $row->save();
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }

        OperLog::record('求购单', '撮合成交', '求购单#' . $id,
            '买家#' . $row->user_id . ' 向 ' . ($hold['seller_name'] ?: ('卖家#' . $hold['user_id']))
            . ' 购入，价格 ' . $price . ' 元，持仓#' . $hold['id'] . ' 已过户');
        $this->success('撮合成交完成：持仓已过户，双方钱包已动账');
    }
}
