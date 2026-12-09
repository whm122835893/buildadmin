<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\model\relation\BelongsTo;
use think\Model;

/**
 * Whitelist 模型
 * 数据表：nft_whitelist
 */
class Whitelist extends Model
{
    protected $name = 'nft_whitelist';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    // 过期状态展示（append 数组不可加类型声明，会与 think\Model 父类冲突）
    protected $append = ['expired', 'expired_text'];

    public function getExpiredAttr($value, $row): int
    {
        return (int) $row['expires'] > 0 && (int) $row['expires'] < time() ? 1 : 0;
    }

    public function getExpiredTextAttr($value, $row): string
    {
        return $this->getExpiredAttr($value, $row) ? '已过期' : '';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }
}
