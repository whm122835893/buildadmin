<?php

namespace app\admin\model\nft;

use think\Model;
use think\facade\Db;

/**
 * Announcement 模型
 * 数据表：nft_announcement
 */
class Announcement extends Model
{
    protected $name = 'nft_announcement';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    /**
     * 发布状态（定时发布到点自动可见）：1=已发布 0=待发布
     */
    protected $append = ['publish_state', 'publish_state_text', 'category_name'];

    public function getPublishStateAttr($value, array $data): int
    {
        $pt = (int) ($data['publish_time'] ?? 0);
        if ($pt <= 0) {
            return 1;
        }
        return time() >= $pt ? 1 : 0;
    }

    public function getPublishStateTextAttr($value, array $data): string
    {
        return $this->getPublishStateAttr($value, $data) ? '已发布' : '待发布';
    }

    /**
     * 分类名称（公告分类管理维护，0=未分类）
     */
    public function getCategoryNameAttr($value, array $data): string
    {
        $cid = (int) ($data['category_id'] ?? 0);
        if ($cid <= 0) {
            return '未分类';
        }
        $title = Db::name('nft_notice_category')->where('id', $cid)->where('deletetime', 0)->value('title');
        return (string) ($title ?: '分类#' . $cid);
    }
}
