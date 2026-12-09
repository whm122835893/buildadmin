<?php

namespace app\admin\model\nft;

use think\facade\Db;
use think\Model;

/**
 * 名单管理（人群快照，生成即冻结，对齐 houtai ROS_TYPES 5 种圈人条件）
 */
class Roster extends Model
{
    protected $name = 'nft_roster';

    protected $autoWriteTimestamp = 'int';

    public const COND_TYPES = [
        1 => '按签到',
        2 => '持仓指定藏品',
        3 => '注册用户',
        4 => '邀请好友',
        5 => '手动导入',
        6 => '按手机号尾号',
    ];

    /**
     * 圈人计算：返回 ['ids' => int[], 'desc' => string]（同一用户去重）
     * 参数口径对齐 houtai rosterCompute
     */
    public static function circle(int $condType, array $p): array
    {
        $desc = '';
        $ids  = [];

        if ($condType === 1) {
            // 按签到：统计区间（截止必填，开始留空=不限起点）+ 天数口径（累计/连续 × ≥/=/≤）
            $end   = strtotime((string)($p['end'] ?? ''));
            if (!$end) {
                throw new \RuntimeException('按签到圈人必须填写统计截止时间');
            }
            $start = strtotime((string)($p['start'] ?? '')) ?: 0;
            $daytype = ($p['daytype'] ?? 'cum') === 'con' ? 'con' : 'cum';
            $dcmp    = in_array($p['dcmp'] ?? 'ge', ['ge', 'eq', 'le']) ? $p['dcmp'] : 'ge';
            $days    = max(0, (int)($p['days'] ?? 0));

            $field = $daytype === 'con'
                ? 'MAX(days)'   // 连续签到：取区间内最近一条记录的连续天数（即截止时点往前的不间断天数）
                : 'COUNT(DISTINCT DATE(FROM_UNIXTIME(createtime)))'; // 累计：签到日期去重
            $rows = Db::name('nft_sign_log')
                ->where('createtime', '>=', $start)
                ->where('createtime', '<=', $end)
                ->field('user_id, ' . $field . ' AS d')
                ->group('user_id')
                ->select()->toArray();

            $ok = function (int $n) use ($dcmp, $days): bool {
                if ($days <= 0) {
                    return true;
                }
                return $dcmp === 'eq' ? $n === $days : ($dcmp === 'le' ? $n <= $days : $n >= $days);
            };
            foreach ($rows as $r) {
                if ($ok((int)$r['d'])) {
                    $ids[] = (int)$r['user_id'];
                }
            }
            $cmpTxt = $dcmp === 'eq' ? '恰好' : ($dcmp === 'le' ? '不超过' : '不少于');
            $modeTxt = $daytype === 'con' ? '连续' : '累计';
            $desc = ($start ? date('Y-m-d H:i', $start) . ' ~ ' : '截至 ') . date('Y-m-d H:i', $end)
                . ' 内' . $modeTxt . '签到' . ($days ? "（{$cmpTxt} {$days} 天）" : '（不限天数）');
        } elseif ($condType === 2) {
            // 持仓指定藏品：藏品 + 快照区间（截止留空=当前持仓）+ 持有数量比较
            $colId = (int)($p['collection_id'] ?? 0);
            if (!$colId) {
                throw new \RuntimeException('持仓圈人必须选择指定藏品');
            }
            $cutEnd   = strtotime((string)($p['cut_end'] ?? '')) ?: time();
            $cutStart = strtotime((string)($p['cut_start'] ?? '')) ?: 0;
            $cmp      = in_array($p['cmp'] ?? 'ge', ['ge', 'eq', 'le']) ? $p['cmp'] : 'ge';
            $hcount   = max(1, (int)($p['hcount'] ?? 1));

            $rows = Db::name('nft_user_collection')
                ->where('collection_id', $colId)
                ->where('status', 'normal')
                ->where('createtime', '>=', $cutStart)
                ->where('createtime', '<=', $cutEnd)
                ->field('user_id, COUNT(*) AS c')
                ->group('user_id')
                ->select()->toArray();
            $ok = function (int $n) use ($cmp, $hcount): bool {
                return $cmp === 'eq' ? $n === $hcount : ($cmp === 'le' ? $n <= $hcount : $n >= $hcount);
            };
            foreach ($rows as $r) {
                if ($ok((int)$r['c'])) {
                    $ids[] = (int)$r['user_id'];
                }
            }
            $colName = Db::name('nft_collection')->where('id', $colId)->value('name') ?: ('藏品#' . $colId);
            $cmpTxt  = $cmp === 'eq' ? '恰好' : ($cmp === 'le' ? '不超过' : '不少于');
            $desc = ($cutStart ? date('Y-m-d H:i', $cutStart) . ' ~ ' : '截至 ') . date('Y-m-d H:i', $cutEnd)
                . " 持有「{$colName}」{$cmpTxt} {$hcount} 份";
        } elseif ($condType === 3) {
            // 注册用户：注册时间区间（两端留空=全部注册用户）
            $regStart = strtotime((string)($p['reg_start'] ?? '')) ?: 0;
            $regEnd   = strtotime((string)($p['reg_end'] ?? '')) ?: 0;
            $query = Db::name('user')->where('status', 'enable');
            if ($regStart) {
                $query->where('create_time', '>=', $regStart);
            }
            if ($regEnd) {
                $query->where('create_time', '<', $regEnd);
            }
            $ids = array_map('intval', $query->column('id'));
            $desc = !$regStart && !$regEnd ? '全部注册用户'
                : (!$regStart ? '注册早于 ' . date('Y-m-d H:i', $regEnd)
                : (!$regEnd ? '注册晚于 ' . date('Y-m-d H:i', $regStart)
                : '注册于 ' . date('Y-m-d H:i', $regStart) . ' ~ ' . date('Y-m-d H:i', $regEnd)));
        } elseif ($condType === 4) {
            // 邀请好友：邀请数门槛（填 1 = 所有邀请过好友的用户）+ 统计区间
            $th    = max(1, (int)($p['invite_num'] ?? 1));
            $start = strtotime((string)($p['inv_start'] ?? '')) ?: 0;
            $end   = strtotime((string)($p['inv_end'] ?? '')) ?: 0;
            $query = Db::name('nft_invite_log')->where('status', 'normal');
            if ($start) {
                $query->where('createtime', '>=', $start);
            }
            if ($end) {
                $query->where('createtime', '<=', $end);
            }
            $rows = $query->field('user_id, COUNT(*) AS c')->group('user_id')->select()->toArray();
            $rows = array_values(array_filter($rows, fn($r) => (int) $r['c'] >= $th));
            $ids = array_map(fn($r) => (int)$r['user_id'], $rows);
            $desc = "邀请 ≥ {$th} 人" . ($end ? ($start ? '（' . date('Y-m-d H:i', $start) . ' ~ ' . date('Y-m-d H:i', $end) . ' 内）' : '（截至 ' . date('Y-m-d H:i', $end) . '）') : '');
        } elseif ($condType === 5) {
            // 手动导入：用户 ID / 手机号（同一人多行只计一次，未匹配到的行忽略）
            $lines = preg_split('/[\s,，;；]+/u', (string)($p['list'] ?? ''));
            $lines = array_values(array_unique(array_filter(array_map('trim', $lines))));
            if (!$lines) {
                throw new \RuntimeException('请粘贴用户 ID 或手机号');
            }
            $ids = array_map('intval', Db::name('user')->where('id', 'in', $lines)->where('status', 'enable')->column('id'));
            $mobileLeft = array_diff($lines, array_map('strval', $ids));
            if ($mobileLeft) {
                $mobileIds = array_map('intval', Db::name('user')->where('mobile', 'in', $mobileLeft)->where('status', 'enable')->column('id'));
                $ids = array_merge($ids, $mobileIds);
            }
            $ids = array_values(array_unique($ids));
            $desc = '手动导入 ' . count($lines) . ' 行，命中 ' . count($ids) . ' 人';
        } elseif ($condType === 6) {
            // 按手机号尾号：末 1 位 / 末 2 位可选，尾号值支持多个（逗号/换行/空格分隔）
            $digits = (int) ($p['mdigits'] ?? 1) === 2 ? 2 : 1;
            $tails  = array_values(array_unique(array_filter(
                array_map('trim', preg_split('/[\n,，\s]+/', (string) ($p['mtails'] ?? '')) ?: []),
                fn ($t) => ctype_digit($t) && strlen($t) === $digits
            )));
            if (!$tails) {
                throw new \RuntimeException('请填写与位数一致的手机尾号（纯数字）');
            }
            // ctype_digit 已保证尾号值安全，可直接拼入 IN
            $in  = implode(',', $tails);
            $ids = array_map('intval', Db::name('user')
                ->where('status', 'enable')
                ->whereRaw("mobile <> '' AND RIGHT(mobile, {$digits}) IN ({$in})")
                ->column('id'));
            $desc = '手机号末 ' . $digits . ' 位 = ' . implode(' / ', $tails);
        } else {
            throw new \RuntimeException('无效的圈人条件类型');
        }

        $ids = array_values(array_unique($ids));
        return ['ids' => $ids, 'desc' => $desc];
    }
}
