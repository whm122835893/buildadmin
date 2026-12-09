<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Sign as SignModel;
use app\admin\model\nft\CheckinRule;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 签到管理（对齐 houtai 标准：积分基础奖励 + 阶梯规则 + 补签上限）
 * 阶梯奖励类型：1=抽奖次数 2=藏品 3=优先购资格
 */
class Sign extends Base
{
    /**
     * @var object
     * @phpstan-var SignModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'user_id';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new SignModel();
    }

    /**
     * 读取/保存签到奖励配置（含补签上限）
     */
    public function config(): void
    {
        $key = 'nft_sign_config';
        if ($this->request->isPost()) {
            $repairLimit = $this->request->post('repair_limit/d', 0);
            if ($repairLimit < 0) {
                $this->error('每人每月补签次数不能为负数');
            }
            $data = [
                'base_score'   => $this->request->post('base_score/d', 5),
                'day7_bonus'   => $this->request->post('day7_bonus/d', 20),
                'day30_bonus'  => $this->request->post('day30_bonus/d', 100),
                'repair_limit' => $repairLimit,
            ];
            $this->saveConfig($key, $data);
            $this->success('配置已保存');
        }
        $this->success('', ['row' => $this->readConfig($key, [
            'base_score' => 5, 'day7_bonus' => 20, 'day30_bonus' => 100, 'repair_limit' => 0,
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
                    $dayNum = (int) ($rule['day_num'] ?? 0);
                    if ($dayNum <= 0) {
                        continue;
                    }
                    if (isset($seen[$dayNum])) {
                        throw new \Exception('连续签到 ' . $dayNum . ' 天的阶梯重复');
                    }
                    $seen[$dayNum] = true;
                    $rewardType    = max(1, min(3, (int) ($rule['reward_type'] ?? 1)));
                    $rewardNum     = max(1, (int) ($rule['reward_num'] ?? 1));
                    $collectionId  = (int) ($rule['collection_id'] ?? 0);
                    $preColId      = (int) ($rule['pre_collection_id'] ?? 0);
                    if ($rewardType == 2 && $collectionId <= 0) {
                        throw new \Exception('连续签到 ' . $dayNum . ' 天的阶梯：藏品奖励需选择藏品');
                    }
                    if ($rewardType == 3) {
                        if ($preColId <= 0) {
                            throw new \Exception('连续签到 ' . $dayNum . ' 天的阶梯：优先购资格需选择目标藏品（未发售藏品可预配置）');
                        }
                        if (!Db::name('nft_collection')->where('id', $preColId)->find()) {
                            throw new \Exception('连续签到 ' . $dayNum . ' 天的阶梯：优先购目标藏品不存在');
                        }
                    }
                    // 场次关联（0=常驻默认场）：必须为有效场次
                    $activityId = (int) ($rule['activity_id'] ?? 0);
                    if ($activityId > 0 && !Db::name('nft_act_session')->where('id', $activityId)->where('is_deleted', 0)->find()) {
                        throw new \Exception('连续签到 ' . $dayNum . ' 天的阶梯：关联的活动场次不存在');
                    }
                    $save[] = [
                        'activity_id'       => $activityId,
                        'day_num'           => $dayNum,
                        'reward_type'       => $rewardType,
                        'reward_num'        => $rewardNum,
                        'collection_id'     => $rewardType == 2 ? $collectionId : 0,
                        'pre_collection_id' => $rewardType == 3 ? $preColId : 0,
                    ];
                }
                CheckinRule::where('id', '>', 0)->delete();
                $now = time();
                foreach ($save as $item) {
                    CheckinRule::create(array_merge($item, ['createtime' => $now, 'updatetime' => $now]));
                }
                Db::commit();
            } catch (Throwable $e) {
                Db::rollback();
                $this->error($e->getMessage());
            }
            OperLog::record('签到管理', '保存阶梯规则', 'checkin_rule', '共 ' . count($save) . ' 条');
            $this->success('阶梯规则已保存');
        }

        $rules     = CheckinRule::order('day_num', 'asc')->select();
        $ruleArr   = $rules->toArray();
        $colIds    = array_values(array_unique(array_filter(array_merge(array_column($ruleArr, 'collection_id'), array_column($ruleArr, 'pre_collection_id')))));
        $cols      = $colIds ? Db::name('nft_collection')->whereIn('id', $colIds)->column('name', 'id') : [];
        foreach ($rules as $rule) {
            $rule->collection_name     = $cols[$rule->collection_id] ?? '';
            $rule->pre_collection_name = $cols[$rule->pre_collection_id] ?? '';
        }
        $this->success('', ['list' => $rules]);
    }

    /**
     * 手动补签（管理端闭环验证：为用户补指定日期签到，命中阶梯发奖励，记录标记补签）
     */
    public function repair(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $userId = $this->request->post('user_id/d', 0);
        $date   = $this->request->post('date/s', '');
        $days   = $this->request->post('days/d', 1);
        if ($userId <= 0) {
            $this->error('请填写用户ID');
        }
        if ($date === '') {
            $this->error('请选择补签日期');
        }
        $ts = strtotime($date);
        if (!$ts || $ts > time()) {
            $this->error('补签日期无效（不能晚于今天）');
        }
        $days = max(1, $days);
        $user = Db::name('user')->where('id', $userId)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        $checkinDate = date('Y-m-d', $ts);
        if (Db::name('nft_sign_log')->where('user_id', $userId)->whereTime('createtime', 'between', [strtotime($checkinDate . ' 00:00:00'), strtotime($checkinDate . ' 23:59:59')])->count()) {
            $this->error('该用户在 ' . $checkinDate . ' 已有签到记录，无需补签');
        }

        // 补签上限校验（每人每月）
        $config = $this->readConfig('nft_sign_config', ['base_score' => 5, 'day7_bonus' => 20, 'day30_bonus' => 100, 'repair_limit' => 0]);
        $limit  = (int) ($config['repair_limit'] ?? 0);
        if ($limit > 0) {
            $monthRepairs = Db::name('nft_sign_log')
                ->where('user_id', $userId)
                ->where('is_repair', 1)
                ->whereTime('createtime', 'month')
                ->count();
            if ($monthRepairs >= $limit) {
                $this->error('该用户本月补签次数已达上限（' . $limit . ' 次）');
            }
        }

        // 命中阶梯奖励（按连续签到天数）
        $snapshotParts = [];
        if ((int) $config['base_score'] > 0) {
            $snapshotParts[] = '积分+' . (int) $config['base_score'];
        }
        $rule = CheckinRule::where('day_num', $days)->find();
        if ($rule) {
            $snapshotParts[] = $this->grantReward($userId, (int) $rule->reward_type, (int) $rule->reward_num, (int) $rule->collection_id, (int) $rule->pre_collection_id, 1, '补签阶梯奖励（' . $days . '天）');
        }

        Db::name('nft_sign_log')->insert([
            'user_id'    => $userId,
            'days'       => $days,
            'score'      => (int) $config['base_score'],
            'reward'     => implode(' + ', $snapshotParts),
            'is_repair'  => 1,
            'createtime' => $ts,
            'updatetime' => time(),
        ]);
        OperLog::record('签到管理', '手动补签', '用户#' . $userId, $checkinDate . '，连续 ' . $days . ' 天，' . implode(' + ', $snapshotParts));
        $this->success('补签成功' . ($rule ? '，已发放阶梯奖励' : ''));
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
        $row = Db::name('config')->where('name', $key)->find();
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
