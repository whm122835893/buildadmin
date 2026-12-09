<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\OperLog;

/**
 * 注册活动（新人注册礼，对齐 houtai 标准）
 *
 * 新人礼包 = 抽奖次数(rg_chance) + 藏品(rg_collection_id) + 优先购资格(rg_pre_num，目标藏品 rg_pre_collection_id，未发售可预配置)
 * 邀请人奖励 = 类型(rg_inviter_type: 1=抽奖次数 2=藏品 3=优先购资格) + 数量 + 藏品ID + 目标藏品ID
 * 发放记录：C 端注册产生；管理端提供「手动发放」用于闭环验证（同一用户防重复发放）
 */
class Register extends Base
{
    protected array $noNeedPermission = ['*'];

    protected string $configKey = 'nft_register_config';

    protected array $configDefault = [
        'rg_chance'                   => 0,
        'rg_collection_id'            => 0,
        'rg_pre_num'                  => 0,
        'rg_pre_collection_id'        => 0,
        'rg_inviter_type'             => 1,
        'rg_inviter_num'              => 0,
        'rg_inviter_collection_id'    => 0,
        'rg_inviter_pre_collection_id' => 0,
    ];

    /**
     * 配置 + 发放记录分页
     */
    public function index(): void
    {
        $row    = Db::name('config')->where('name', $this->configKey)->value('value');
        $config = array_merge($this->configDefault, $row ? (array) json_decode($row, true) : []);

        $keyword = $this->request->get('keyword/s', '');
        $limit   = $this->request->get('limit/d', 10);
        $page    = $this->request->get('page/d', 1);

        $where = [];
        if ($keyword !== '') {
            $userIds = Db::name('user')->where('nickname|username', 'like', '%' . str_replace('%', '\%', $keyword) . '%')->column('id');
            $where[] = ['user_id', 'in', $userIds ?: [0]];
        }

        $total = Db::name('nft_register_log')->where($where)->count();
        $logs  = Db::name('nft_register_log')->where($where)->order('id', 'desc')->page($page, $limit)->select()->toArray();
        $users = Db::name('user')->whereIn('id', array_unique(array_merge(array_column($logs, 'user_id'), array_filter(array_column($logs, 'inviter_id')))))->column('nickname', 'id');
        foreach ($logs as &$log) {
            $log['nickname']         = $users[$log['user_id']] ?? ('用户#' . $log['user_id']);
            $log['inviter_nickname'] = $users[$log['inviter_id']] ?? ($log['inviter_id'] ? '用户#' . $log['inviter_id'] : '-');
        }
        unset($log);

        // 收集配置中引用的藏品名（前端展示用）
        $colIds = array_values(array_unique(array_filter([$config['rg_collection_id'], $config['rg_pre_collection_id'], $config['rg_inviter_collection_id'], $config['rg_inviter_pre_collection_id']])));
        $config['collection_names'] = $colIds ? Db::name('nft_collection')->whereIn('id', $colIds)->column('name', 'id') : [];

        $this->success('', ['config' => $config, 'logs' => $logs, 'total' => $total]);
    }

    /**
     * 保存配置（校验前置，把不可能配置出错误状态）
     */
    public function save(): void
    {
        $data  = $this->request->post();
        $allow = array_keys($this->configDefault);
        $save  = $this->configDefault;

        // 邀请人奖励类型校验
        $inviterType = (int) ($data['rg_inviter_type'] ?? 1);
        if ($inviterType < 1 || $inviterType > 3) {
            $this->error('邀请人奖励类型错误');
        }
        if ($inviterType == 2 && (int) ($data['rg_inviter_collection_id'] ?? 0) <= 0) {
            $this->error('邀请人藏品奖励需选择藏品');
        }
        if ($inviterType == 3 && (int) ($data['rg_inviter_pre_collection_id'] ?? 0) <= 0) {
            $this->error('邀请人优先购奖励需选择目标藏品（未发售藏品可预配置）');
        }

        // 优先购资格必须绑定目标藏品
        $preNum = (int) ($data['rg_pre_num'] ?? 0);
        if ($preNum > 0 && (int) ($data['rg_pre_collection_id'] ?? 0) <= 0) {
            $this->error('新人优先购资格需选择目标藏品（未发售藏品可预配置）');
        }

        foreach ($allow as $name) {
            if (isset($data[$name])) {
                $save[$name] = (int) $data[$name];
            }
        }

        $row = Db::name('config')->where('name', $this->configKey)->value('id');
        if ($row) {
            Db::name('config')->where('name', $this->configKey)->update(['value' => json_encode($save, JSON_UNESCAPED_UNICODE)]);
        } else {
            Db::name('config')->insert(['name' => $this->configKey, 'group' => 'nft', 'value' => json_encode($save, JSON_UNESCAPED_UNICODE), 'type' => 'array', 'title' => '注册活动配置']);
        }
        OperLog::record('注册活动', '保存配置', 'register', json_encode($save, JSON_UNESCAPED_UNICODE));
        $this->success('配置已保存');
    }

