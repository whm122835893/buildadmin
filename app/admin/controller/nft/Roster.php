<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Roster as RosterModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 名单管理（人群快照：生成即冻结，供空投「按名单」与白名单导入使用）
 */
class Roster extends Backend
{
    /**
     * @var object
     * @phpstan-var RosterModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime', 'user_ids', 'user_count', 'referenced', 'cond_params', 'cond_desc', 'cond_type', 'admin_name'];

    protected string|array $quickSearchField = 'name';

    protected string|array $defaultSortField = 'id,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new RosterModel();
    }

    /**
     * 预览圈人（不落库）：返回命中人数 + 条件摘要
     */
    public function estimate(): void
    {
        $condType = $this->request->post('cond_type/d', 0);
        $params   = $this->request->post('params/a', []);
        try {
            $result = RosterModel::circle($condType, $params);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('', ['count' => count($result['ids']), 'desc' => $result['desc']]);
    }

    /**
     * 生成名单（快照冻结：人数与明细不再随数据变化）
     */
    public function create(): void
    {
        $name     = trim((string) $this->request->post('name/s', ''));
        $condType = $this->request->post('cond_type/d', 0);
        $params   = $this->request->post('params/a', []);
        if ($name === '') {
            $this->error('请输入名单名称');
        }
        if (!isset(RosterModel::COND_TYPES[$condType])) {
            $this->error('无效的圈人条件类型');
        }
        try {
            $result = RosterModel::circle($condType, $params);
        } catch (Throwable $e) {
            $this->error($e->getMessage());
        }
        if (count($result['ids']) === 0) {
            $this->error('圈人结果为 0 人，请调整条件后重试');
        }
        $now = time();
        $id  = Db::name('nft_roster')->insertGetId([
            'name'        => $name,
            'cond_type'   => $condType,
            'cond_params' => json_encode($params, JSON_UNESCAPED_UNICODE),
            'cond_desc'   => $result['desc'],
            'user_ids'    => implode(',', $result['ids']),
            'user_count'  => count($result['ids']),
            'admin_name'  => $this->auth->username ?: '',
            'createtime'  => $now,
            'updatetime'  => $now,
        ]);
        OperLog::record('名单管理', '生成名单', '名单#' . $id, $name . '：' . $result['desc'] . '，命中 ' . count($result['ids']) . ' 人');
        $this->success('名单已生成（快照冻结）', ['id' => $id, 'count' => count($result['ids']), 'desc' => $result['desc']]);
    }

    /**
     * 名单用户明细（分页读取快照 user_ids）
     */
    public function users(): void
    {
        $id    = $this->request->get('id/d', 0);
        $page  = max(1, $this->request->get('page/d', 1));
        $limit = min(100, max(1, $this->request->get('limit/d', 20)));
        $row   = Db::name('nft_roster')->where('id', $id)->find();
        if (!$row) {
            $this->error('名单不存在');
        }
        $ids = array_filter(array_map('intval', explode(',', (string)$row['user_ids'])));
        $total = count($ids);
        $slice = array_slice($ids, ($page - 1) * $limit, $limit);
        $list  = $slice ? Db::name('user')->whereIn('id', $slice)
            ->field('id,nickname,mobile,create_time')->select()->toArray() : [];
        $this->success('', ['total' => $total, 'list' => $list, 'cond_desc' => $row['cond_desc']]);
    }

    /**
     * 删除（被空投/白名单引用的名单不可删除，只能查看；软删除入回收站）
     */
    public function del(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的名单');
        }
        $referenced = Db::name('nft_roster')->whereIn('id', $ids)->where('referenced', 1)->column('name');
        if ($referenced) {
            $this->error('以下名单已被空投任务引用，不可删除：' . implode('、', $referenced));
        }
        $count = \app\admin\model\nft\Trash::softIn($this->model, 'roster', $ids, '管理员');
        if ($count === 0) {
            $this->error('记录不存在或已被删除');
        }
        OperLog::record('名单管理', '删除(入回收站)', 'id#' . implode(',', $ids), '共 ' . $count . ' 条');
        $this->success('已移入回收站，可在回收站恢复', ['count' => $count]);
    }

    /**
     * 名单下拉选项（供空投按名单 / 白名单导入引用，仅返回未被引用也可引用的快照）
     */
    public function options(): void
    {
        $rows = Db::name('nft_roster')->order('id', 'desc')
            ->field('id,name,user_count,cond_type,cond_desc,referenced')->limit(200)->select()->toArray();
        $this->success('', ['list' => $rows]);
    }
}
