<?php

namespace app\admin\controller\nft;

use Throwable;
use app\admin\model\nft\RightsLog as RightsLogModel;
use app\common\controller\Backend;

/**
 * 核销记录
 */
class RightsLog extends Base
{
    /**
     * @var object
     * @phpstan-var RightsLogModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'code';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['rights', 'user'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new RightsLogModel();
    }
}
