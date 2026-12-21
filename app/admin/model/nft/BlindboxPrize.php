<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * BlindboxPrize 模型（对齐 houtai blindbox_prize 标准）
 * 数据表：nft_blindbox_prize
 */
class BlindboxPrize extends Model
{
    protected $name = 'nft_blindbox_prize';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';
}
