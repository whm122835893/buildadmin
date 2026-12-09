<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\nft\Whitelist as WhitelistModel;
use app\admin\model\nft\OperLog;
use app\common\controller\Backend;

/**
 * 优先购白名单
 */
class Whitelist extends Base
{
    /**
     * @var object
     * @phpstan-var WhitelistModel
     */
    protected bool $softDelete = true;

    protected object $model;

    protected string|array $preExcludeFields = ['createtime', 'updatetime'];

    protected string|array $quickSearchField = 'remark';

    protected string|array $defaultSortField = 'id,desc';

    protected array $withJoinTable = ['user', 'collection'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new WhitelistModel();
    }

    /**
     * 批量导入（手动粘贴 / 从名单快照导入）
     * POST: collection_id, max_qty, expires(Y-m-d 或空), mode(manual|roster), content(文本) / roster_id
     * 同一用户+藏品已存在的自动跳过
     */
    public function import(): void
    {
        $colId  = $this->request->post('collection_id/d', 0);
        $maxQty = max(1, $this->request->post('max_qty/d', 1));
        $mode   = $this->request->post('mode/s', 'manual');
        $content = trim((string) $this->request->post('content/s', ''));
        $rosterId = $this->request->post('roster_id/d', 0);
        $expires = trim((string) $this->request->post('expires/s', ''));
        $expiresTs = $expires ? (strtotime($expires) ?: 0) : 0;

        if (!$colId) {
            $this->error('请选择目标藏品');
        }
        if (!Db::name('nft_collection')->where('id', $colId)->find()) {
            $this->error('藏品不存在');
        }

        if ($mode === 'roster') {
            if (!$rosterId) {
                $this->error('请选择要导入的名单');
            }
            $roster = Db::name('nft_roster')->where('id', $rosterId)->find();
            if (!$roster) {
                $this->error('名单不存在');
            }
            $lines  = array_filter(explode(',', (string) $roster['user_ids']));
            $rosterName = $roster['name'];
        } else {
            $lines = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,，;；]+/u', $content)))));
            if (!$lines) {
                $this->error('请粘贴用户 ID / 手机号列表');
            }
            $rosterName = '';
        }
        if (count($lines) > 2000) {
            $this->error('单次导入上限 2000 行');
        }

        // 解析用户 ID / 手机号（混排，去重）
        $ids  = array_map('intval', Db::name('user')->whereIn('id', $lines)->where('status', 'enable')->column('id'));
        $rest = array_diff($lines, array_map('strval', $ids));
        if ($rest) {
            $ids = array_merge($ids, array_map('intval', Db::name('user')->whereIn('mobile', $rest)->where('status', 'enable')->column('id')));
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            $this->error('未匹配到任何有效用户');
        }

        $exist = Db::name('nft_whitelist')->where('collection_id', $colId)->whereIn('user_id', $ids)->column('user_id');
        $insert = [];
        foreach ($ids as $uid) {
            if (in_array($uid, $exist)) {
                continue;
            }
            $insert[] = [
                'user_id'       => $uid,
                'collection_id' => $colId,
                'max_qty'       => $maxQty,
                'expires'       => $expiresTs,
                'status'        => 'normal',
                'remark'        => $mode === 'roster' ? '从名单导入：' . $rosterName : '批量导入',
                'createtime'    => time(),
                'updatetime'    => time(),
            ];
        }
        $imported = 0;
        if ($insert) {
            Db::startTrans();
            try {
                foreach (array_chunk($insert, 500) as $chunk) {
                    Db::name('nft_whitelist')->insertAll($chunk);
                    $imported += count($chunk);
                }
                Db::commit();
            } catch (Throwable $e) {
                Db::rollback();
                $this->error('导入失败：' . $e->getMessage());
            }
        }
        OperLog::record('优先购白名单', '批量导入', '藏品#' . $colId,
            ($mode === 'roster' ? '从名单「' . $rosterName . '」导入' : '手动导入') . '：匹配 ' . count($ids) . ' 人，导入 ' . $imported . ' 条，跳过已存在 ' . count($exist) . ' 条');
        $this->success('导入完成', [
            'matched'  => count($ids),
            'imported' => $imported,
            'skipped'  => count($exist),
        ]);
    }

    /**
     * 导出白名单 CSV（按筛选，上限 5000 条）
     */
    public function export(): void
    {
        $keyword      = $this->request->get('keyword/s', '');
        $collectionId = $this->request->get('collection_id/d', 0);
        $q = Db::name('nft_whitelist')->order('id', 'desc')->limit(5000);
        if ($collectionId > 0) {
            $q = $q->where('collection_id', $collectionId);
        }
        if ($keyword !== '') {
            $kw = str_replace('%', '\%', $keyword);
            $userIds = Db::name('user')->whereLike('nickname|username|mobile', '%' . $kw . '%')->column('id');
            $q = $q->where(function ($query) use ($kw, $userIds) {
                $query->whereOr('remark', 'like', '%' . $kw . '%');
                if ($userIds) $query->whereOr('user_id', 'in', $userIds);
            });
        }
        $rows = $q->select()->toArray();
        $userMap = Db::name('user')->column('nickname,mobile', 'id');
        $colMap  = Db::name('nft_collection')->column('name', 'id');
        $data = [];
        foreach ($rows as $r) {
            $u = $userMap[$r['user_id']] ?? null;
            $data[] = [
                $r['id'], $u['nickname'] ?? ('#' . $r['user_id']), $u['mobile'] ?? '-',
                $r['collection_id'] > 0 ? ($colMap[$r['collection_id']] ?? ('#' . $r['collection_id'])) : '全站通用',
                $r['max_qty'], $r['expires'] ? date('Y-m-d H:i', (int) $r['expires']) : '长期',
                $r['status'] == 'normal' ? '正常' : '隐藏',
                $r['remark'],
                $r['createtime'] ? date('Y-m-d H:i:s', (int) $r['createtime']) : '-',
            ];
        }
        $this->exportCsv('优先购白名单', ['ID','用户','手机号','适用藏品','限购份数','有效期','状态','备注','添加时间'], $data);
    }
}
