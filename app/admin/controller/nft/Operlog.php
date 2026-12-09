<?php

namespace app\admin\controller\nft;

use app\admin\model\nft\OperLog as OperLogModel;

/**
 * 日志审计（只读）
 */
class Operlog extends Base
{
    /**
     * @var object
     * @phpstan-var OperLogModel
     */
    protected object $model;

    protected string|array $quickSearchField = 'id,admin_name,module,action,target,detail';

    protected string|array $defaultSortField = 'id,desc';

    // 只读：不提供任何写入口
    protected bool $noNeedAdd = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new OperLogModel();
    }
}
