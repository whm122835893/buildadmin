<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Lottery as LotteryModel;
use app\admin\model\nft\LotteryCode;
use app\admin\model\nft\Order as OrderModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 抽签申购
 */
class Lottery extends Base
{
    /**
     * @var object
     * @phpstan-var LotteryModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'title';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['collection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new LotteryModel();
    }

    /**
     * 添加/编辑：时间字段 datetime→时间戳归一化（防 int 字段截断；合并覆写避免整体替换丢字段）
     */
    public function add(): void
    {
        if ($this->request->isPost()) {
            $this->normalizeTimes();
        }
        parent::add();
    }

    public function edit(): void
    {
        if ($this->request->isPost()) {
            $this->normalizeTimes();
        }
        parent::edit();
    }

    private function normalizeTimes(): void
    {
        $post = $this->request->post();
        $changed = false;
        foreach (['start_time', 'end_time', 'open_time', 'buy_deadline'] as $field) {
            $v = $post[$field] ?? null;
            if ($v !== null && $v !== '' && !is_numeric((string) $v)) {
                $ts = strtotime((string) $v);
                if ($ts) {
                    $post[$field] = $ts;
                    $changed = true;
                }
            }
        }
        if ($changed) {
            $this->withPostRaw($post);
        }
    }

    /**
     * 删除校验：存在待开奖申购记录的活动禁止删除，防止申购记录悬空无法开奖
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的活动');
        }
        $titles = $this->model->where('id', 'in', $ids)
            ->where('id', 'in', Db::name('nft_lottery_log')->where('status', 'pending')->column('lottery_id'))
            ->column('title');
        if ($titles) {
            $this->error('活动「' . implode('、', $titles) . '」存在待开奖的申购记录，请先开奖或清理申购记录后再删除');
        }
        parent::del();
    }

    /**
     * 开奖
     */
    public function draw(): void
    {
        $ids = $this->request->post('ids/a', []);
        if (!$ids) {
            $this->error('请选择要开奖的活动');
        }
        $rows = $this->model->where('id', 'in', $ids)->select();
        // 校验放到事务外
        foreach ($rows as $row) {
            if (in_array($row->status, ['drawing', 'finished'])) {
                $this->error('活动「' . $row->title . '」已开奖，请勿重复操作');
            }
            if ((int)$row->win_number <= 0) {
                $this->error('活动「' . $row->title . '」请先设置中签份数');
            }
            $has = Db::name('nft_lottery_log')->where('lottery_id', $row->id)->where('status', 'pending')->count();
            if (!$has) {
                $this->error('活动「' . $row->title . '」暂无待开奖的申购记录');
            }
            $collection = Db::name('nft_collection')->where('id', $row->collection_id)->find();
            if (!$collection) {
                $this->error('活动「' . $row->title . '」：藏品不存在');
            }
            if ((float)$collection['price'] <= 0) {
                $this->error('活动「' . $row->title . '」：藏品售价为 0，无法生成中签订单');
            }
            $perLimit = max(1, (int)($row->per_limit ?: 1));
            $stock = (int)$collection['stock'];
            if ($stock < (int)$row->win_number * $perLimit) {
                $this->error('活动「' . $row->title . '」：库存 ' . $stock . ' 件不足中签份数 ' . $row->win_number . 'x' . $perLimit);
            }
        }
        $total   = 0;
        $applied = 0;
        foreach ($rows as $row) {
            $applied += Db::name('nft_lottery_log')->where('lottery_id', $row->id)->where('status', 'pending')->count();
        }
        Db::startTrans();
        try {
            foreach ($rows as $row) {
                // 报名自动发码（一人一码，幂等）+ 按码开奖（存在码池时优先按码）
                $this->issueApplyCodes($row);
                $codeIds = Db::name('nft_lottery_code')->where('lottery_id', $row->id)
                    ->where('status', 0)->column('id');
                $perLimit = max(1, (int)($row->per_limit ?: 1));
                $deadline = (int)($row->buy_deadline ?: 0);
                $winUserIds = [];
                if ($codeIds) {
                    shuffle($codeIds);
                    $winCodeIds = array_slice($codeIds, 0, min((int)$row->win_number, count($codeIds)));
                    Db::name('nft_lottery_code')->where('id', 'in', $winCodeIds)
                        ->update(['status' => 1, 'updatetime' => time()]);
                    $codeUsers = Db::name('nft_lottery_code')->where('id', 'in', $winCodeIds)
                        ->column('user_id', 'id');
                    $winUserIds = array_values(array_unique(array_filter($codeUsers)));
                    // 对应申购记录同步中签（一人一签）
                    foreach ($winUserIds as $uid) {
                        Db::name('nft_lottery_log')->where('lottery_id', $row->id)
                            ->where('user_id', $uid)->where('status', 'pending')
                            ->limit(1)->update(['is_win' => 1, 'status' => 'win', 'updatetime' => time()]);
                    }
                    // 未中签的申购记录标记未中签
                    Db::name('nft_lottery_log')->where('lottery_id', $row->id)
                        ->where('status', 'pending')->whereNotIn('user_id', $winUserIds ?: [0])
                        ->update(['is_win' => 0, 'status' => 'missed', 'updatetime' => time()]);
                } else {
                    $logIds = Db::name('nft_lottery_log')
                        ->where('lottery_id', $row->id)
                        ->where('status', 'pending')
                        ->column('id');
                    shuffle($logIds);
                    $winIds = array_slice($logIds, 0, min((int)$row->win_number, count($logIds)));
                    foreach ($logIds as $lid) {
                        $win = in_array($lid, $winIds);
                        Db::name('nft_lottery_log')->where('id', $lid)->update([
                            'is_win'     => $win ? 1 : 0,
                            'status'     => $win ? 'win' : 'missed',
                            'updatetime' => time(),
                        ]);
                    }
                    $logs = Db::name('nft_lottery_log')->where('id', 'in', $winIds ?: [0])->column('user_id', 'id');
                    $winUserIds = array_values(array_filter($logs));
                }
                // 中签者生成待支付订单（onBeforeInsert 自动生成单号并扣减库存）
                if ($winUserIds) {
                    $collection = Db::name('nft_collection')->where('id', $row->collection_id)->find();
                    foreach ($winUserIds as $uid) {
                        OrderModel::create([
                            'user_id'       => $uid,
                            'collection_id' => $row->collection_id,
                            'series_id'     => $collection['series_id'],
                            'quantity'      => $perLimit,
                            'price'         => $collection['price'],
                            'total_price'   => round((float)$collection['price'] * $perLimit, 2),
                            'pay_price'     => round((float)$collection['price'] * $perLimit, 2),
                            'pay_type'      => 'balance',
                            'pay_status'    => 'unpaid',
                            'status'        => 'pending',
                            'remark'        => '抽签中签订单，活动：' . $row->title
                                . '；每人限购 ' . $perLimit . ' 份'
                                . ($deadline ? '；购买截止 ' . date('Y-m-d H:i', $deadline) : ''),
                        ]);
                    }
                }
                // 开奖为一次性动作，直接进入终态
                $row->save(['status' => 'finished', 'open_time' => time()]);
                $total += count($winUserIds);
            }
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('开奖失败：' . $e->getMessage());
        }
        OperLog::record('抽签管理', '开奖', '活动#' . implode(',', $ids), '共中签 ' . $total . ' 名');
        $this->success('开奖成功：报名 ' . $applied . ' 人，中签 ' . $total . ' 名（报名不足全中），已生成待支付订单');
    }

