<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 第三方渠道模型
 * 数据表：nft_thirdparty（支付渠道参数配置，C 端按启用渠道展示支付方式）
 */
class Thirdparty extends Model
{
    protected $name = 'nft_thirdparty';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    /**
     * 渠道名称读取解码
     */
    public function getNameAttr($value)
    {
        return $value ? htmlspecialchars_decode_improve((string) $value) : $value;
    }

    /**
     * 渠道参数读取解码（框架全局过滤器转义了引号，落库为实体转义，读取时还原 JSON 原文）
     */
    public function getConfigAttr($value)
    {
        return $value ? htmlspecialchars_decode_improve((string) $value) : $value;
    }
}
