<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 多场次活动模型（邀请/签到/注册统一场次，对齐 houtai act_session 标准）
 * 展示态 = 人工开关 × 时间窗：已关闭/未开始/开启中/已结束
 */
class ActSession extends Model
{
    protected $name = 'nft_act_session';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public const TYPE_MAP = [
        1 => '邀请',
        2 => '签到',
        3 => '注册',
    ];

    /**
     * 展示态：0=已关闭 1=未开始 2=开启中 3=已结束
     */
    public static function stateOf(array $row, int $now): int
    {
        if ((int) $row['status'] !== 1) {
            return 0;
        }
        $start = (int) $row['start_time'];
        $end   = (int) $row['end_time'];
        if ($start > 0 && $now < $start) {
            return 1;
        }
        if ($end > 0 && $now > $end) {
            return 3;
        }
        return 2;
    }
}
