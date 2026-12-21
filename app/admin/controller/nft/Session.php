<?php

namespace app\admin\controller\nft;

use think\facade\Db;
use app\admin\model\nft\ActSession as ActSessionModel;
use app\admin\model\nft\OperLog;

/**
 * 多场次活动（邀请/签到/注册统一场次，对齐 houtai act_session 标准）
 *
 * 展示态 = 人工开关 × 时间窗：已关闭/未开始/开启中/已结束
 * start_time=0 表示立即开始；end_time=0 表示常驻不结束
 * 规则表（签到/邀请/注册记录）通过 activity_id 关联场次，0=常驻默认场
 */
class Session extends Base
{
    protected object $model;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new ActSessionModel();
    }

    /**
     * 分页 + 展示态计算
     */
    public function index(): void
    {
        $type   = $this->request->get('type/d', -1);
        $state  = $this->request->get('state/d', -1);
        $limit  = $this->request->get('limit/d', 10);
        $page   = $this->request->get('page/d', 1);

        $query = Db::name('nft_act_session')->where('is_deleted', 0);
        if ($type > 0) {
            $query->where('type', $type);
        }
        $list = $query->order('id', 'desc')->page($page, $limit)->select()->toArray();
        $total = Db::name('nft_act_session')->where('is_deleted', 0)
            ->where($type > 0 ? ['type' => $type] : [])->count();

        $now = time();
        foreach ($list as &$row) {
            $row['type_text']  = ActSessionModel::TYPE_MAP[$row['type']] ?? '未知';
            $row['state']      = ActSessionModel::stateOf($row, $now);
            $row['state_text'] = ['已关闭', '未开始', '开启中', '已结束'][$row['state']];
            $row['config']     = $row['config'] ? json_decode($row['config'], true) : null;
            // 关联规则数（签到/邀请规则挂本场次）
            $row['rule_count'] = Db::name('nft_checkin_rule')->where('activity_id', $row['id'])->count()
                + Db::name('nft_invite_rule')->where('activity_id', $row['id'])->count();
        }
        unset($row);

        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 添加/编辑场次
     */
    public function save(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $id   = $this->request->param('id/d', 0);
        $data = $this->request->post();
        $this->withPostRaw($data);

        $type = (int) ($data['type'] ?? 0);
        if (!isset(ActSessionModel::TYPE_MAP[$type])) {
            $this->error('请选择场次类型');
        }
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $this->error('请填写场次名称');
        }
        $startTime = !empty($data['start_time']) ? strtotime((string) $data['start_time']) : 0;
        $endTime   = !empty($data['end_time']) ? strtotime((string) $data['end_time']) : 0;
        if ($startTime > 0 && $endTime > 0 && $startTime >= $endTime) {
            $this->error('开始时间必须早于结束时间');
        }
        // config：全局过滤器会转义引号，解码还原后校验，统一 json_encode 落库（干净 JSON，无需模型解码）
        $config = $data['config'] ?? null;
        if (is_string($config)) {
            $config = htmlspecialchars_decode((string) $config, ENT_QUOTES);
            if (trim($config) === '') {
                $config = null;
            }
        }
        if ($config !== null) {
            if (is_string($config)) {
                $config = json_decode($config, true);
            }
            if (!is_array($config)) {
                $this->error('场次配置必须为合法 JSON');
            }
            $config = json_encode($config, JSON_UNESCAPED_UNICODE);
        }

        $save = [
            'type'       => $type,
            'title'      => $title,
            'start_time' => $startTime,
            'end_time'   => $endTime,
            'status'     => (int) ($data['status'] ?? 0) ? 1 : 0,
            'config'     => $config ?: '',
            'admin_id'   => $this->auth->id ?? 0,
        ];

        if ($id) {
            $row = $this->model->find($id);
            if (!$row) {
                $this->error(__('Record not found'));
            }
            $row->save($save);
            OperLog::record('活动场次', '编辑', '场次#' . $id, $title);
        } else {
            $this->model->save($save);
            OperLog::record('活动场次', '添加', '场次#' . $this->model->id, $title);
        }
        $this->success();
    }

    /**
     * 开关场次（人工开关，展示态仍受时间窗约束）
     */
    public function toggle(): void
    {
        $id     = $this->request->param('id/d', 0);
        $status = $this->request->param('status/d', 0) ? 1 : 0;
        $row = $this->model->find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }
        $row->save(['status' => $status]);
        OperLog::record('活动场次', $status ? '开启场次' : '关闭场次', '场次#' . $id, $row->title);
        $this->success();
    }

    /**
     * 删除（软删，保留关联规则可追溯）
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的场次');
        }
        $count = $this->model->where('id', 'in', $ids)->update(['is_deleted' => 1, 'updatetime' => time()]);
        OperLog::record('活动场次', '删除', '场次#' . implode(',', $ids), '共删除 ' . $count . ' 个');
        $this->success();
    }

    /**
     * 全部可选场次（签到/邀请规则关联下拉用）
     */
    public function options(): void
    {
        $type = $this->request->get('type/d', 0);
        $query = Db::name('nft_act_session')->where('is_deleted', 0);
        if ($type > 0) {
            $query->where('type', $type);
        }
        $list = $query->field(['id', 'type', 'title', 'start_time', 'end_time', 'status'])
            ->order('id', 'desc')->select()->toArray();
        $now = time();
        foreach ($list as &$row) {
            $row['state_text'] = ['已关闭', '未开始', '开启中', '已结束'][ActSessionModel::stateOf($row, $now)];
        }
        unset($row);
        $this->success('', ['list' => $list]);
    }
}
