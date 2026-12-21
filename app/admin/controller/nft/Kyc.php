<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\common\library\Kyc as KycLib;
use app\admin\model\nft\Kyc as KycModel;
use app\admin\model\nft\OperLog;
use app\common\library\Auth;

/**
 * 实名认证（对齐 houtai Kyc 增强：审核模式/查重/禁交易/补录/导出）
 * 审核模式由 nft_setting kyc 组 kyc_mode 控制：manual=人工 / auto=自动通过 / third=第三方实名库(失败降级人工)
 * 菜单按钮：index 查看 / approve+reject 审核 / cfg 审核设置 / add 后台补录 / export 导出
 */
class Kyc extends Base
{
    /**
     * @var object
     * @phpstan-var KycModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'real_name,idcard';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new KycModel();
    }

    /**
     * 保存审核设置（仅允许 kyc 组已知参数；密钥脱敏回显不覆盖原值）
     */
    public function cfg(): void
    {
        $data = $this->request->post('data/a', []);
        if (!$data) {
            $this->error('没有需要保存的参数');
        }
        $known = Db::name('nft_setting')->where('group', 'kyc')->column('value', 'name');
        $now   = time();
        $changed = 0;
        $changes = [];
        foreach ($data as $name => $value) {
            if (!isset($known[$name])) {
                continue; // 只允许更新已知参数
            }
            $value = (string) $value;
            if ($name === 'kyc_mode' && !in_array($value, ['manual', 'auto', 'third'])) {
                $this->error('审核模式取值不合法（manual/auto/third）');
            }
            if (in_array($name, ['kyc_check_dup', 'kyc_block_trade']) && !in_array($value, ['0', '1'])) {
                $this->error('开关取值不合法');
            }
            if ($name === 'kyc_third_key' && $value === '••••••') {
                continue; // 密钥未修改（脱敏回显）
            }
            if ($known[$name] === $value) {
                continue;
            }
            Db::name('nft_setting')->where('name', $name)->update(['value' => $value, 'updatetime' => $now]);
            $changed++;
            if (str_contains($name, 'key') || str_contains($name, 'url')) {
                $changes[] = $name;
            }
        }
        OperLog::record('实名认证', '保存审核设置', '', sprintf(
            '审核模式：%s，查重：%s，禁交易：%s，共更新 %d 项%s',
            (string) ($data['kyc_mode'] ?? $known['kyc_mode']),
            (string) ($data['kyc_check_dup'] ?? $known['kyc_check_dup']),
            (string) ($data['kyc_block_trade'] ?? $known['kyc_block_trade']),
            $changed,
            $changes ? '（含敏感项：' . implode('、', $changes) . '）' : ''
        ));
        $this->success('审核设置已保存', ['changed' => $changed, 'cfg' => $this->kycConfig()]);
    }

    /**
     * kyc 组配置（供设置弹窗回显；密钥脱敏）
     */
    public function cfgRead(): void
    {
        $cfg  = $this->kycConfig();
        $stat = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
        $rows = $this->model->field('status, count(*) as n')->group('status')->select()->toArray();
        foreach ($rows as $r) {
            if (isset($stat[$r['status']])) {
                $stat[$r['status']] = (int) $r['n'];
            }
        }
        $stat['users_approved'] = Db::name('user')->where('idcard', '<>', '')->count();
        $this->success('', ['cfg' => $cfg, 'stat' => $stat]);
    }

    /**
     * 后台补录（管理员直接给用户录入实名，按当前 kyc_mode 处理）
     */
    public function add(): void
    {
        $userId = $this->request->post('user_id/d', 0);
        $name   = trim((string) $this->request->post('real_name/s', ''));
        $idcard = strtoupper(trim((string) $this->request->post('idcard/s', '')));
        $remark = trim((string) $this->request->post('remark/s', ''));

        if ($userId <= 0 || !Db::name('user')->where('id', $userId)->count()) {
            $this->error('用户不存在');
        }

        try {
            [$status, $message] = KycLib::handle($userId, $name, $idcard, 2);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
        }
        if ($status !== 'approved') {
            $this->error('补录未生效（' . $message . '），请切换审核模式为 auto 或改走审核流程');
        }
        if ($remark !== '') {
            Db::name('nft_kyc')->where('user_id', $userId)->where('status', 'approved')->order('id', 'desc')->limit(1)
                ->update(['reject_reason' => $remark]);
        }

        OperLog::record('实名认证', '后台补录实名', '用户#' . $userId, sprintf('补录实名：%s / %s（%s）', $name, $idcard, $message));
        $this->success('补录成功，用户实名已生效');
    }

