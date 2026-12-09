<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Category as CategoryModel;
use app\common\controller\Backend;

/**
 * 藏品分类
 */
class Category extends Base
{
    /**
     * @var object
     * @phpstan-var CategoryModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'name,description';

    protected string|array $defaultSortField = 'weigh,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new CategoryModel();
    }

    /**
     * 删除校验：分类下仍有藏品时禁止删除，防止藏品分类信息悬空
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的分类');
        }
        $names = $this->model->where('id', 'in', $ids)
            ->where('id', 'in', Db::name('nft_collection')->where('category_id', '>', 0)->column('category_id'))
            ->column('name');
        if ($names) {
            $this->error('分类「' . implode('、', $names) . '」下仍有藏品，请先移除或转移藏品后再删除');
        }
        parent::del();
    }
}