    /**
     * 手动发放（管理端闭环：指定用户执行注册礼；C 端注册接口接入后自动发放）
     */
    public function grant(): void
    {
        $userId = $this->request->post('user_id/d', 0);
        if ($userId <= 0) {
            $this->error('请填写用户ID');
        }
        $user = Db::name('user')->where('id', $userId)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        if (Db::name('nft_register_log')->where('user_id', $userId)->count()) {
            $this->error('该用户已发放过注册礼');
        }

        $row    = Db::name('config')->where('name', $this->configKey)->value('value');
        $config = array_merge($this->configDefault, $row ? (array) json_decode($row, true) : []);

        $activityRow = Db::name('config')->where('name', 'nft_activity_config')->value('value');
        $activityCfg = $activityRow ? (array) json_decode($activityRow, true) : [];
        if (!((int) ($activityCfg['register'] ?? 1))) {
            $this->error('新人注册礼活动未开启（活动中心）');
        }

        // 邀请人：取该用户作为被邀请人的最近一条邀请记录
        $inviterId = (int) (Db::name('nft_invite_log')->where('invitee_id', $userId)->where('status', 'normal')->order('id', 'desc')->value('user_id') ?: 0);

        Db::startTrans();
        try {
            $snapshot = [];
            // 新人礼包：抽奖次数
            if ((int) $config['rg_chance'] > 0) {
                $snapshot[] = $this->grantReward($userId, 1, (int) $config['rg_chance'], 0, 0, 2, '新人注册礼');
            }
            // 新人礼包：藏品
            if ((int) $config['rg_collection_id'] > 0) {
                $snapshot[] = $this->grantReward($userId, 2, 1, (int) $config['rg_collection_id'], 0, 2, '新人注册礼');
            }
            // 新人礼包：优先购资格
            if ((int) $config['rg_pre_num'] > 0) {
                $snapshot[] = $this->grantReward($userId, 3, (int) $config['rg_pre_num'], 0, (int) $config['rg_pre_collection_id'], 2, '新人注册礼');
            }

            // 邀请人奖励
            $inviterSnapshot = '';
            if ($inviterId > 0 && (int) $config['rg_inviter_num'] > 0) {
                $type = (int) $config['rg_inviter_type'];
                if ($type == 1) {
                    $inviterSnapshot = $this->grantReward($inviterId, 1, (int) $config['rg_inviter_num'], 0, 0, 2, '邀请注册奖励');
                } elseif ($type == 2) {
                    $inviterSnapshot = $this->grantReward($inviterId, 2, (int) $config['rg_inviter_num'], (int) $config['rg_inviter_collection_id'], 0, 2, '邀请注册奖励');
                } elseif ($type == 3) {
                    $inviterSnapshot = $this->grantReward($inviterId, 3, (int) $config['rg_inviter_num'], 0, (int) $config['rg_inviter_pre_collection_id'], 2, '邀请注册奖励');
                }
            }

            Db::name('nft_register_log')->insert([
                'user_id'        => $userId,
                'reward'         => $snapshot ? implode(' + ', $snapshot) : '（未配置礼包）',
                'collection_id'  => (int) $config['rg_collection_id'],
                'inviter_id'     => $inviterId,
                'inviter_reward' => $inviterSnapshot,
                'status'         => 1,
                'createtime'     => time(),
            ]);
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }

        OperLog::record('注册活动', '手动发放', '用户#' . $userId, implode('；', array_filter([$user['nickname'], $inviterSnapshot ? '邀请人：' . $inviterSnapshot : ''])));
        $this->success('注册礼已发放');
    }
}
