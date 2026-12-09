<?php

namespace app\admin\model\nft;

use think\model\relation\BelongsTo;
use think\Model;

/**
 * Lottery 模型
 * 数据表：nft_lottery
 */
class Lottery extends Model
{
    protected $name = 'nft_lottery';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }
}
