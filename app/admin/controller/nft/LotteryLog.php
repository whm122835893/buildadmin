<?php

namespace app\admin\controller\nft;

use Throwable;
use app\admin\model\nft\LotteryLog as LotteryLogModel;
use app\common\controller\Backend;

/**
 * 申购记录
 */
class LotteryLog extends Base
{
    /**
     * @var object
     * @phpstan-var LotteryLogModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'user_id';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['lottery', 'user'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new LotteryLogModel();
    }
}
