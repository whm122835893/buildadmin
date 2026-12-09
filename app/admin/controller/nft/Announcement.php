<?php

namespace app\admin\controller\nft;

use Throwable;
use app\admin\model\nft\Announcement as AnnouncementModel;
use app\common\controller\Backend;

/**
 * 公告管理（对齐 houtai notice 定时发布标准）
 * publish_time 为空 = 立即发布；设置了时间 = 到点自动对外可见（管理端展示发布状态）
 */
class Announcement extends Base
{
    /**
     * @var object
     * @phpstan-var AnnouncementModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'title';

    protected string|array $defaultSortField = 'weigh,desc';

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new AnnouncementModel();
    }

    /**
     * 添加/编辑：publish_time datetime→时间戳归一化（防 int 字段截断）
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $this->normalizePublishTime();
        }
        parent::add();
    }

    public function edit(): void
    {
        if ($this->request->isPost()) {
            $this->normalizePublishTime();
        }
        parent::edit();
    }

    private function normalizePublishTime(): void
    {
        $pt = $this->request->post('publish_time', '');
        if ($pt !== '' && $pt !== null && !is_numeric((string) $pt)) {
            $this->withPostRaw(array_merge($this->request->post(), [
                'publish_time' => strtotime((string) $pt) ?: null,
            ]));
        }
    }
}
