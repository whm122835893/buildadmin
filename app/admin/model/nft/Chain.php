<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * Chain 模型
 * 数据表：nft_chain_log
 */
class Chain extends Model
{
    protected $name = 'nft_chain_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    protected $type = ['chain_response' => 'json'];
}
