<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Invite as InviteModel;
use app\admin\model\nft\InviteRule;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 邀请管理（对齐 houtai 标准：积分基础奖励保留 + 阶梯规则表）
 * 阶梯奖励类型：1=藏品 2=抽奖次数 3=优先购资格
 */
class Invite extends Base
{
    /**
     * @var object
     * @phpstan-var InviteModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'user_id';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user', 'invitee'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new InviteModel();
    }

    /**
     * 读取/保存邀请基础奖励配置（积分部分）
     */
    public function config(): void
    {
        $key = 'nft_invite_config';
        if ($this->request->isPost()) {
            $data = [
                'inviter_score' => $this->request->post('inviter_score/d', 100),
                'invitee_score' => $this->request->post('invitee_score/d', 20),
            ];
            $this->saveConfig($key, $data);
            $this->success('配置已保存');
        }
        $this->success('', ['row' => $this->readConfig($key, [
            'inviter_score' => 100, 'invitee_score' => 20,
        ])]);
    }

    /**
     * 阶梯规则：GET 全量（附藏品名） / POST 整体重建（对齐 houtai 校验标准）
     */
    public function rules(): void
    {
        if ($this->request->isPost()) {
            $data  = $this->request->post();
            $rules = (array) ($data['rules'] ?? []);
            $seen  = [];
            Db::startTrans();
            try {
                $save = [];
                foreach ($rules as $rule) {
                    $inviteNum = (int) ($rule['invite_num'] ?? 0);
                    if ($inviteNum <= 0) {
                        continue;
                    }
                    if (isset($seen[$inviteNum])) {
                        throw new \Exception('邀请 ' . $inviteNum . ' 人的阶梯重复');
                    }
                    $seen[$inviteNum] = true;
                    $rewardType       = max(1, min(3, (int) ($rule['reward_type'] ?? 1)));
                    $collectionId     = (int) ($rule['collection_id'] ?? 0);
                    $preColId         = (int) ($rule['pre_collection_id'] ?? 0);
                    $rewardNum        = (int) ($rule['reward_num'] ?? 0);
                    if ($rewardType == 1) {
                        if ($collectionId <= 0) {
                            throw new \Exception('邀请 ' . $inviteNum . ' 人的阶梯：藏品奖励需选择藏品');
                        }
                        $rewardNum = 0;
                        $preColId  = 0;
                    } else {
                        if ($rewardNum <= 0) {
                            throw new \Exception('邀请 ' . $inviteNum . ' 人的阶梯：' . ($rewardType == 2 ? '请填写奖励抽奖次数' : '请填写优先购可用次数'));
                        }
                        $collectionId = 0;
                        if ($rewardType == 3) {
                            if ($preColId <= 0) {
                                throw new \Exception('邀请 ' . $inviteNum . ' 人的阶梯：优先购资格需选择目标藏品（未发售藏品可预配置）');
                            }
                            if (!Db::name('nft_collection')->where('id', $preColId)->find()) {
                                throw new \Exception('邀请 ' . $inviteNum . ' 人的阶梯：优先购目标藏品不存在');
                            }
                        } else {
                            $preColId = 0;
                        }
                    }
                    // 场次关联（0=常驻默认场）：必须为有效场次
                    $activityId = (int) ($rule['activity_id'] ?? 0);
                    if ($activityId > 0 && !Db::name('nft_act_session')->where('id', $activityId)->where('is_deleted', 0)->find()) {
                        throw new \Exception('邀请 ' . $inviteNum . ' 人的阶梯：关联的活动场次不存在');
                    }
                    $save[] = [
                        'activity_id'       => $activityId,
                        'invite_num'        => $inviteNum,
                        'reward_type'       => $rewardType,
                        'reward_num'        => $rewardNum,
                        'collection_id'     => $collectionId,
                        'pre_collection_id' => $preColId,
                        'status'            => (int) ($rule['status'] ?? 1) ? 1 : 0,
                    ];
                }
                InviteRule::where('id', '>', 0)->delete();
                $now = time();
                foreach ($save as $item) {
                    InviteRule::create(array_merge($item, ['createtime' => $now, 'updatetime' => $now]));
                }
                Db::commit();
            } catch (Throwable $e) {
                Db::rollback();
                $this->error($e->getMessage());
            }
            OperLog::record('邀请管理', '保存阶梯规则', 'invite_rule', '共 ' . count($save) . ' 条');
            $this->success('阶梯规则已保存');
        }

        $rules   = InviteRule::order('invite_num', 'asc')->select();
        $ruleArr = $rules->toArray();
        $colIds  = array_values(array_unique(array_filter(array_merge(array_column($ruleArr, 'collection_id'), array_column($ruleArr, 'pre_collection_id')))));
        $cols    = $colIds ? Db::name('nft_collection')->whereIn('id', $colIds)->column('name', 'id') : [];
        foreach ($rules as $rule) {
            $rule->collection_name     = $cols[$rule->collection_id] ?? '';
            $rule->pre_collection_name = $cols[$rule->pre_collection_id] ?? '';
        }
        $this->success('', ['list' => $rules]);
    }

