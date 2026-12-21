<template>
    <div class="default-main">
        <div class="nft-toolbar">
            <el-input v-model="keyword" placeholder="昵称/账号/手机/邮箱" clearable style="width: 220px" @keyup.enter="load(1)" @clear="load(1)" />
            <el-select v-model="status" clearable placeholder="全部状态" style="width: 130px; margin-left: 10px" @change="load(1)">
                <el-option label="启用" :value="1" />
                <el-option label="禁用" :value="0" />
            </el-select>
            <el-button v-blur type="primary" style="margin-left: 10px" @click="load(1)">查询</el-button>
            <el-button v-blur @click="addVisible = true">新增会员</el-button>
            <el-button v-blur @click="importRef?.open()">批量导入</el-button>
            <span style="flex: 1"></span>
            <el-button v-blur @click="onExport">导出</el-button>
            <el-button v-blur type="danger" :disabled="!selected.length" @click="onBatchDel">批量删除{{ selected.length ? '(' + selected.length + ')' : '' }}</el-button>
        </div>

        <el-table :data="list" border stripe v-loading="loading" @selection-change="onSelChange">
            <el-table-column type="selection" width="45" align="center" />
            <el-table-column prop="id" label="ID" width="70" align="center" />
            <el-table-column prop="nickname" label="昵称" align="center" min-width="120" show-overflow-tooltip />
            <el-table-column prop="username" label="账号" align="center" min-width="110" show-overflow-tooltip />
            <el-table-column prop="mobile" label="手机号" align="center" width="120" />
            <el-table-column prop="balance" label="钱包余额" align="center" width="110">
                <template #default="{ row }">¥{{ row.balance }}</template>
            </el-table-column>
            <el-table-column prop="frozen" label="冻结金额" align="center" width="100">
                <template #default="{ row }">¥{{ row.frozen }}</template>
            </el-table-column>
            <el-table-column prop="total_income" label="累计收入" align="center" width="110">
                <template #default="{ row }">
                    <span style="color: var(--el-color-success)">¥{{ row.total_income }}</span>
                </template>
            </el-table-column>
            <el-table-column prop="total_expense" label="累计支出" align="center" width="110">
                <template #default="{ row }">
                    <span style="color: var(--el-color-danger)">¥{{ row.total_expense }}</span>
                </template>
            </el-table-column>
            <el-table-column prop="order_count" label="订单数" align="center" width="80" />
            <el-table-column prop="hold_count" label="持仓数" align="center" width="80" />
            <el-table-column prop="invite_code" label="邀请码" align="center" width="100" />
            <el-table-column label="状态" align="center" width="80">
                <template #default="{ row }">
                    <el-tag :type="row.status === 1 ? 'success' : 'danger'" size="small">{{ row.status === 1 ? '启用' : '禁用' }}</el-tag>
                </template>
            </el-table-column>
            <el-table-column prop="last_login_time" label="最后登录" align="center" width="160">
                <template #default="{ row }">{{ formatTime(row.last_login_time) || '从未' }}</template>
            </el-table-column>
            <el-table-column prop="create_time" label="注册时间" align="center" width="160">
                <template #default="{ row }">{{ formatTime(row.create_time) }}</template>
            </el-table-column>
            <el-table-column label="操作" align="center" width="330" fixed="right">
                <template #default="{ row }">
                    <el-button link type="primary" @click="openDetail(row)">详情</el-button>
                    <el-button link type="warning" @click="openAdjust(row)">调整钱包</el-button>
                    <el-button link type="primary" @click="openResetPwd(row)">重置密码</el-button>
                    <el-button link type="warning" @click="onKick(row)">强制下线</el-button>
                    <el-button v-if="row.status === 1" link type="danger" @click="onStatus(row, 0)">禁用</el-button>
                    <el-button v-else link type="success" @click="onStatus(row, 1)">启用</el-button>
                    <el-button link type="danger" @click="onDel(row)">删除</el-button>
                </template>
            </el-table-column>
        </el-table>
        <el-pagination
            layout="total, prev, pager, next"
            :total="total"
            :page-size="pageSize"
            :current-page="page"
            @current-change="load"
            style="margin-top: 12px; justify-content: flex-end"
        />

        <!-- 会员详情 -->
        <el-dialog v-model="detailVisible" title="会员详情" width="560px">
            <el-descriptions :column="2" border v-if="detail">
                <el-descriptions-item label="ID">{{ detail.id }}</el-descriptions-item>
                <el-descriptions-item label="昵称">{{ detail.nickname }}</el-descriptions-item>
                <el-descriptions-item label="账号">{{ detail.username }}</el-descriptions-item>
                <el-descriptions-item label="手机号">{{ detail.mobile || '-' }}</el-descriptions-item>
                <el-descriptions-item label="邮箱">{{ detail.email || '-' }}</el-descriptions-item>
                <el-descriptions-item label="邀请码">{{ detail.invite_code || '-' }}</el-descriptions-item>
                <el-descriptions-item label="钱包余额">¥{{ detail.balance }}</el-descriptions-item>
                <el-descriptions-item label="冻结金额">¥{{ detail.frozen }}</el-descriptions-item>
                <el-descriptions-item label="累计收入">¥{{ detail.total_income }}</el-descriptions-item>
                <el-descriptions-item label="累计支出">¥{{ detail.total_expense }}</el-descriptions-item>
                <el-descriptions-item label="订单数">{{ detail.order_count }}</el-descriptions-item>
                <el-descriptions-item label="持仓数">{{ detail.hold_count }}</el-descriptions-item>
                <el-descriptions-item label="动账笔数(收/支)">{{ detail.wallet_summary?.income_count ?? 0 }} / {{ detail.wallet_summary?.expense_count ?? 0 }}</el-descriptions-item>
                <el-descriptions-item label="标签">{{ detail.tags || '-' }}</el-descriptions-item>
            </el-descriptions>
        </el-dialog>

        <!-- 调整钱包 -->
        <el-dialog v-model="adjustVisible" title="调整钱包余额" width="460px">
            <el-form label-width="90px">
                <el-form-item label="会员">
                    <span>{{ adjustRow?.nickname }}（#{{ adjustRow?.id }}，当前 ¥{{ adjustRow?.balance }}）</span>
                </el-form-item>
                <el-form-item label="调整金额">
                    <el-input-number v-model="adjustAmount" :precision="2" :step="10" style="width: 220px" />
                    <div class="form-tip">正数为充值，负数为扣减（元）</div>
                </el-form-item>
                <el-form-item label="备注">
                    <el-input v-model="adjustRemark" placeholder="调整原因（可空，默认：管理员调整）" />
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="adjustVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="adjustSaving" @click="doAdjust">确认调整</el-button>
            </template>
        </el-dialog>

        <!-- 新增会员 -->
        <el-dialog v-model="addVisible" title="新增会员" width="460px">
            <el-form label-width="90px">
                <el-form-item label="账号" required><el-input v-model="addForm.username" /></el-form-item>
                <el-form-item label="昵称" required><el-input v-model="addForm.nickname" /></el-form-item>
                <el-form-item label="手机号"><el-input v-model="addForm.mobile" /></el-form-item>
                <el-form-item label="邮箱"><el-input v-model="addForm.email" /></el-form-item>
                <el-form-item label="标签"><el-input v-model="addForm.tags" placeholder="逗号分隔，如 vip,内测" /></el-form-item>
            </el-form>
            <div class="form-tip" style="margin-left: 90px">邀请码自动生成</div>
            <template #footer>
                <el-button @click="addVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="addSaving" @click="doAdd">确认</el-button>
            </template>
        </el-dialog>

        <!-- 重置密码 -->
        <el-dialog v-model="resetPwdVisible" title="重置密码" width="460px">
            <el-form label-width="90px">
                <el-form-item label="会员">
                    <span>{{ resetPwdRow?.nickname }}（#{{ resetPwdRow?.id }}）</span>
                </el-form-item>
                <el-form-item label="新密码" required>
                    <el-input v-model="resetPwdValue" show-password placeholder="6-20 位" style="width: 220px" />
                </el-form-item>
            </el-form>
            <div class="form-tip" style="margin-left: 90px">重置后该用户全部登录会话立即失效，请通知用户尽快修改密码</div>
            <template #footer>
                <el-button @click="resetPwdVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="resetPwdSaving" @click="doResetPwd">确认重置</el-button>
            </template>
        </el-dialog>

        <!-- Excel 批量导入 -->
        <ImportDialog
            ref="importRef"
            title="批量导入会员"
            api-base="/admin/nft.User/"
            template-header="昵称*,账号*,手机号,邮箱,密码(可选,默认同账号),标签(逗号分隔)"
            template-demo='张三,zhangsan,13800138000,zs@example.com,,"内测,达人"'
            template-name="会员导入模板.csv"
            tips="账号全局唯一；手机号/邮箱格式校验且不可与已有用户重复；密码 6-20 位（默认同账号）；导入后状态为启用"
            @success="load(1)"
        />
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ElMessageBox, ElMessage } from 'element-plus'
import { getUserList, getUserDetail, setUserStatus, addUser, adjustWallet, resetUserPwd, kickUser, delUsers } from '/@/api/backend/nft/user'
import { downloadCsv } from '/@/utils/nftExport'
import ImportDialog from '../components/importDialog.vue'
import { useTemplateRef } from 'vue'

