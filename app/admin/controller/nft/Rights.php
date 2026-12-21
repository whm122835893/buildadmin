<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Rights as RightsModel;
use app\common\controller\Backend;

/**
 * 权益管理
 */
class Rights extends Base
{
    /**
     * @var object
     * @phpstan-var RightsModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'id,title';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['collection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new RightsModel();
    }

    /**
     * 删除校验：已有核销/发放记录的权益禁止删除，防止权益记录悬空
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的权益');
        }
        $titles = $this->model->where('id', 'in', $ids)
            ->where('id', 'in', Db::name('nft_rights_log')->column('rights_id'))
            ->column('title');
        if ($titles) {
            $this->error('权益「' . implode('、', $titles) . '」存在发放/核销记录，禁止删除');
        }
        parent::del();
    }
}
