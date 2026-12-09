<?php

namespace app\admin\controller\nft;

use Throwable;
use app\admin\model\nft\AirdropLog as AirdropLogModel;
use app\common\controller\Backend;

/**
 * 空投记录
 */
class AirdropLog extends Base
{
    /**
     * @var object
     * @phpstan-var AirdropLogModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'username';

    protected string|array $defaultSortField = 'id,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new AirdropLogModel();
    }
}