const loading = ref(false)
const importRef = useTemplateRef<InstanceType<typeof ImportDialog>>('importRef')
const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const pageSize = 10
const keyword = ref('')
const status = ref<number | undefined>(undefined)

const detailVisible = ref(false)
const detail = ref<any>(null)

const adjustVisible = ref(false)
const adjustRow = ref<any>(null)
const adjustAmount = ref(0)
const adjustRemark = ref('')
const adjustSaving = ref(false)

const addVisible = ref(false)
const addSaving = ref(false)
const addForm = ref({ username: '', nickname: '', mobile: '', email: '', tags: '' })

const formatTime = (ts: number | null | undefined) => {
    if (!ts) return ''
    return new Date(ts * 1000).toLocaleString('zh-CN', { hour12: false })
}

const load = (p = 1) => {
    page.value = p
    loading.value = true
    getUserList({ keyword: keyword.value, status: status.value, page: p, limit: pageSize })
        .then((res: any) => {
            list.value = res.data.list
            total.value = res.data.total
        })
        .finally(() => {
            loading.value = false
        })
}

const openDetail = (row: any) => {
    getUserDetail(row.id).then((res: any) => {
        detail.value = res.data.row
        detailVisible.value = true
    })
}

const openAdjust = (row: any) => {
    adjustRow.value = row
    adjustAmount.value = 0
    adjustRemark.value = ''
    adjustVisible.value = true
}

