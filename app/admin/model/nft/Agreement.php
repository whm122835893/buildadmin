<?php

namespace app\admin\model\nft;

use think\Model;

/**
 * 协议版本模型
 * 数据表：nft_agreement（用户服务协议/隐私政策等，按版本管理）
 */
class Agreement extends Model
{
    protected $name = 'nft_agreement';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    /**
     * 协议名称/版本号读取解码
     */
    public function getNameAttr($value)
    {
        return $value ? htmlspecialchars_decode_improve((string) $value) : $value;
    }

    public function getVersionAttr($value)
    {
        return $value ? htmlspecialchars_decode_improve((string) $value) : $value;
    }

    /**
     * 协议内容读取解码（框架全局过滤器会转义特殊字符，读取时还原原文）
     */
    public function getContentAttr($value)
    {
        return $value ? htmlspecialchars_decode_improve((string) $value) : $value;
    }
}