    /**
     * 按阶梯规则补发（管理端闭环验证：扫描邀请记录，达标未发奖的邀请人补发对应阶梯奖励）
     */
    public function grant(): void
    {
        $rules = InviteRule::where('status', 1)->order('invite_num', 'asc')->select();
        if (!$rules) {
            $this->error('请先在阶梯规则中配置启用的奖励');
        }

        // 每个邀请人的有效邀请计数
        $counts = Db::name('nft_invite_log')
            ->where('status', 'normal')
            ->group('user_id')
            ->field('user_id, count(*) as total')
            ->select()
            ->toArray();
        if (!$counts) {
            $this->error('暂无邀请记录');
        }
        $countMap = array_column($counts, null, 'user_id');

        $granted = 0;
        $lines   = [];
        Db::startTrans();
        try {
            foreach ($rules as $rule) {
                foreach ($countMap as $userId => $c) {
                    if ((int) $c['total'] < (int) $rule->invite_num) {
                        continue;
                    }
                    // 该邀请人该阶梯是否已发过（任一记录已带该阶梯快照即视为已发）
                    $already = Db::name('nft_invite_log')
                        ->where('user_id', $userId)
                        ->where('reward', 'like', '%阶梯' . $rule->invite_num . '%')
                        ->count();
                    if ($already) {
                        continue;
                    }
                    // 邀请阶梯类型枚举对齐 houtai：1=藏品 2=抽奖次数 3=优先购资格
                    // Base::grantReward 语义：1=抽奖次数 2=藏品 3=优先购资格，此处做映射
                    $typeMap  = [2 => 1, 1 => 2, 3 => 3];
                    $snapshot = $this->grantReward((int) $userId, $typeMap[(int) $rule->reward_type] ?? (int) $rule->reward_type, max(1, (int) $rule->reward_num), (int) $rule->collection_id, (int) $rule->pre_collection_id, 4, '邀请阶梯奖励（' . $rule->invite_num . '人）');
                    // 在该邀请人最新一条记录上落快照标记
                    $latest = Db::name('nft_invite_log')->where('user_id', $userId)->order('id', 'desc')->value('id');
                    Db::name('nft_invite_log')->where('id', $latest)->update([
                        'reward' => '阶梯' . $rule->invite_num . '：' . $snapshot,
                    ]);
                    $granted++;
                    $lines[] = '用户#' . $userId . '（' . $rule->invite_num . '人）：' . $snapshot;
                }
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }

        OperLog::record('邀请管理', '阶梯补发', 'invite_rule', $granted ? implode('；', $lines) : '所有达标邀请人已发放');
        if (!$granted) {
            $this->error('所有达标邀请人均已发放阶梯奖励');
        }
        $this->success('已补发 ' . $granted . ' 人次阶梯奖励');
    }

    protected function readConfig(string $key, array $default): array
    {
        $row = Db::name('config')->where('name', $key)->find();
        if (!$row || !$row['value']) {
            return $default;
        }
        return array_merge($default, (array)json_decode($row['value'], true));
    }

    protected function saveConfig(string $key, array $data): void
    {
        $row  = Db::name('config')->where('name', $key)->find();
        $save = [
            'name'  => $key,
            'group' => 'nft',
            'value' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'type'  => 'array',
            'title' => 'NFT 业务配置',
        ];
        if ($row) {
            Db::name('config')->where('name', $key)->update($save);
        } else {
            // ba_config 表无时间字段，直接插入
            Db::name('config')->insert($save);
        }
    }
}