    /**
     * 报名自动发码（一人一码，source=1，幂等：已有码的用户跳过）
     */
    private function issueApplyCodes(object $row): int
    {
        $pending = Db::name('nft_lottery_log')->where('lottery_id', $row->id)
            ->where('status', 'pending')->column('user_id');
        if (!$pending) {
            return 0;
        }
        $existing = Db::name('nft_lottery_code')->where('lottery_id', $row->id)
            ->where('source', 1)->where('user_id', 'in', $pending)
            ->column('user_id');
        $toIssue = array_values(array_diff(array_unique($pending), $existing));
        $count = 0;
        foreach ($toIssue as $uid) {
            Db::name('nft_lottery_code')->insert([
                'lottery_id' => $row->id,
                'user_id'    => $uid,
                'source'     => 1,
                'code'       => LotteryCode::makeCode((int) $row->id),
                'status'     => 0,
                'remark'     => '报名自动发码',
                'createtime' => time(),
                'updatetime' => time(),
            ]);
            $count++;
        }
        return $count;
    }

    /**
     * 抽签码分页
     */
    public function codes(): void
    {
        $lotteryId = $this->request->get('lottery_id/d', 0);
        $source    = $this->request->get('source/d', 0);
        $status    = $this->request->get('status/d', -1);
        $keyword   = $this->request->get('keyword/s', '');
        $limit     = $this->request->get('limit/d', 10);
        $page      = $this->request->get('page/d', 1);

        $apply = function ($query) use ($lotteryId, $source, $status, $keyword) {
            if ($lotteryId > 0) {
                $query->where('lc.lottery_id', $lotteryId);
            }
            if ($source > 0) {
                $query->where('lc.source', $source);
            }
            if ($status >= 0) {
                $query->where('lc.status', $status);
            }
            if ($keyword !== '') {
                $query->where('lc.code', $keyword);
            }
        };

        $listQuery = Db::name('nft_lottery_code')->alias('lc')
            ->join('user u', 'u.id = lc.user_id')
            ->join('nft_lottery l', 'l.id = lc.lottery_id');
        $apply($listQuery);
        $total = (clone $listQuery)->count();
        $list = $listQuery
            ->field(['lc.*', 'u.nickname AS user_name', 'l.title AS lottery_title'])
            ->order('lc.id', 'desc')
            ->page($page, $limit)
            ->select()
            ->toArray();
        foreach ($list as &$row) {
            $row['source_text'] = LotteryCode::SOURCE_MAP[$row['source']] ?? '未知';
            $row['status_text'] = LotteryCode::STATUS_MAP[$row['status']] ?? '未知';
        }
        unset($row);

        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 后台手动发码（source=3）
     */
    public function grantcodes(): void
    {
        $lotteryId = $this->request->param('lottery_id/d', 0);
        $userIds   = $this->request->param('user_ids/a', []);
        $num       = max(1, $this->request->param('num/d', 1));
        $remark    = $this->request->param('remark/s', '');

        $lottery = $this->model->find($lotteryId);
        if (!$lottery) {
            $this->error('抽签活动不存在');
        }
        if (!$userIds) {
            $this->error('请选择发码用户');
        }
        if ($lottery->status === 'finished') {
            $this->error('活动已开奖，不可发码');
        }
        $users = Db::name('user')->where('id', 'in', $userIds)->count();
        if ($users < count(array_unique($userIds))) {
            $this->error('部分用户不存在');
        }
        $count = 0;
        foreach (array_unique($userIds) as $uid) {
            for ($i = 0; $i < $num; $i++) {
                Db::name('nft_lottery_code')->insert([
                    'lottery_id' => $lotteryId,
                    'user_id'    => $uid,
                    'source'     => 3,
                    'code'       => LotteryCode::makeCode($lotteryId),
                    'status'     => 0,
                    'remark'     => $remark ?: '后台手动发放',
                    'createtime' => time(),
                    'updatetime' => time(),
                ]);
                $count++;
            }
        }
        OperLog::record('抽签管理', '手动发码', '活动#' . $lotteryId, count(array_unique($userIds)) . ' 人共 ' . $count . ' 码');
        $this->success('发码成功', ['count' => $count]);
    }

    /**
     * 邀请得码（source=2）：按邀请关系批量发码，每邀请 N 人得 1 码，上限 cap
     */
    public function invitecodes(): void
    {
        $lotteryId = $this->request->param('lottery_id/d', 0);
        $per       = max(1, $this->request->param('invite_per/d', 3));
        $cap       = max(0, $this->request->param('invite_cap/d', 5));
        $onlyNew   = $this->request->param('only_new/d', 1);

        $lottery = $this->model->find($lotteryId);
        if (!$lottery) {
            $this->error('抽签活动不存在');
        }
        if ($lottery->status === 'finished') {
            $this->error('活动已开奖，不可发码');
        }
        // 邀请关系：inviter_id 分组统计（仅统计有效用户）
        $groupQuery = Db::name('user')->alias('u')
            ->where('u.inviter_id', '>', 0)
            ->where('u.status', 'enable')
            ->field(['u.inviter_id', 'u.id AS invited_id', 'u.create_time'])
            ->select()->toArray();
        $pairs = $groupQuery;
        if (!$pairs) {
            $this->error('暂无有效邀请关系');
        }
        // 按邀请人分组：only_new=1 时仅计入活动创建后注册的新用户
        $lotteryTime = (int) $lottery->createtime;
        $groupBy = [];
        foreach ($pairs as $p) {
            if ($onlyNew && (int) $p['create_time'] < $lotteryTime) {
                continue;
            }
            $groupBy[(int) $p['inviter_id']][] = (int) $p['invited_id'];
        }
        if (!$groupBy) {
            $this->error('仅计入活动后新注册用户时，暂无有效邀请');
        }
        $count = 0;
        $issuers = 0;
        foreach ($groupBy as $inviterId => $invitedIds) {
            $earn = intdiv(count($invitedIds), $per);
            if ($earn <= 0) {
                continue;
            }
            if ($cap > 0) {
                $earn = min($earn, $cap);
            }
            // 已有邀请码数（上限累计去重）
            $issued = Db::name('nft_lottery_code')->where('lottery_id', $lotteryId)
                ->where('source', 2)->where('user_id', $inviterId)->count();
            $remain = $cap > 0 ? max(0, $cap - $issued) : $earn;
            $earn = min($earn, $remain);
            for ($i = 0; $i < $earn; $i++) {
                $invitedId = $invitedIds[$i] ?? 0;
                Db::name('nft_lottery_code')->insert([
                    'lottery_id'          => $lotteryId,
                    'user_id'             => $inviterId,
                    'source'              => 2,
                    'invite_from_user_id' => $invitedId,
                    'code'                => LotteryCode::makeCode($lotteryId),
                    'status'              => 0,
                    'remark'              => '邀请得码（每邀请' . $per . '人得1码）',
                    'createtime'          => time(),
                    'updatetime'          => time(),
                ]);
                $count++;
            }
            if ($earn > 0) {
                $issuers++;
            }
        }
        if ($count === 0) {
            $this->error('按当前邀请关系与上限规则，无可发码数');
        }
        OperLog::record('抽签管理', '邀请得码', '活动#' . $lotteryId, $issuers . ' 人共 ' . $count . ' 码');
        $this->success('邀请发码成功', ['issuers' => $issuers, 'count' => $count]);
    }

    /**
     * 作废抽签码（仅有效码可作废）
     */
    public function revokecode(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要作废的抽签码');
        }
        $count = Db::name('nft_lottery_code')->where('id', 'in', $ids)
            ->where('status', 0)->update(['status' => 2, 'updatetime' => time()]);
        OperLog::record('抽签管理', '作废抽签码', '码#' . implode(',', $ids), '共作废 ' . $count . ' 个');
        $this->success('已作废 ' . $count . ' 个抽签码');
    }
}
