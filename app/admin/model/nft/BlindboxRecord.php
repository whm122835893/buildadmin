<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * BlindboxRecord 模型（对齐 houtai blindbox_record 标准）
 * 数据表：nft_blindbox_record
 */
class BlindboxRecord extends Model
{
    protected $name = 'nft_blindbox_record';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = false;
}
