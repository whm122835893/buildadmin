<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 抽签码模型（对齐 houtai raffle_code 标准）
 * 来源：1=报名自动发码 2=邀请得码 3=后台手动发放
 */
class LotteryCode extends Model
{
    protected $name = 'nft_lottery_code';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public const SOURCE_MAP = [
        1 => '报名',
        2 => '邀请',
        3 => '后台手动',
    ];

    public const STATUS_MAP = [
        0 => '有效',
        1 => '已中签',
        2 => '已作废',
    ];

    /**
     * 生成唯一码值（10 位纯数字，同活动内唯一）
     */
    public static function makeCode(int $lotteryId): string
    {
        for ($i = 0; $i < 10; $i++) {
            $code = (string) random_int(1000000000, 9999999999);
            $exists = self::where('lottery_id', $lotteryId)->where('code', $code)->count();
            if (!$exists) {
                return $code;
            }
        }
        return (string) time();
    }
}