const doAdjust = () => {
    if (!adjustAmount.value) {
        ElMessage.error('调整金额不能为 0')
        return
    }
    adjustSaving.value = true
    adjustWallet(adjustRow.value.id, adjustAmount.value, adjustRemark.value)
        .then(() => {
            ElMessage.success('调整成功')
            adjustVisible.value = false
            load(page.value)
        })
        .finally(() => {
            adjustSaving.value = false
        })
}

const onStatus = (row: any, status: number) => {
    const action = status ? '启用' : '禁用'
    ElMessageBox.confirm(`确认${action}会员「${row.nickname}」？`, '提示', { type: 'warning' }).then(() => {
        setUserStatus(row.id, status).then(() => {
            ElMessage.success(`${action}成功`)
            load(page.value)
        })
    })
}

const selected = ref<any[]>([])
const onSelChange = (rows: any[]) => {
    selected.value = rows
}

const resetPwdVisible = ref(false)
const resetPwdRow = ref<any>(null)
const resetPwdValue = ref('')
const resetPwdSaving = ref(false)

const openResetPwd = (row: any) => {
    resetPwdRow.value = row
    resetPwdValue.value = ''
    resetPwdVisible.value = true
}

const doResetPwd = () => {
    const pwd = resetPwdValue.value
    if (pwd.length < 6 || pwd.length > 20) {
        ElMessage.error('密码长度需 6-20 位')
        return
    }
    resetPwdSaving.value = true
    resetUserPwd(resetPwdRow.value.id, pwd)
        .then(() => {
            ElMessage.success('密码已重置，会话已失效')
            resetPwdVisible.value = false
        })
        .finally(() => {
            resetPwdSaving.value = false
        })
}

const onKick = (row: any) => {
    ElMessageBox.confirm(
        `确认将会员「${row.nickname}」强制下线？该用户当前所有登录会话将立即失效，需重新登录；不影响其账号状态与资产。`,
        '强制下线',
        { type: 'warning' }
    ).then(() => {
        kickUser(row.id).then(() => {
            ElMessage.success('已强制下线')
        })
    })
}

const onDel = (row: any) => {
    ElMessageBox.confirm(`确认删除会员「${row.nickname}」？将移入回收站，可在回收站恢复。`, '删除确认', { type: 'warning' }).then(() => {
        delUsers([row.id]).then(() => {
            ElMessage.success('已移入回收站')
            load(page.value)
        })
    })
}

const onBatchDel = () => {
    if (!selected.value.length) return
    ElMessageBox.confirm(`确认批量删除选中的 ${selected.value.length} 个会员？将移入回收站，可在回收站恢复。`, '批量删除', { type: 'warning' }).then(() => {
        delUsers(selected.value.map((r: any) => r.id)).then(() => {
            ElMessage.success(`已移入回收站 ${selected.value.length} 个会员`)
            load(page.value)
        })
    })
}

const onExport = () => {
    downloadCsv('/admin/nft.User/', 'export', { keyword: keyword.value, status: status.value }, '会员列表')
}

const doAdd = () => {
    if (!addForm.value.username || !addForm.value.nickname) {
        ElMessage.error('账号与昵称不能为空')
        return
    }
    addSaving.value = true
    addUser(addForm.value)
        .then(() => {
            ElMessage.success('新增成功')
            addVisible.value = false
            addForm.value = { username: '', nickname: '', mobile: '', email: '', tags: '' }
            load(1)
        })
        .finally(() => {
            addSaving.value = false
        })
}

onMounted(() => load(1))
</script>

<style scoped>.nft-toolbar {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
}
.form-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
</style>
