<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Series as SeriesModel;
use app\common\controller\Backend;

/**
 * 藏品系列
 */
class Series extends Base
{
    /**
     * @var object
     * @phpstan-var SeriesModel
     */
    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'name,description';

    protected string|array $defaultSortField = 'weigh,desc';

    protected array $withJoinTable = ['category'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new SeriesModel();
    }

    /**
     * 删除校验：系列下仍有藏品时禁止删除，防止藏品系列信息悬空
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的系列');
        }
        $names = $this->model->where('id', 'in', $ids)
            ->where('id', 'in', Db::name('nft_collection')->where('series_id', '>', 0)->column('series_id'))
            ->column('name');
        if ($names) {
            $this->error('系列「' . implode('、', $names) . '」下仍有藏品，请先移除或转移藏品后再删除');
        }
        parent::del();
    }
}
