<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 钱包流水模型（参照 houtai 标准：每笔动账必须带变动前后余额快照）
 */
class WalletLog extends Model
{
    protected $autoWriteTimestamp = true;
    protected $createTime = 'createtime';
    protected $name = 'nft_wallet_log';

    /**
     * 动账类型映射
     */
    public static array $typeMap = [
        'recharge'     => '充值',
        'consume'      => '消费',
        'income'       => '收款',
        'expense'      => '支出',
        'freeze'       => '冻结',
        'unfreeze'     => '解冻',
        'refund'       => '退款',
        'admin_adjust' => '后台调整',
    ];
}
