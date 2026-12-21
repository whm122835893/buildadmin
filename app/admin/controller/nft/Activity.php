<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\WheelActivity;
use app\admin\model\nft\OperLog;

/**
 * 活动中心（对齐 houtai 标准）
 * 统一管理四类活动的开启/关闭：
 * - 邀请有礼 / 每日签到 / 新人注册礼：系统唯一活动，开关存于 ba_config(nft_activity_config)
 * - 抽奖转盘：可创建多场次，开关存于 nft_wheel_activity.status
 */
class Activity extends Base
{
    protected array $noNeedPermission = ['*'];

    /**
     * 系统唯一活动 => 配置键
     */
    protected array $singleMap = [
        'invite'   => 'invite',
        'checkin'  => 'checkin',
        'register' => 'register',
    ];

    /**
     * 活动列表（聚合四类活动状态）
     */
    public function index(): void
    {
        $configRow = Db::name('config')->where('name', 'nft_activity_config')->value('value');
        $config    = $configRow ? (array) json_decode($configRow, true) : [];
        $default   = ['invite' => 1, 'checkin' => 1, 'register' => 1];
        $config    = array_merge($default, $config);

        $list = [
            ['type' => 'invite',   'name' => '邀请有礼',   'single' => 1, 'status' => (int) ($config['invite'] ?? 1),   'extra' => '阶梯规则在「邀请管理」配置'],
            ['type' => 'checkin',  'name' => '每日签到',   'single' => 1, 'status' => (int) ($config['checkin'] ?? 1),  'extra' => '奖励与阶梯在「签到管理」配置'],
            ['type' => 'register', 'name' => '新人注册礼', 'single' => 1, 'status' => (int) ($config['register'] ?? 1), 'extra' => '礼包配置在「注册活动」'],
        ];

        $wheels = WheelActivity::order('id', 'desc')->select();
        foreach ($wheels as $w) {
            $list[] = [
                'type'       => 'wheel',
                'id'         => (int) $w->id,
                'name'       => $w->title,
                'single'     => 0,
                'status'     => (int) $w->status,
                'start_time' => (int) $w->start_time,
                'end_time'   => (int) $w->end_time,
                'extra'      => '抽奖场次',
            ];
        }

        // 模块总开关（对齐 houtai mod_*：关闭后 C 端该模块整体隐藏，各场次配置保留）
        $modNames = ['mod_invite' => '邀请', 'mod_checkin' => '签到', 'mod_register' => '注册', 'mod_lottery' => '抽奖', 'mod_merge' => '合成'];
        $settingRows = Db::name('nft_setting')->whereIn('name', array_keys($modNames))->column('value', 'name');
        $mods = [];
        foreach ($modNames as $key => $title) {
            $mods[] = ['name' => $key, 'title' => $title, 'value' => (int) ($settingRows[$key] ?? 1)];
        }

        $this->success('', ['list' => $list, 'mods' => $mods]);
    }

    /**
     * 模块总开关切换（仅超管，白名单 5 个参数名，落审计）
     */
    public function modToggle(): void
    {
        if (!\app\admin\library\Auth::instance()->isSuperAdmin()) {
            $this->error('仅超级管理员可操作', [], 401);
        }
        $name = (string) $this->request->post('name/s', '');
        $titles = ['mod_invite' => '邀请', 'mod_checkin' => '签到', 'mod_register' => '注册', 'mod_lottery' => '抽奖', 'mod_merge' => '合成'];
        if (!isset($titles[$name])) {
            $this->error('未知模块');
        }
        $row = Db::name('nft_setting')->where('name', $name)->find();
        if (!$row) {
            $this->error('模块开关参数不存在，请先执行第 13 批 SQL');
        }
        $new = (int) $row['value'] ? 0 : 1;
        Db::name('nft_setting')->where('name', $name)->update(['value' => (string) $new, 'updatetime' => time()]);
        OperLog::record('活动中心', $new ? '开启模块' : '关闭模块', $titles[$name], $new ? 'C 端该模块恢复展示' : 'C 端该模块整体隐藏，各场次配置保留');
        $this->success(($new ? '「' . $titles[$name] . '」模块已开启' : '「' . $titles[$name] . '」模块已关闭，C 端整体隐藏'), ['name' => $name, 'value' => $new]);
    }

    /**
     * 开启/关闭活动
     * 参数：type=invite|checkin|register|wheel, id=转盘场次ID(仅wheel), status=1|0
     */
    public function toggle(): void
    {
        $type   = $this->request->param('type/s', '');
        $id     = $this->request->param('id/d', 0);
        $status = $this->request->param('status/d', 0) ? 1 : 0;

        if (isset($this->singleMap[$type])) {
            $configRow = Db::name('config')->where('name', 'nft_activity_config')->value('value');
            $config    = $configRow ? (array) json_decode($configRow, true) : [];
            $config[$this->singleMap[$type]] = $status;
            $save = ['name' => 'nft_activity_config', 'group' => 'nft', 'value' => json_encode($config, JSON_UNESCAPED_UNICODE), 'type' => 'array', 'title' => '活动中心开关'];
            if ($configRow !== null || Db::name('config')->where('name', 'nft_activity_config')->count()) {
                Db::name('config')->where('name', 'nft_activity_config')->update($save);
            } else {
                Db::name('config')->insert($save);
            }
            $nameMap = ['invite' => '邀请有礼', 'checkin' => '每日签到', 'register' => '新人注册礼'];
            OperLog::record('活动中心', $status ? '开启活动' : '关闭活动', $nameMap[$type], '');
            $this->success($status ? '活动已开启' : '活动已关闭');
        }

        if ($type === 'wheel') {
            $activity = WheelActivity::find($id);
            if (!$activity) {
                $this->error('抽奖场次不存在');
            }
            if ($status === 1) {
                $prizeCount = Db::name('nft_wheel_prize')->where('activity_id', $id)->count();
                $probSum    = (int) Db::name('nft_wheel_prize')->where('activity_id', $id)->sum('probability');
                if ($prizeCount <= 0 || $probSum <= 0) {
                    $this->error('开启前请先在「抽奖转盘-奖池配置」中添加奖品并设置概率');
                }
            }
            $activity->status = $status;
            $activity->save();
            OperLog::record('活动中心', $status ? '开启活动' : '关闭活动', '抽奖场次#' . $id, $activity->title);
            $this->success($status ? '活动已开启' : '活动已关闭');
        }

        $this->error('未知活动类型');
    }
}
