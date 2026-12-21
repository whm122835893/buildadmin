<?php

namespace app\admin\controller\nft;

use app\admin\model\nft\Setting as SettingModel;
use app\admin\model\nft\OperLog;
use app\admin\library\Auth;

/**
 * 运营参数（对齐 houtai 标准）
 * 分组：brand=平台品牌 trade=交易参数 activity=活动参数 reward=奖励参数
 * 仅超级管理员可访问；save 只允许更新库中已存在的参数名，防止任意写入
 */
class Setting extends Base
{
    protected object $model;

    protected array $noNeedPermission = ['*'];

    /**
     * 分组中文名映射
     */
    protected array $groupTitles = [
        'brand'    => '平台品牌',
        'trade'    => '交易参数',
        'activity' => '活动参数',
        'reward'   => '奖励参数',
    ];

    public function initialize(): void
    {
        parent::initialize();
        if (!Auth::instance()->isSuperAdmin()) {
            $this->error('仅超级管理员可访问', [], 401);
        }
        $this->model = new SettingModel();
    }

    /**
     * 参数列表（brand 分组单独返回，其余按 group 归组）
     */
    public function index(): void
    {
        // 聚合查询必须用 select()（find() 无 where 条件会短路返回空）
        $rows = $this->model->order('id', 'asc')->select();

        $brand  = ['site_logo' => '', 'site_name' => ''];
        $groups = [];
        foreach ($rows as $row) {
            $group = (string) $row['group'];
            $name  = (string) $row['name'];
            $value = (string) ($row['value'] ?? '');

            // 寄售手续费率已迁至「寄售市场」页维护（fee/feeSave 接口），此处不再展示
            if ($name === 'consign_fee_rate') {
                continue;
            }

            if ($group === 'brand') {
                $brand[$name] = $value;
                continue;
            }
            if (!isset($groups[$group])) {
                $groups[$group] = [
                    'name'  => $group,
                    'title' => $this->groupTitles[$group] ?? $group,
                    'items' => [],
                ];
            }
            $groups[$group]['items'][] = [
                'name'  => $name,
                'title' => (string) $row['title'],
                'value' => $value,
            ];
        }

        $this->success('', [
            'brand'  => $brand,
            'groups' => array_values($groups),
        ]);
    }

    /**
     * 保存参数（POST data: {name: value, ...}）
     */
    public function save(): void
    {
        $data = $this->request->post('data/a', []);
        if (!$data || !is_array($data)) {
            $this->error('没有需要保存的参数');
        }

        // 只允许更新库中已存在的 name，防止任意写入
        $known = $this->model->where('name', 'in', array_keys($data))->column('value', 'name');
        if (!$known) {
            $this->error('没有可更新的参数');
        }

        $now        = time();
        $siteName   = '';
        $modeSwitch = '';
        $changedNum = 0;
        foreach ($data as $name => $value) {
            if (!isset($known[$name])) {
                continue;
            }
            $value = (string) $value;
            if ($name === 'theme_mode' && !in_array($value, ['sync_c', 'custom'])) {
                $this->error('配色模式取值不合法（sync_c=同步C端 / custom=自主配色）');
            }
            if (in_array($name, ['theme_color', 'theme_page_color']) && $value !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                $this->error('主题色格式错误，应为 #RRGGBB 十六进制色值');
            }
            if ($name === 'theme_side_color' && $value !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                $this->error('侧边栏色格式错误，应为 #RRGGBB 十六进制色值');
            }
            if ($name === 'site_bg_mode' && !in_array($value, ['light', 'dark', 'system'], true)) {
                $this->error('C端背景模式不合法（light/dark/system）');
            }
            if ($name === 'site_accent' && $value !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
                $this->error('C端辅色格式错误，应为 #RRGGBB 或留空（主色派生）');
            }
            if ($name === 'kk_icon_shape' && !in_array($value, ['circle', 'squircle', 'plain'], true)) {
                $this->error('金刚区图标样式不合法（circle/squircle/plain）');
            }
            if ($known[$name] === $value) {
                continue; // 值未变化
            }
            $this->model->where('name', $name)->update([
                'value'      => $value,
                'updatetime' => $now,
            ]);
            $changedNum++;
            if ($name === 'site_name' && $value !== '') {
                $siteName = $value;
            }
            if ($name === 'theme_mode') {
                $modeSwitch = $value === 'custom' ? '自主配色' : '同步C端主色';
            }
        }

        if ($changedNum > 0) {
            if ($modeSwitch !== '') {
                OperLog::record('运营参数', '切换配色模式', 'theme_mode', '后台配色模式切换为：' . $modeSwitch . '（共更新 ' . $changedNum . ' 项）');
            } elseif ($siteName !== '') {
                OperLog::record('运营参数', '修改品牌', 'site_name', '平台名称变更为：' . $siteName);
            } else {
                OperLog::record('运营参数', '保存参数', '', '共更新 ' . $changedNum . ' 项');
            }
        }

        $this->success($changedNum > 0 ? '保存成功，共更新 ' . $changedNum . ' 项' : '参数无变化', ['changed' => $changedNum]);
    }
}
