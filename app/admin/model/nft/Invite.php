<?php

namespace app\admin\model\nft;

use app\admin\model\User;
use think\model\relation\BelongsTo;
use think\Model;

/**
 * Invite 模型
 * 数据表：nft_invite_log
 */
class Invite extends Model
{
    protected $name = 'nft_invite_log';

    protected $autoWriteTimestamp = 'int';

    protected $createTime = 'createtime';

    protected $updateTime = 'updatetime';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function invitee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invitee_id');
    }
}
