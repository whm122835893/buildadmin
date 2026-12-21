<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Usercollection as UsercollectionModel;
use app\admin\model\nft\OperLog;
use app\admin\model\nft\StockLog;
use app\common\controller\Backend;

/**
 * 用户藏品
 */
class Usercollection extends Base
{
    /**
     * 回收原因枚举（对齐 houtai RECYCLE_REASONS，必填落审计）
     */
    public const RECYCLE_REASONS = [
        '活动纠错（投错对象/多发）',
        '违规回收（用户违规获取）',
        '系统故障补偿冲正',
        '运营调整',
    ];
    /**
     * @var object
     * @phpstan-var UsercollectionModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'id,token_id';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user', 'collection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new UsercollectionModel();
    }

    /**
     * 批量转移藏品给指定用户（锁定态不可转移，写链上记录）
     */
    public function transfer(): void
    {
        $ids          = $this->request->post('ids/a', []);
        $targetUserId = $this->request->post('target_user_id/d', 0);
        if (!$ids) {
            $this->error('请选择要转移的藏品');
        }
        if (!$targetUserId) {
            $this->error('请输入目标用户ID');
        }
        if (!Db::name('user')->where('id', $targetUserId)->find()) {
            $this->error('目标用户不存在');
        }
        // 未实名禁交易拦截（kyc_block_trade=1 时生效）：发起方与接收方都需实名
        $ownerId = (int) ($this->model->where('id', 'in', $ids)->value('user_id') ?: 0);
        if (($kycBlock = \app\common\library\Kyc::tradeBlockReason($ownerId)) !== '') {
            $this->error('发起方：' . $kycBlock);
        }
        if (($kycBlockTo = \app\common\library\Kyc::tradeBlockReason($targetUserId)) !== '') {
            $this->error('接收方：' . $kycBlockTo);
        }
        $rows  = $this->model->where('id', 'in', $ids)
            ->where('status', 'normal')->where('is_locked', 0)->select();
        $count = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                if ($row->user_id == $targetUserId) {
                    continue;
                }
                $row->save(['user_id' => $targetUserId, 'source' => 'transfer', 'updatetime' => time()]);
                Db::name('nft_chain_log')->insert([
                    'type'             => 'transfer',
                    'collection_id'    => $row->collection_id,
                    'user_id'          => $targetUserId,
                    'token_id'         => $row->token_id,
                    'contract_address' => $row->chain_address,
                    'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                    'block_number'     => random_int(1000000, 9999999),
                    'status'           => 'success',
                    'chain_response'   => json_encode(['from_user_id' => $row->user_id, 'to_user_id' => $targetUserId, 'admin' => true], JSON_UNESCAPED_UNICODE),
                    'remark'           => '后台手动转移藏品',
                    'createtime'       => time(),
                    'updatetime'       => time(),
                ]);
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('转移失败：' . $e->getMessage());
        }
        OperLog::record('用户藏品', '转移', '藏品#' . implode(',', $ids), '共转移 ' . $count . ' 个');
        $this->success('成功转移 ' . $count . ' 个藏品');
    }

    /**
     * 批量销毁（锁定态不可销毁，写链上销毁记录并回退销量）
     */
    public function burn(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要销毁的藏品');
        }
        $rows  = $this->model->where('id', 'in', $ids)
            ->where('status', 'normal')->where('is_locked', 0)->select();
        $count = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                $row->save(['status' => 'burned', 'updatetime' => time()]);
                Db::name('nft_chain_log')->insert([
                    'type'             => 'burn',
                    'collection_id'    => $row->collection_id,
                    'user_id'          => $row->user_id,
                    'token_id'         => $row->token_id,
                    'contract_address' => $row->chain_address,
                    'tx_hash'          => '0x' . bin2hex(random_bytes(32)),
                    'block_number'     => random_int(1000000, 9999999),
                    'status'           => 'success',
                    'chain_response'   => json_encode(['burned' => true, 'admin' => true], JSON_UNESCAPED_UNICODE),
                    'remark'           => '后台手动销毁藏品',
                    'createtime'       => time(),
                    'updatetime'       => time(),
                ]);
                // 售出藏品销毁时回退销量（防止 unsigned 下溢）
                if ($row->source == 'purchase') {
                    Db::name('nft_collection')->where('id', $row->collection_id)
                        ->where('sold_count', '>', 0)->dec('sold_count', 1)->update();
                }
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('销毁失败：' . $e->getMessage());
        }
        OperLog::record('用户藏品', '销毁', '藏品#' . implode(',', $ids), '共销毁 ' . $count . ' 个');
        $this->success('成功销毁 ' . $count . ' 个藏品');
    }

    /**
     * 软回收藏品（单个/批量/按编号统一入口，对齐 houtai 规格）
     * 持仓记录保留并标记「已回收」+ 回收信息快照；藏品库存回池可再次发放（区别于销毁的永久减量）
     * POST: ids/a 或 (collection_id + tokens 编号文本)，reason 必填（4 类枚举），note 可选
     */
    public function recycle(): void
    {
        $ids      = $this->request->post('ids/a', []);
        $colId    = $this->request->post('collection_id/d', 0);
        $tokens   = trim((string) $this->request->post('tokens/s', ''));
        $reason   = trim((string) $this->request->post('reason/s', ''));
        $note     = trim((string) $this->request->post('note/s', ''));

        if ($reason === '') {
            $this->error('请选择回收原因（必填，落审计日志）');
        }
        if (!in_array($reason, self::RECYCLE_REASONS)) {
            $this->error('回收原因不合法，须为预设 4 类之一');
        }

        // 按编号模式：藏品范围 + 粘贴编号（换行/逗号分隔），逐条校验归属与状态
        if (!$ids) {
            if (!$colId) {
                $this->error('按编号回收须先选择藏品范围');
            }
            if ($tokens === '') {
                $this->error('请粘贴要回收的编号');
            }
            $tokenArr = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,，;；]+/u', $tokens)))));
            if (!$tokenArr) {
                $this->error('未解析到有效编号');
            }
            if (count($tokenArr) > 500) {
                $this->error('单次按编号回收上限 500 条');
            }
            $found = $this->model->where('collection_id', $colId)
                ->where('token_id', 'in', $tokenArr)
                ->column('id', 'token_id');
            $missing = array_diff($tokenArr, array_keys($found));
            if ($missing) {
                $this->error('以下编号在该藏品下不存在：' . implode('、', array_slice($missing, 0, 10)) . (count($missing) > 10 ? ' 等 ' . count($missing) . ' 条' : ''));
            }
            $ids = array_values($found);
        }

        $rows = $this->model->where('id', 'in', $ids)
            ->where('status', 'normal')->where('is_locked', 0)->select();
        if (count($rows) === 0) {
            $this->error('没有可回收的持仓（仅「正常」且未锁定的可回收；寄售中/已锁定/已回收/已销毁的不可回收）');
        }

        // 寄售占用拦截（挂单中/待审核的不可回收）
        $holdIds = array_column($rows->toArray(), 'id');
        $onSale  = Db::name('nft_consignment')
            ->where('user_collection_id', 'in', $holdIds)
            ->where('status', 'in', ['pending', 'onsale'])
            ->count();
        if ($onSale > 0) {
            $this->error('选中有 ' . $onSale . ' 件藏品正在寄售（挂单中/在售），请先下架后再回收');
        }

        $admin   = $this->auth->username ?: 'admin';
        $now     = time();
        $count   = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                $row->save([
                    'status'         => 'recycled',
                    'recycle_reason' => $reason,
                    'recycle_note'   => $note,
                    'recycle_admin'  => $admin,
                    'recycle_time'   => $now,
                    'updatetime'     => $now,
                ]);
                // 库存回池（软回收不删记录，藏品可再次发放；销量账保留）
                Db::name('nft_collection')->where('id', $row->collection_id)->inc('stock', 1)->update();
                StockLog::record((int) $row->collection_id, 2, 1, '持仓回收：' . $reason . ($note ? '；' . $note : ''));
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('回收失败：' . $e->getMessage());
        }

        OperLog::record('用户藏品', '回收', '藏品#' . implode(',', array_slice($holdIds, 0, 20)) . (count($holdIds) > 20 ? ' 等 ' . count($holdIds) . ' 件' : ''),
            '软回收 ' . $count . ' 件，原因：' . $reason . ($note ? '；' . $note : ''));
        $this->success('已回收 ' . $count . ' 件藏品（记录保留并标记已回收，库存已回池）');
    }

    /**
     * 回收原因枚举（前端下拉）
     */
    public function recycleReasons(): void
    {
        $this->success('', ['reasons' => self::RECYCLE_REASONS]);
    }

    /**
     * 导出持仓列表 CSV（按筛选，上限 5000 条）
     */
    public function export(): void
    {
        $keyword       = $this->request->get('keyword/s', '');
        $collectionId  = $this->request->get('collection_id/d', 0);
        $status        = $this->request->get('status/s', '');
        $q = Db::name('nft_user_collection')->order('id', 'desc')->limit(5000);
        if ($collectionId > 0) {
            $q = $q->where('collection_id', $collectionId);
        }
        if ($status !== '') {
            $q = $q->where('status', $status);
        }
        if ($keyword !== '') {
            $kw = str_replace('%', '\%', $keyword);
            $userIds = Db::name('user')->whereLike('nickname|username|mobile', '%' . $kw . '%')->column('id');
            $q = $q->where(function ($query) use ($kw, $userIds) {
                $query->whereOr('token_id', 'like', '%' . $kw . '%');
                if ($userIds) $query->whereOr('user_id', 'in', $userIds);
            });
        }
        $rows = $q->select()->toArray();
        $userMap = Db::name('user')->column('nickname', 'id');
        $colMap  = Db::name('nft_collection')->column('name', 'id');
        $stMap   = ['normal'=>'正常','transferred'=>'已转赠','destroyed'=>'已销毁','recycled'=>'已回收'];
        $srcMap  = ['mint'=>'铸造','airdrop'=>'空投','purchase'=>'购买','blindbox'=>'盲盒开出','transfer'=>'转赠','reward'=>'奖励','swap'=>'置换','synthesis'=>'合成'];
        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                $r['id'], $r['token_id'], $colMap[$r['collection_id']] ?? ('#' . $r['collection_id']),
                $userMap[$r['user_id']] ?? ('#' . $r['user_id']),
                $srcMap[$r['source']] ?? ($r['source'] ?: '-'),
                $stMap[$r['status']] ?? $r['status'], $r['quantity'],
                $r['createtime'] ? date('Y-m-d H:i:s', (int) $r['createtime']) : '-',
            ];
        }
        $this->exportCsv('持仓列表', ['ID','编号','藏品','持有人','来源','状态','数量','获得时间'], $data);
    }
}