    /**
     * 审核通过（回写 user 表实名字段 + 审核留痕）
     */
    public function approve(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要审核的记录');
        }
        $rows  = $this->model->where('id', 'in', $ids)->where('status', 'pending')->select();
        $count = 0;
        $now   = time();
        foreach ($rows as $row) {
            Db::startTrans();
            try {
                $row->save([
                    'status'       => 'approved',
                    'reject_reason' => '人工审核通过',
                    'audit_mode'   => 'manual',
                    'audit_uid'    => Auth::instance()->id ?: 0,
                    'audit_time'   => $now,
                ]);
                Db::name('user')->where('id', $row['user_id'])->update([
                    'real_name'  => $row['real_name'],
                    'idcard'     => $row['idcard'],
                    'update_time' => $now,
                ]);
                Db::commit();
                $count++;
            } catch (Throwable $e) {
                Db::rollback();
                $this->error('审核失败：' . $e->getMessage());
            }
        }
        OperLog::record('实名认证', '审核通过', '认证#' . implode(',', $ids), '共通过 ' . $count . ' 条（已回写用户实名字段）');
        $this->success('审核完成，通过 ' . $count . ' 条');
    }

    /**
     * 审核拒绝
     */
    public function reject(): void
    {
        $ids    = $this->request->post('ids/a', []);
        $reason = $this->request->post('reject_reason/s', '');
        if (!$ids) {
            $this->error('请选择要审核的记录');
        }
        if (!$reason) {
            $this->error('请填写拒绝原因');
        }
        $count = $this->model->where('id', 'in', $ids)
            ->where('status', 'pending')
            ->update([
                'status'       => 'rejected',
                'reject_reason' => $reason,
                'audit_mode'   => 'manual',
                'audit_uid'    => Auth::instance()->id ?: 0,
                'audit_time'   => time(),
            ]);
        OperLog::record('实名认证', '拒绝', '认证#' . implode(',', $ids), '共拒绝 ' . $count . ' 条，原因：' . $reason);
        $this->success('审核完成，拒绝 ' . $count . ' 条');
    }

    /**
     * 导出 CSV（按筛选，上限 5000 条）
     */
    public function export(): void
    {
        $list = $this->model->with(['user'])->order('id', 'desc')->limit(5000)->select()->toArray();
        $rows = [['ID', '用户ID', '昵称', '手机号', '真实姓名', '身份证号', '来源', '审核方式', '状态', '备注/驳回理由', '审核管理员', '审核时间', '提交时间']];
        foreach ($list as $r) {
            $rows[] = [
                $r['id'],
                $r['user_id'],
                $r['user']['nickname'] ?? '',
                $r['user']['mobile'] ?? '',
                $r['real_name'],
                $r['idcard'],
                (int) ($r['source'] ?? 1) === 2 ? '后台补录' : '用户提交',
                KycLib::MODE_TEXT[$r['audit_mode']] ?? $r['audit_mode'],
                ['pending' => '待审核', 'approved' => '已通过', 'rejected' => '已驳回'][$r['status']] ?? $r['status'],
                $r['reject_reason'] ?? '',
                (int) ($r['audit_uid'] ?? 0) > 0 ? '管理员#' . $r['audit_uid'] : '系统',
                !empty($r['audit_time']) ? date('Y-m-d H:i:s', (int) $r['audit_time']) : '',
                date('Y-m-d H:i:s', (int) $r['createtime']),
            ];
        }
        $this->exportCsv('实名认证', $rows[0], array_slice($rows, 1));
    }

    /**
     * kyc 组配置（密钥脱敏）
     */
    protected function kycConfig(): array
    {
        $cfg = Db::name('nft_setting')->where('group', 'kyc')->column('value', 'name');
        if (($cfg['kyc_third_key'] ?? '') !== '') {
            $cfg['kyc_third_key'] = '••••••';
        }
        return $cfg;
    }
}
