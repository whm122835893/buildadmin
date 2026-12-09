<?php

namespace app\admin\controller\nft;

use think\facade\Db;
use app\common\controller\Backend;

/**
 * 邀请排行榜
 */
class InviteRanking extends Base
{
    protected string|array $quickSearchField = 'l.user_id';

    /**
     * 按邀请人聚合统计邀请人数与获得积分
     */
    public function index(): void
    {
        $limit = $this->request->get('limit/d', 10);
        $page  = $this->request->get('page/d', 1);
        $quickSearch = $this->request->get('quickSearch/s', '');

        $query = Db::name('nft_invite_log')
            ->alias('l')
            ->join('user u', 'u.id = l.user_id', 'LEFT')
            ->field('l.user_id AS id, u.nickname, u.mobile, u.avatar, COUNT(*) AS invite_count, IFNULL(SUM(l.score), 0) AS total_score')
            ->where('l.status', 'normal');

        if ($quickSearch) {
            $query->where('l.user_id', $quickSearch);
        }

        $res = $query->group('l.user_id')
            ->order('invite_count', 'desc')
            ->order('total_score', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);

        $this->success('', [
            'list'   => $res->items(),
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
    }
}
