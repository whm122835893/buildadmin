<?php

namespace app\admin\controller\nft;

use Throwable;
use think\facade\Db;
use app\admin\model\User as UserModel;
use app\admin\model\nft\WalletLog;
use app\admin\model\nft\OperLog;

/**
 * 会员管理（对齐 houtai 标准：钱包字段 + 统计列 + 详情 + 禁用启用 + 后台调账）
 */
class User extends Base
{
    protected bool $softDelete = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new UserModel();
    }

    /**
     * 会员列表（关键词/状态筛选，附订单数与持仓数统计）
     */
    public function index(): void
    {
        $keyword = $this->request->get('keyword/s', '');
        $status  = $this->request->get('status/d', -1);
        $limit   = $this->request->get('limit/d', 10);
        $page    = $this->request->get('page/d', 1);

        $where = [];
        if ($keyword !== '') {
            $where[] = ['username|nickname|mobile|email', 'like', '%' . str_replace('%', '\%', $keyword) . '%'];
        }
        if ($status >= 0) {
            $where[] = ['status', '=', $status];
        }

        $total = UserModel::where($where)->count();
        $list  = UserModel::where($where)
            ->field(['id', 'nickname', 'username', 'mobile', 'email', 'invite_code', 'inviter_id', 'balance', 'frozen', 'total_income', 'total_expense', 'tags', 'status', 'last_login_time', 'create_time'])
            ->order('id', 'desc')
            ->page($page, $limit)
            ->select()->toArray();

        // 订单数与持仓数统计（实时计算，免冗余字段维护）
        $orderCounts = Db::name('nft_order')->group('user_id')->column('COUNT(*)', 'user_id');
        $holdSums    = Db::name('nft_user_collection')->where('status', 'normal')->group('user_id')->column('COALESCE(SUM(quantity),0)', 'user_id');
        foreach ($list as &$row) {
            $row['order_count'] = (int) ($orderCounts[$row['id']] ?? 0);
            $row['hold_count']  = (int) ($holdSums[$row['id']] ?? 0);
        }
        unset($row);

        $this->success('', ['list' => $list, 'total' => $total]);
    }

    /**
     * 会员详情（含钱包/持仓/订单概况）
     */
    public function detail(): void
    {
        $id  = $this->request->get('id/d', 0);
        $row = UserModel::find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }
        $data = $row->toArray();
        $data['order_count'] = Db::name('nft_order')->where('user_id', $id)->count();
        $data['hold_count']  = (int) Db::name('nft_user_collection')->where('user_id', $id)->where('status', 'normal')->sum('quantity');
        $data['wallet_summary'] = [
            'income_count'  => WalletLog::where('user_id', $id)->where('amount', '>', 0)->count(),
            'expense_count' => WalletLog::where('user_id', $id)->where('amount', '<', 0)->count(),
        ];
        $this->success('', ['row' => $data]);
    }

    /**
     * 禁用/启用
     */
    public function status(): void
    {
        $id     = $this->request->param('id/d', 0);
        $status = $this->request->param('status/d', 1);
        $row    = UserModel::find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }
        $row->save(['status' => $status ? 1 : 0]);
        OperLog::record('用户管理', $status ? '启用' : '禁用', '用户#' . $id, $row->nickname);
        $this->success();
    }

    /**
     * 后台建会员（自动生成邀请码）
     */
    public function add(): void
    {
        if (!$this->request->isPost()) {
            $this->error('非法请求');
        }
        $data = $this->request->only(['nickname', 'username', 'mobile', 'email', 'tags', 'status'], 'post');
        if (empty($data['username']) || empty($data['nickname'])) {
            $this->error('账号与昵称不能为空');
        }
        if (UserModel::where('username', $data['username'])->find()) {
            $this->error('账号已存在');
        }
        $data['invite_code'] = strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 8));
        $data['status']      = (int) ($data['status'] ?? 1) ? 1 : 0;
        $user = UserModel::create($data);
        OperLog::record('用户管理', '添加', '用户#' . $user->id, $data['username']);
        $this->success();
    }

    /**
     * 重置密码（6-20 位，落库后强制下线并写审计；不落明文，只记位数）
     */
    public function resetPwd(): void
    {
        $id       = $this->request->param('id/d', 0);
        $password = (string) $this->request->param('password/s', '');
        $row = UserModel::find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }
        if (!preg_match('/^.{6,20}$/u', $password)) {
            $this->error('密码长度需 6-20 位');
        }
        UserModel::where('id', $id)->update([
            'password'   => hash_password($password),
            'update_time' => time(),
        ]);
        // 重置密码后清除该用户全部登录会话，强制重新登录
        Db::name('token')->where('user_id', $id)->where('type', 'user')->delete();
        OperLog::record('用户管理', '重置密码', '用户#' . $id, '新密码 ' . mb_strlen($password) . ' 位，会话已失效');
        $this->success('密码已重置，请通知用户尽快修改');
    }

    /**
     * 强制下线（清除全部登录会话，不影响账号状态与资产）
     */
    public function kick(): void
    {
        $id  = $this->request->param('id/d', 0);
        $row = UserModel::find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }
        $tokens = Db::name('token')->where('user_id', $id)->where('type', 'user')->count();
        Db::name('token')->where('user_id', $id)->where('type', 'user')->delete();
        OperLog::record('用户管理', '强制下线', '用户#' . $id, '清除全部登录会话（' . $tokens . ' 个）');
        $this->success('用户「' . $row->nickname . '」已强制下线，会话已全部失效');
    }

    /**
     * 钱包调整（事务内更新余额与累计收支，并写入流水）
     */
    public function adjust(): void
    {
        $id     = $this->request->param('id/d', 0);
        $amount = $this->request->param('amount/f', 0); // 元，可为负
        $remark = $this->request->param('remark/s', '');

        $amount = round((float) $amount, 2);
        if ($amount == 0) {
            $this->error('调整金额不能为 0');
        }

        Db::startTrans();
        try {
            $row = Db::name('user')->where('id', $id)->lock(true)->find();
            if (!$row) {
                throw new \Exception(__('Record not found'));
            }
            $before = (float) $row['balance'];
            $after  = round($before + $amount, 2);
            if ($after < 0) {
                throw new \Exception('余额不足');
            }
            Db::name('user')->where('id', $id)->update([
                'balance'       => $after,
                'total_income'  => $amount > 0 ? round((float) $row['total_income'] + $amount, 2) : $row['total_income'],
                'total_expense' => $amount < 0 ? round((float) $row['total_expense'] + abs($amount), 2) : $row['total_expense'],
            ]);
            WalletLog::create([
                'user_id'    => $id,
                'type'       => 'admin_adjust',
                'related_no' => '',
                'amount'     => $amount,
                'before'     => $before,
                'after'      => $after,
                'remark'     => $remark ?: '管理员调整',
            ]);
            Db::commit();
        } catch (Throwable $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }

        OperLog::record('钱包流水', '余额调整', '用户#' . $id, $amount . ' 元，' . ($remark ?: '管理员调整'));
        $this->success();
    }

    /**
     * 导出会员列表 CSV（按当前筛选，上限 5000 条）
     */
    public function export(): void
    {
        $keyword = $this->request->get('keyword/s', '');
        $status  = $this->request->get('status/d', -1);
        $where = [];
        if ($keyword !== '') {
            $where[] = ['username|nickname|mobile|email', 'like', '%' . str_replace('%', '\%', $keyword) . '%'];
        }
        if ($status >= 0) {
            $where[] = ['status', '=', $status];
        }
        $rows = UserModel::where($where)->order('id', 'desc')->limit(5000)->select()->toArray();
        $orderCounts = Db::name('nft_order')->group('user_id')->column('COUNT(*)', 'user_id');
        $holdSums    = Db::name('nft_user_collection')->where('status', 'normal')->group('user_id')->column('COALESCE(SUM(quantity),0)', 'user_id');
        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                $r['id'], $r['nickname'], $r['username'], $r['mobile'], $r['email'], $r['invite_code'],
                $r['balance'], $r['frozen'], $r['total_income'], $r['total_expense'],
                $r['status'] == 1 ? '启用' : '禁用',
                (int) ($orderCounts[$r['id']] ?? 0), (int) ($holdSums[$r['id']] ?? 0),
                $r['last_login_time'] ? date('Y-m-d H:i:s', (int) $r['last_login_time']) : '-',
                $r['create_time'] ? date('Y-m-d H:i:s', (int) $r['create_time']) : '-',
            ];
        }
        $this->exportCsv('会员列表', ['ID','昵称','账号','手机号','邮箱','邀请码','余额(元)','冻结(元)','累计收入(元)','累计支出(元)','状态','订单数','持仓数','最近登录','注册时间'], $data);
    }

    /**
     * Excel/CSV 批量导入会员（对齐 houtai 528721e：零依赖解析+模板列+坏行回报）
     * 模板列：昵称*,账号*,手机号,邮箱,密码(可选,默认同账号),标签(逗号分隔)
     */
    public function import(): void
    {
        $file = $this->request->file('file');
        if (!$file) {
            $this->error('请选择要导入的表格文件');
        }
        try {
            $rows = \app\common\library\ImportReader::read($file->getPathname(), $file->getOriginalName());
        } catch (Throwable $e) {
            $this->error($e->getMessage());
        }
        if (count($rows) < 2) {
            $this->error('表格除表头外至少需要 1 行数据');
        }
        if (count($rows) > 1001) {
            $this->error('单次导入上限 1000 行');
        }

        $ok = 0;
        $errors = [];
        $seen = []; // 文件内账号查重
        $now = time();
        foreach (array_slice($rows, 1) as $i => $row) {
            $line = $i + 2;
            $get = fn (int $idx): string => trim((string) ($row[$idx] ?? ''));
            [$nickname, $username, $mobile, $email, $password, $tags] = [
                $get(0), $get(1), $get(2), $get(3), $get(4), $get(5),
            ];

            if ($nickname === '' || $username === '') {
                $errors[] = "第{$line}行：昵称与账号不能为空";
                continue;
            }
            if (isset($seen[$username])) {
                $errors[] = "第{$line}行：账号「{$username}」在表格中重复（第 {$seen[$username]} 行已出现）";
                continue;
            }
            $seen[$username] = $line;
            if (UserModel::where('username', $username)->find()) {
                $errors[] = "第{$line}行：账号「{$username}」已存在";
                continue;
            }
            if ($mobile !== '' && !preg_match('/^1\d{10}$/', $mobile)) {
                $errors[] = "第{$line}行：手机号格式错误";
                continue;
            }
            if ($mobile !== '' && UserModel::where('mobile', $mobile)->find()) {
                $errors[] = "第{$line}行：手机号「{$mobile}」已被注册";
                continue;
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "第{$line}行：邮箱格式错误";
                continue;
            }
            if ($password === '') {
                $password = $username;
            }
            if (mb_strlen($password) < 6 || mb_strlen($password) > 20) {
                $errors[] = "第{$line}行：密码长度需 6-20 位";
                continue;
            }

            UserModel::create([
                'nickname'    => mb_substr($nickname, 0, 50),
                'username'    => mb_substr($username, 0, 32),
                'mobile'      => $mobile,
                'email'       => $email,
                'tags'        => $tags,
                'password'    => hash_password($password),
                'status'      => 'enable',
                'invite_code' => strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 8)),
                'join_time'   => $now,
                'create_time' => $now,
                'update_time' => $now,
            ]);
            $ok++;
        }
        OperLog::record('用户管理', '批量导入', '', '成功 ' . $ok . ' 条，失败 ' . count($errors) . ' 条');
        $this->success('导入完成', ['success' => $ok, 'fail' => count($errors), 'errors' => array_slice($errors, 0, 50)]);
    }
}
