<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * AirdropLog 模型
 * 数据表：nft_airdrop_log
 */
class AirdropLog extends Model
{
    protected $name = 'nft_airdrop_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = false;
}
