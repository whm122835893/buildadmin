<?php

namespace app\admin\controller\nft;

use Throwable;
use app\admin\model\nft\Banner as BannerModel;
use app\common\controller\Backend;

/**
 * 轮播图管理
 */
class Banner extends Base
{
    /**
     * @var object
     * @phpstan-var BannerModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'title,group';

    protected string|array $defaultSortField = 'weigh,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new BannerModel();
    }
}
