<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Consignment as ConsignmentModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 寄售市场
 */
class Consignment extends Base
{
    /**
     * @var object
     * @phpstan-var ConsignmentModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'sn';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user', 'collection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new ConsignmentModel();
    }

    /**
     * 审核通过并上架（校验持有人/锁定态/重复寄售/寄售开关/限价区间，通过后锁定藏品）
     */
    public function audit(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要审核的寄售单');
        }
        $rows = $this->model->where('id', 'in', $ids)->where('status', 'pending')->select();
        if ($rows->isEmpty()) {
            $this->error('所选寄售单均不是待审核状态');
        }
        // 校验放到事务外，避免异常被事务 catch 吞掉
        foreach ($rows as $row) {
            $collection = Db::name('nft_collection')->where('id', $row->collection_id)->find();
            if (!$collection || !$collection['consign_open']) {
                $this->error('寄售单 ' . $row->sn . '：该藏品未开启寄售功能');
            }
            if ($row->price <= 0) {
                $this->error('寄售单 ' . $row->sn . '：寄售价必须大于 0');
            }
            if ($collection['consign_price_min'] > 0 && $row->price < $collection['consign_price_min']) {
                $this->error('寄售单 ' . $row->sn . '：寄售价低于藏品限价下限 ' . $collection['consign_price_min']);
            }
            if ($collection['consign_price_max'] > 0 && $row->price > $collection['consign_price_max']) {
                $this->error('寄售单 ' . $row->sn . '：寄售价高于藏品限价上限 ' . $collection['consign_price_max']);
            }
            $uc = Db::name('nft_user_collection')->where('id', $row->user_collection_id)->find();
            if (!$uc) {
                $this->error('寄售单 ' . $row->sn . '：对应藏品不存在');
            }
            if ($uc['user_id'] != $row->user_id) {
                $this->error('寄售单 ' . $row->sn . '：寄售人已不是该藏品持有人，请驳回');
            }
            if ($uc['status'] != 'normal' || $uc['is_locked']) {
                $this->error('寄售单 ' . $row->sn . '：藏品当前状态不可寄售（锁定/已转让/已销毁）');
            }
            $dup = Db::name('nft_consignment')
                ->where('user_collection_id', $row->user_collection_id)
                ->where('status', 'in', ['pending', 'onsale'])
                ->where('id', '<>', $row->id)
                ->find();
            if ($dup) {
                $this->error('寄售单 ' . $row->sn . '：该藏品已有进行中的寄售单（' . $dup['sn'] . '）');
            }
        }
        $count = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                $row->save(['status' => 'onsale', 'audit_time' => time()]);
                // 上架后锁定藏品，防止同时被转赠或重复寄售
                Db::name('nft_user_collection')->where('id', $row->user_collection_id)
                    ->where('status', 'normal')->update(['is_locked' => 1, 'updatetime' => time()]);
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('审核失败：' . $e->getMessage());
        OperLog::record('寄售市场', '审核上架', '寄售单#' . implode(',', $ids), '共上架 ' . $count . ' 条（藏品已锁定）');
        }
        $this->success('审核完成，上架 ' . $count . ' 条寄售单（藏品已锁定）');
    }

    /**
     * 下架（解锁藏品）
     */
    public function offline(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要下架的寄售单');
        }
        $rows = $this->model->where('id', 'in', $ids)->where('status', 'onsale')->select();
        $count = 0;
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                $row->save(['status' => 'offline', 'updatetime' => time()]);
                Db::name('nft_user_collection')->where('id', $row->user_collection_id)
                    ->where('is_locked', 1)->update(['is_locked' => 0, 'updatetime' => time()]);
                $count++;
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('下架失败：' . $e->getMessage());
        OperLog::record('寄售市场', '下架', '寄售单#' . implode(',', $ids), '共下架 ' . $count . ' 条（藏品已解锁）');
        }
        $this->success('操作成功，下架 ' . $count . ' 条寄售单（藏品已解锁）');
    }

    /**
     * 当前寄售手续费率（nft_setting.consign_fee_rate，%）
     */
    public function fee(): void
    {
        $rate = (string) Db::name('nft_setting')->where('name', 'consign_fee_rate')->value('value');
        $this->success('', ['rate' => $rate !== '' ? $rate : '2.5']);
    }

    /**
     * 保存寄售手续费率（仅超级管理员；范围 0~100，最多两位小数）
     */
    public function feeSave(): void
    {
        if (!$this->auth->isSuperAdmin()) {
            $this->error('仅超级管理员可修改手续费率', [], 401);
        }
        $rate = $this->request->post('rate/s', '');
        if ($rate === '' || !preg_match('/^(0|[1-9]\d{0,2})(\.\d{1,2})?$/', $rate) || (float) $rate > 100) {
            $this->error('手续费率不合法，应为 0~100 的数字（最多两位小数）');
        }
        $exists = Db::name('nft_setting')->where('name', 'consign_fee_rate')->count();
        if (!$exists) {
            $this->error('参数不存在（consign_fee_rate）');
        }
        $old = (string) Db::name('nft_setting')->where('name', 'consign_fee_rate')->value('value');
        if ($old === $rate) {
            $this->success('手续费率未变化', ['rate' => $rate]);
        }
        Db::name('nft_setting')->where('name', 'consign_fee_rate')->update([
            'value'      => $rate,
            'updatetime' => time(),
        ]);
        OperLog::record('寄售市场', '修改手续费率', 'consign_fee_rate', '寄售手续费率由 ' . $old . '% 变更为 ' . $rate . '%');
        $this->success('手续费率已保存，新成交寄售单即按新费率结算', ['rate' => $rate]);
    }
}
