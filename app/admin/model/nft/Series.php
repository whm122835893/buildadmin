<?php

namespace app\admin\model\nft;

use think\model\relation\BelongsTo;
use think\Model;

/**
 * Series 模型
 * 数据表：nft_series
 */
class Series extends Model
{
    protected $name = 'nft_series';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}
