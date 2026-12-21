<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * MergeLog 模型
 * 数据表：nft_merge_log
 */
class MergeLog extends Model
{
    protected $name = 'nft_merge_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = false;

    protected $type = ['cost_detail' => 'json'];
}
