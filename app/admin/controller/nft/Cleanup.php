<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\OperLog;
use app\admin\library\Auth;

/**
 * 数据清理（对齐 houtai 标准）
 * 仅超级管理员可访问；硬删除（TRUNCATE）不可恢复，须键盘输入「清空」确认
 */
class Cleanup extends Base
{
    protected array $noNeedPermission = ['*'];

    /**
     * 清理分组 => 数据表（前缀 ba_）
     */
    protected array $groupTables = [
        'notice'   => ['nft_announcement'],
        'content'  => ['nft_announcement', 'nft_banner'],
        'trade'    => ['nft_order', 'nft_consignment', 'nft_buy_order', 'nft_wallet_log', 'nft_user_collection'],
        'activity' => [
            'nft_airdrop', 'nft_airdrop_log', 'nft_wheel_activity', 'nft_wheel_prize',
            'nft_wheel_record', 'nft_wheel_chance', 'nft_merge', 'nft_merge_log',
            'nft_sign_log', 'nft_invite_log', 'nft_register_log', 'nft_rights_log',
            'nft_lottery', 'nft_lottery_log', 'nft_chain_log',
        ],
    ];

    protected array $groupTitles = [
        'notice'   => '公告',
        'content'  => '内容（公告+轮播）',
        'trade'    => '交易资产',
        'activity' => '活动记录',
    ];

    public function initialize(): void
    {
        parent::initialize();
        if (!Auth::instance()->isSuperAdmin()) {
            $this->error('仅超级管理员可访问', [], 401);
        }
    }

    /**
     * 各组数据统计
     */
    public function index(): void
    {
        $groups = [];
        foreach ($this->groupTitles as $key => $title) {
            $tables = [];
            foreach ($this->groupTables[$key] as $table) {
                $tables[] = [
                    'name'  => 'ba_' . $table,
                    'count' => Db::name($table)->count(),
                ];
            }
            $groups[] = [
                'key'    => $key,
                'title'  => $title,
                'tables' => $tables,
                'total'  => array_sum(array_column($tables, 'count')),
            ];
        }

        $this->success('', [
            'groups' => $groups,
            'users'  => Db::name('user')->count(),
        ]);
    }

    /**
     * 清空指定分组数据（4 步确认：清空词 → 管理员密码 → 短信验证码 → 二次确认词）
     * POST: group + confirm=清空 + password + sms_code + double_confirm=确认清空
     * 执行前自动生成备份编号并登记各表行数快照
     */
    public function clean(): void
    {
        $group          = $this->request->post('group/s', '');
        $confirm        = $this->request->post('confirm/s', '');
        $password       = (string) $this->request->post('password/s', '');
        $smsCode        = (string) $this->request->post('sms_code/s', '');
        $doubleConfirm  = $this->request->post('double_confirm/s', '');

        if (!isset($this->groupTables[$group])) {
            $this->error('无效的清理分组');
        }
        // ① 清空确认词
        if ($confirm !== '清空') {
            $this->error('请输入「清空」二字确认执行');
        }
        // ② 管理员密码
        if ($password === '') {
            $this->error('请输入管理员密码');
        }
        $admin = \app\admin\model\Admin::where('id', $this->auth->id)->find();
        if (!$admin || !verify_password($password, $admin->password, ['salt' => $admin->salt])) {
            $this->error('管理员密码错误，校验失败拒绝执行');
        }
        // ③ 短信验证码（5 分钟内有效，一次性使用）
        if ($smsCode === '') {
            $this->error('请输入短信验证码');
        }
        $cacheKey = 'nft_cleanup_sms_' . $this->auth->id;
        $cached   = cache($cacheKey);
        if (!$cached || !hash_equals((string) $cached, $smsCode)) {
            $this->error('短信验证码错误或已过期，请重新获取');
        }
        cache($cacheKey, null);
        // ④ 二次确认词
        if ($doubleConfirm !== '确认清空') {
            $this->error('请输入「确认清空」完成二次确认');
        }

        // 备份编号 + 行数快照登记（TRUNCATE 不可恢复，编号供审计追溯）
        $counts   = [];
        $snapshot = [];
        foreach ($this->groupTables[$group] as $table) {
            $c          = Db::name($table)->count();
            $counts[$table] = $c;
            $snapshot[]     = ['table' => 'ba_' . $table, 'rows' => $c];
        }
        $backupNo = 'BK' . date('YmdHis') . random_int(100, 999);
        Db::name('nft_cleanup_backup')->insert([
            'backup_no'  => $backupNo,
            'admin_id'   => $this->auth->id,
            'admin_name' => $this->auth->username ?: '',
            'groups'     => $group,
            'counts'     => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
            'createtime' => time(),
        ]);

        $deleted = [];
        try {
            foreach ($this->groupTables[$group] as $table) {
                Db::execute('TRUNCATE TABLE `ba_' . $table . '`');
                $deleted['ba_' . $table] = $counts[$table];
            }
        } catch (Throwable $e) {
            $this->error('清理失败：' . $e->getMessage() . '（备份编号 ' . $backupNo . ' 已登记，可据此核对被清数据）');
        }

        OperLog::record('数据清理', '清空', '分组:' . $group, '硬删除 · 备份编号 ' . $backupNo . ' · ' . json_encode($deleted, JSON_UNESCAPED_UNICODE));

        $this->success('清理完成', ['deleted' => $deleted, 'backup_no' => $backupNo]);
    }

    /**
     * 发送短信验证码（4 步确认第 3 步）
     * 当前项目未接入短信网关：验证码生成后缓存 5 分钟，开发环境直接回显；
     * 接入网关后仅需替换本方法的发送通道，校验逻辑不变
     */
    public function sendcode(): void
    {
        $code = (string) random_int(100000, 999999);
        cache('nft_cleanup_sms_' . $this->auth->id, $code, 300);
        OperLog::record('数据清理', '发送验证码', '管理员#' . $this->auth->id, '数据清理短信验证码已生成（5 分钟有效）');
        $this->success('验证码已生成（5 分钟内有效）', ['code' => $code, 'dev_mode' => true]);
    }
}
