<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Merge as MergeModel;
use app\common\controller\Backend;

/**
 * 合成管理
 */
class Merge extends Base
{
    /**
     * @var object
     * @phpstan-var MergeModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'name';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['resultCollection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new MergeModel();
    }

    /**
     * 删除校验：已有合成记录的规则禁止删除，防止合成记录悬空
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的合成规则');
        }
        $names = $this->model->where('id', 'in', $ids)
            ->where('id', 'in', Db::name('nft_merge_log')->column('merge_id'))
            ->column('name');
        if ($names) {
            $this->error('合成规则「' . implode('、', $names) . '」存在合成记录，禁止删除');
        }
        parent::del();
    }
}
