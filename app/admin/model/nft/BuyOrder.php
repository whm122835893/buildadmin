<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 求购单模型
 * 数据表：nft_buy_order
 */
class BuyOrder extends Model
{
    protected $name = 'nft_buy_order';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function user()
    {
        return $this->belongsTo(\app\admin\model\User::class, 'user_id');
    }

    public function collection()
    {
        return $this->belongsTo(Collection::class, 'collection_id');
    }
}
