<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\WheelActivity;
use app\admin\model\nft\OperLog;

/**
 * 抽奖转盘（对齐 houtai Lottery 标准；与既有「抽签申购」Lottery 相互独立）
 *
 * 次数获取方式（chance_rules JSON，不使用积分）：
 * daily_free={enabled,num}                       每日签到赠送
 * register={enabled,num}                         新人注册赠送
 * hold={enabled,items:[{collection_id,num}]}     持有指定藏品（按持有件数）
 * invite={enabled,num,daily_cap}                 邀请好友（可设每日上限）
 * consume={enabled,items:[{collection_id,num}]}  消耗(销毁)指定藏品
 * 抽奖本身每次消耗 1 次机会（来源 6）
 */
class Wheel extends Base
{
    protected bool $softDelete = true;

    protected array $noNeedPermission = ['*'];

    /**
     * 活动分页（附奖品数、奖池总库存）
     */
    public function index(): void
    {
        $keyword = $this->request->get('keyword/s', '');
        $status  = $this->request->get('status/d', -1);
        $limit   = $this->request->get('limit/d', 10);
        $page    = $this->request->get('page/d', 1);

        $where = [];
        if ($keyword !== '') {
            $where[] = ['title', 'like', '%' . str_replace('%', '\%', $keyword) . '%'];
        }
        if ($status >= 0) {
            $where[] = ['status', '=', $status];
        }

        $model = new WheelActivity();
        $total = $model->where($where)->count();
        $list  = $model->where($where)->order('id', 'desc')->page($page, $limit)->select();

        $ids = array_column($list->toArray(), 'id');
        $map = [];
        if ($ids) {
            $stats = Db::name('nft_wheel_prize')
                ->field('activity_id, count(*) as prize_count, sum(stock) as total_stock')
                ->where('activity_id', 'in', $ids)
                ->group('activity_id')
                ->select()
                ->toArray();
            $map = array_column($stats, null, 'activity_id');
        }
        foreach ($list as $row) {
            $row->prize_count  = (int) ($map[$row->id]['prize_count'] ?? 0);
            $row->total_stock  = (int) ($map[$row->id]['total_stock'] ?? 0);
            $row->chance_rules = $row->chance_rules ? json_decode($row->chance_rules, true) : (object) [];
        }

        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 新增/编辑活动
     */
    public function save(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $id   = $this->request->param('id/d', 0);
        $data = $this->request->only(['title', 'status', 'start_time', 'end_time'], 'post');
        if (!isset($data['title']) || trim((string) $data['title']) === '') {
            $this->error('请填写活动名称');
        }
        $toTs = function ($v): int {
            if ($v === null || $v === '' || $v === 0) {
                return 0;
            }
            return is_numeric($v) ? (int) $v : (int) strtotime((string) $v);
        };
        $data['start_time'] = $toTs($data['start_time'] ?? 0) ?: null;
        $data['end_time']   = $toTs($data['end_time'] ?? 0) ?: null;
        if ($data['start_time'] && $data['end_time'] && $data['end_time'] <= $data['start_time']) {
            $this->error('结束时间必须晚于开始时间');
        }
        $data['status'] = (int) ($data['status'] ?? 0) ? 1 : 0;

        // 次数获取配置（JSON 入库，只允许已知键）
        $rules = $this->request->post('chance_rules/a', []);
        $allow = ['daily_free', 'register', 'hold', 'invite', 'consume'];
        $clean = [];
        foreach ($allow as $key) {
            if (!isset($rules[$key]) || !is_array($rules[$key])) {
                continue;
            }
            $r    = $rules[$key];
            $item = ['enabled' => (int) !empty($r['enabled'])];
            if (in_array($key, ['hold', 'consume'])) {
                $items = [];
                foreach ((array) ($r['items'] ?? []) as $it) {
                    $cid = (int) ($it['collection_id'] ?? 0);
                    $num = (int) ($it['num'] ?? 0);
                    if ($cid > 0 && $num > 0) {
                        $items[] = ['collection_id' => $cid, 'num' => $num];
                    }
                }
                $item['items'] = $items;
            } else {
                $item['num'] = max(0, (int) ($r['num'] ?? 0));
                if ($key === 'invite') {
                    $item['daily_cap'] = max(0, (int) ($r['daily_cap'] ?? 0)); // 0=不限制
                }
            }
            $clean[$key] = $item;
        }
        $data['chance_rules'] = json_encode($clean, JSON_UNESCAPED_UNICODE);

        // 开启校验：奖池非空且概率合计 > 0（奖池在 prizes 端点维护）
        if ($data['status'] === 1) {
            $prizeQuery = Db::name('nft_wheel_prize')->where('activity_id', $id > 0 ? $id : 0);
            if ($prizeQuery->count() <= 0 || (int) $prizeQuery->sum('probability') <= 0) {
                $this->error('开启活动前请先配置奖池并设置奖品概率');
            }
        }

        $model = new WheelActivity();
        if ($id) {
            $row = $model->find($id);
            if (!$row) {
                $this->error('活动不存在');
            }
            $row->save($data);
            OperLog::record('抽奖转盘', '编辑', '活动#' . $id, $data['title']);
        } else {
            $model->save($data);
            OperLog::record('抽奖转盘', '添加', '活动#' . $model->id, $data['title']);
        }
        $this->success();
    }

    /**
     * 删除活动（级联删奖池与次数流水，保留中奖记录）
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        if (!$ids) {
            $this->error('请选择要删除的活动');
        }
        Db::startTrans();
        try {
            $count = (new WheelActivity())->where('id', 'in', $ids)->delete();
            Db::name('nft_wheel_prize')->where('activity_id', 'in', $ids)->delete();
            Db::name('nft_wheel_chance')->where('activity_id', 'in', $ids)->delete();
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error('删除失败：' . $e->getMessage());
        }
        OperLog::record('抽奖转盘', '删除', '活动#' . implode(',', (array) $ids), '共删除 ' . $count . ' 条');
        $this->success();
    }

    /**
     * 奖池：GET 查看 / POST 整体重建（先删后插，保留已发放数防止库存凭空回补）
     */
    public function prizes(): void
    {
        $activityId = $this->request->param('activity_id/d', 0);
        $activity   = (new WheelActivity())->find($activityId);
        if (!$activity) {
            $this->error('活动不存在');
        }

        if ($this->request->isPost()) {
            $prizes = $this->request->post('prizes/a', []);
            // 保留已发放数：按奖品名匹配旧奖池
            $oldSent = [];
            foreach (Db::name('nft_wheel_prize')->where('activity_id', $activityId)->field('name, sent')->select() as $old) {
                if (!isset($oldSent[$old['name']])) {
                    $oldSent[$old['name']] = (int) $old['sent'];
                }
            }
            $sum = 0;
            foreach ($prizes as $p) {
                if (trim((string) ($p['name'] ?? '')) === '') {
                    $this->error('奖品名称不能为空');
                }
                $sum += (int) ($p['probability'] ?? 0);
            }
            if ($sum > 10000) {
                $this->error('概率合计不能超过 10000（万分比），当前 ' . $sum);
            }
            Db::startTrans();
            try {
                Db::name('nft_wheel_prize')->where('activity_id', $activityId)->delete();
                foreach ($prizes as $p) {
                    Db::name('nft_wheel_prize')->insert([
                        'activity_id'   => $activityId,
                        'name'          => (string) $p['name'],
                        'type'          => (int) ($p['type'] ?? 1),
                        'collection_id' => (int) ($p['collection_id'] ?? 0),
                        'num'           => (int) ($p['num'] ?? 0),
                        'probability'   => (int) ($p['probability'] ?? 0),
                        'stock'         => (int) ($p['stock'] ?? 0),
                        'sent'          => $oldSent[$p['name']] ?? 0,
                        'createtime'    => time(),
                        'updatetime'    => time(),
                    ]);
                }
                Db::commit();
            } catch (Throwable $e) {
                Db::rollback();
                $this->error('保存失败：' . $e->getMessage());
            }
            OperLog::record('抽奖转盘', '奖池配置', '活动#' . $activityId, '共 ' . count($prizes) . ' 个奖品');
            $this->success();
        }

        $list = Db::name('nft_wheel_prize')->where('activity_id', $activityId)->order('id', 'asc')->select();
        $this->success('', ['list' => $list]);
    }

    /**
     * 中奖记录分页（附用户昵称、奖品名）
     */
    public function records(): void
    {
        $activityId = $this->request->get('activity_id/d', 0);
        $limit      = $this->request->get('limit/d', 10);
        $page       = $this->request->get('page/d', 1);

        $where = [];
        if ($activityId > 0) {
            $where[] = ['activity_id', '=', $activityId];
        }

        $total = Db::name('nft_wheel_record')->where($where)->count();
        $list  = Db::name('nft_wheel_record')->where($where)->order('id', 'desc')->page($page, $limit)->select()->toArray();

        $userIds  = array_values(array_unique(array_column($list, 'user_id')));
        $prizeIds = array_values(array_unique(array_column($list, 'prize_id')));
        $users    = $userIds ? Db::name('user')->where('id', 'in', $userIds)->column('nickname', 'id') : [];
        $prizes   = $prizeIds ? Db::name('nft_wheel_prize')->where('id', 'in', $prizeIds)->column('name', 'id') : [];
        foreach ($list as &$row) {
            $row['nickname']   = $users[$row['user_id']] ?? ('用户#' . $row['user_id']);
            $row['prize_name'] = $prizes[$row['prize_id']] ?? '-';
        }
        unset($row);

        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 抽奖次数流水分页（source: 1签到 2注册 3持有 4邀请 5消耗藏品 6抽奖消耗 7后台发放）
     */
    public function chances(): void
    {
        $limit      = $this->request->get('limit/d', 10);
        $page       = $this->request->get('page/d', 1);
        $activityId = $this->request->get('activity_id/d', 0);
        $source     = $this->request->get('source/d', -1);

        $where = [];
        if ($activityId > 0) {
            $where[] = ['activity_id', '=', $activityId];
        }
        if ($source >= 0) {
            $where[] = ['source', '=', $source];
        }

        $total = Db::name('nft_wheel_chance')->where($where)->count();
        $list  = Db::name('nft_wheel_chance')->where($where)->order('id', 'desc')->page($page, $limit)->select()->toArray();

        $userIds = array_values(array_unique(array_column($list, 'user_id')));
        $users   = $userIds ? Db::name('user')->where('id', 'in', $userIds)->column('nickname', 'id') : [];
        foreach ($list as &$row) {
            $row['nickname'] = $users[$row['user_id']] ?? ('用户#' . $row['user_id']);
        }
        unset($row);

        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 后台手动补发次数（客服补偿/活动补偿）
     */
    public function grant(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $userId     = $this->request->post('user_id/d', 0);
        $activityId = $this->request->post('activity_id/d', 0);
        $num        = $this->request->post('num/d', 0);
        $remark     = $this->request->post('remark/s', '');
        if ($userId <= 0) {
            $this->error('请填写用户ID');
        }
        if ($num <= 0) {
            $this->error('补发次数必须大于 0');
        }
        $user = Db::name('user')->where('id', $userId)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        if ($activityId > 0 && !(new WheelActivity())->where('id', $activityId)->find()) {
            $this->error('活动不存在');
        }

        Db::name('nft_wheel_chance')->insert([
            'user_id'     => $userId,
            'activity_id' => $activityId,
            'num'         => $num,
            'source'      => 7,
            'ref'         => $remark ?: '后台手动补发',
            'createtime'  => time(),
        ]);
        OperLog::record('抽奖转盘', '补发次数', '用户#' . $userId, $num . ' 次' . ($activityId ? ' / 活动#' . $activityId : ''));
        $this->success('已补发 ' . $num . ' 次抽奖机会');
    }

    /**
     * 试抽（管理端闭环验证：等价 C 端抽一次，扣 1 次机会、按概率出奖、扣库存、发奖、写记录）
     */
    public function draw(): void
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $userId     = $this->request->post('user_id/d', 0);
        $activityId = $this->request->post('activity_id/d', 0);
        $user = Db::name('user')->where('id', $userId)->find();
        if (!$user) {
            $this->error('用户不存在');
        }
        $activity = (new WheelActivity())->find($activityId);
        if (!$activity) {
            $this->error('活动不存在');
        }
        if ((int) $activity->status !== 1) {
            $this->error('活动未开启');
        }
        if ($activity->start_time && time() < (int) $activity->start_time) {
            $this->error('活动尚未开始');
        }
        if ($activity->end_time && time() > (int) $activity->end_time) {
            $this->error('活动已结束');
        }

        // 剩余次数 = 场次次数 + 通用次数
        $balance = (int) Db::name('nft_wheel_chance')
            ->where('user_id', $userId)
            ->where('activity_id', 'in', [$activityId, 0])
            ->sum('num');
        if ($balance < 1) {
            $this->error('抽奖次数不足');
        }

        // 扣次数：优先扣场次专用次数，再扣通用次数
        $this->deductChance($userId, $activityId, 1);

        // 按概率（万分比）选奖品
        $prizes = Db::name('nft_wheel_prize')->where('activity_id', $activityId)->select()->toArray();
        $sum    = array_sum(array_column($prizes, 'probability'));
        $prize  = null;
        if ($sum > 0) {
            $roll = random_int(1, $sum);
            $acc  = 0;
            foreach ($prizes as $p) {
                $acc += (int) $p['probability'];
                if ($roll <= $acc) {
                    $prize = $p;
                    break;
                }
            }
        }
        if (!$prize) {
            $this->error('奖池配置异常：未命中任何奖品');
        }

        // 谢谢参与：无库存限制；实物奖品：库存原子扣减
        if ((int) $prize['type'] !== 3) {
            $affected = Db::name('nft_wheel_prize')
                ->where('id', $prize['id'])
                ->where('stock', '>', 0)
                ->dec('stock', 1)
                ->update();
            if (!$affected) {
                // 奖品库存不足：回补次数后报错
                Db::name('nft_wheel_chance')->insert([
                    'user_id'     => $userId,
                    'activity_id' => $activityId,
                    'num'         => 1,
                    'source'      => 7,
                    'ref'         => '奖品「' . $prize['name'] . '」库存不足退还次数',
                    'createtime'  => time(),
                ]);
                $this->error('奖品「' . $prize['name'] . '」库存不足，已退还本次抽奖次数');
            }
            Db::name('nft_wheel_prize')->where('id', $prize['id'])->inc('sent', 1)->update();
        }

        // 发奖
        $snapshot = '谢谢参与';
        if ((int) $prize['type'] === 1) {
            $snapshot = $this->grantReward($userId, 2, 1, (int) $prize['collection_id'], 0, 7, '转盘中奖：' . $prize['name']);
        } elseif ((int) $prize['type'] === 2) {
            $snapshot = $this->grantReward($userId, 1, (int) $prize['num'], 0, 0, 7, '转盘中奖：' . $prize['name']);
        }

        Db::name('nft_wheel_record')->insert([
            'activity_id' => $activityId,
            'user_id'     => $userId,
            'prize_id'    => (int) $prize['id'],
            'createtime'  => time(),
        ]);
        OperLog::record('抽奖转盘', '试抽', '用户#' . $userId . ' / 活动#' . $activityId, '中奖：' . $prize['name'] . '（' . $snapshot . '）');
        $this->success('抽中「' . $prize['name'] . '」：' . $snapshot, ['prize_name' => $prize['name'], 'snapshot' => $snapshot]);
    }

    /**
     * 扣抽奖次数：优先扣场次专用，再扣通用
     */
    protected function deductChance(int $userId, int $activityId, int $need): void
    {
        foreach ([$activityId, 0] as $target) {
            if ($need <= 0) {
                break;
            }
            $row = Db::name('nft_wheel_chance')
                ->where('user_id', $userId)
                ->where('activity_id', $target)
                ->where('num', '>', 0)
                ->order('id', 'asc')
                ->find();
            if (!$row) {
                continue;
            }
            $use = min($need, (int) $row['num']);
            Db::name('nft_wheel_chance')->insert([
                'user_id'     => $userId,
                'activity_id' => $target,
                'num'         => -$use,
                'source'      => 6,
                'ref'         => '抽奖消耗',
                'createtime'  => time(),
            ]);
            $need -= $use;
        }
    }
}
