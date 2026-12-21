<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 藏品置换单模型（对齐 houtai swap 标准）
 */
class Swap extends Model
{
    protected $name = 'nft_swap';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function user()
    {
        return $this->belongsTo(\app\admin\model\User::class, 'user_id');
    }

    public function outCollection()
    {
        return $this->belongsTo(Collection::class, 'out_collection_id');
    }

    public function inCollection()
    {
        return $this->belongsTo(Collection::class, 'in_collection_id');
    }
}
