<?php

namespace app\admin\model\nft;

use think\model\relation\BelongsTo;
use think\Model;

/**
 * Merge 模型
 * 数据表：nft_merge
 */
class Merge extends Model
{
    protected $name = 'nft_merge';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    protected $type = ['cost_items' => 'json'];

    public function resultCollection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'result_collection_id');
    }
}
