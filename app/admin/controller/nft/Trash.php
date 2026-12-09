<?php

namespace app\admin\controller\nft;

use app\admin\model\nft\Trash as TrashModel;
use app\admin\model\nft\OperLog;
use think\facade\Db;

/**
 * 回收站（软删除统一恢复/彻底删除，对齐 houtai trash 标准）
 * - 各业务控制器删除统一入回收站（行数据快照），可恢复 / 彻底删除 / 清空
 * - 恢复时校验主表 ID 冲突；快照随原行完整保存，子数据（各类记录日志）保留在库自动重关联
 */
class Trash extends Base
{
    /**
     * @var object
     * @phpstan-var TrashModel
     */
    protected object $model;

    protected array $noNeedPermission = ['*'];

    /**
     * 类型中文名映射（trash_type → 中文名）
     */
    public const TYPE_NAMES = [
        'user'         => '用户',
        'order'        => '订单',
        'collection'   => '藏品',
        'category'     => '分类',
        'announcement' => '公告',
        'lottery'      => '抽签活动',
        'wheel'        => '抽奖场次',
        'airdrop'      => '发放任务',
        'whitelist'    => '白名单',
        'roster'       => '名单',
    ];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new TrashModel();
    }

    /**
     * 回收站列表（类型筛选 + 关键词 + 分页）
     */
    public function index(): void
    {
        $type    = $this->request->get('type/s', '');
        $keyword = $this->request->get('keyword/s', '');
        $limit   = $this->request->get('limit/d', 10);
        $page    = $this->request->get('page/d', 1);

        $where = [];
        if ($type !== '') {
            $where[] = ['trash_type', '=', $type];
        }
        if ($keyword !== '') {
            $where[] = ['name', 'like', '%' . str_replace('%', '\%', $keyword) . '%'];
        }

        $total = TrashModel::where($where)->count();
        $list  = TrashModel::where($where)
            ->field(['id', 'trash_type', 'type_name', 'ref_table', 'ref_id', 'name', 'admin_name', 'deleted_at'])
            ->order('id', 'desc')
            ->page($page, $limit)
            ->select()->toArray();

        $this->success('', ['list' => $list, 'total' => $total, 'types' => TrashModel::TYPE_NAMES]);
    }

    /**
     * 恢复（快照回插主表，ID 冲突拦截）
     */
    public function restore(): void
    {
        $id  = $this->request->post('id/d', 0);
        $row = TrashModel::find($id);
        if (!$row) {
            $this->error('回收站记录不存在');
        }
        $payload = json_decode((string) $row->payload, true);
        if (!$payload) {
            $this->error('快照数据损坏，无法恢复');
        }
        $exists = Db::name($row->ref_table)->where('id', $row->ref_id)->find();
        if ($exists) {
            $this->error('恢复失败：' . $row->type_name . '列表已存在 ID ' . $row->ref_id . '，请先处理冲突');
        }
        // 快照仅回插真实表字段（防旧快照残留计算字段导致插入失败）
        $tableFields = array_flip(Db::name($row->ref_table)->getTableFields());
        Db::name($row->ref_table)->insert(array_intersect_key($payload, $tableFields));
        $row->delete();
        OperLog::record('回收站', '恢复', $row->type_name . '#' . $row->ref_id, '「' . $row->name . '」已恢复');
        $this->success('「' . $row->name . '」已恢复到' . $row->type_name . '列表');
    }

    /**
     * 彻底删除单条（仅删回收站记录，主表数据已删，不可恢复）
     */
    public function purge(): void
    {
        $id  = $this->request->post('id/d', 0);
        $row = TrashModel::find($id);
        if (!$row) {
            $this->error('回收站记录不存在');
        }
        $name = $row->name;
        $row->delete();
        OperLog::record('回收站', '彻底删除', $row->trash_type . '#' . $row->ref_id, '「' . $name . '」');
        $this->success('「' . $name . '」已彻底删除');
    }

    /**
     * 清空回收站（必须输入确认词「清空」）
     */
    public function clear(): void
    {
        $confirm = (string) $this->request->post('confirm/s', '');
        if ($confirm !== '清空') {
            $this->error('请输入「清空」确认词');
        }
        $count = TrashModel::count();
        TrashModel::where('1=1')->delete();
        OperLog::record('回收站', '清空', '', '共彻底删除 ' . $count . ' 条记录');
        $this->success('回收站已清空，共彻底删除 ' . $count . ' 条记录');
    }
}
