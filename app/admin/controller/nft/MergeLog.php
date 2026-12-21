<?php

namespace app\admin\controller\nft;

use Throwable;
use app\admin\model\nft\MergeLog as MergeLogModel;
use app\common\controller\Backend;

/**
 * 合成记录
 */
class MergeLog extends Base
{
    /**
     * @var object
     * @phpstan-var MergeLogModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'username';

    protected string|array $defaultSortField = 'id,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new MergeLogModel();
    }
}
