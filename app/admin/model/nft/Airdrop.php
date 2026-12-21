<?php

namespace app\admin\model\nft;

use think\model\relation\BelongsTo;
use think\Model;

/**
 * Airdrop 模型
 * 数据表：nft_airdrop
 */
class Airdrop extends Model
{
    protected $name = 'nft_airdrop';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }

    public function blindbox(): BelongsTo
    {
        return $this->belongsTo(Blindbox::class, 'blindbox_id');
    }
}
