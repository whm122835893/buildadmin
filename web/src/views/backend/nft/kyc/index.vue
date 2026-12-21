<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 统计卡片 -->
        <div class="kyc-stat-row">
            <div class="kyc-stat-card pending">
                <span class="num">{{ stat.pending }}</span>
                <span class="label">待审核</span>
            </div>
            <div class="kyc-stat-card approved">
                <span class="num">{{ stat.approved }}</span>
                <span class="label">已通过</span>
            </div>
            <div class="kyc-stat-card rejected">
                <span class="num">{{ stat.rejected }}</span>
                <span class="label">已驳回</span>
            </div>
            <div class="kyc-stat-card users">
                <span class="num">{{ stat.users_approved }}</span>
                <span class="label">已实名用户</span>
            </div>
            <el-tag class="mode-tag" :type="modeType" effect="dark">当前审核模式：{{ modeText }}</el-tag>
        </div>

        <!-- 审核设置卡片 -->
        <el-card shadow="hover" class="kyc-cfg-card">
            <template #header>
                <div class="cfg-head">
                    <span class="card-title">审核设置</span>
                    <el-button size="small" link type="primary" @click="loadCfg">刷新</el-button>
                </div>
            </template>
            <el-form inline label-width="110px">
                <el-form-item label="审核模式">
                    <el-select v-model="cfg.kyc_mode" style="width: 180px">
                        <el-option label="人工审核" value="manual" />
                        <el-option label="自动通过（本地校验）" value="auto" />
                        <el-option label="第三方实名库（失败降级人工）" value="third" />
                    </el-select>
                </el-form-item>
                <el-form-item label="身份证查重">
                    <el-switch v-model="cfg.kyc_check_dup" active-value="1" inactive-value="0" active-text="同一证件仅绑一个账号" />
                </el-form-item>
                <el-form-item label="未实名禁交易">
                    <el-switch v-model="cfg.kyc_block_trade" active-value="1" inactive-value="0" active-text="下单/撮合/转赠需先实名" />
                </el-form-item>
                <el-form-item>
                    <el-button type="primary" :loading="cfgSaving" @click="saveCfg">保存设置</el-button>
                </el-form-item>
            </el-form>
            <div class="cfg-third" v-if="cfg.kyc_mode === 'third'">
                <el-input v-model="cfg.kyc_third_url" placeholder="第三方实名接口地址（POST JSON）" style="width: 320px" />
                <el-input v-model="cfg.kyc_third_key" placeholder="接口密钥" style="width: 180px" show-password />
                <span class="cfg-tip">响应约定：{"code":1} 通过 / {"code":0} 不一致驳回 / 超时异常自动降级人工</span>
            </div>
        </el-card>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: '姓名/证件号' })"
        >
            <el-button plain size="small" @click="openAdd">后台补录</el-button>
            <el-button plain size="small" @click="onExport">导出</el-button>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 后台补录弹窗 -->
        <el-dialog v-model="addVisible" title="后台补录实名" width="460px" :close-on-click-modal="false">
            <el-form label-width="100px">
                <el-form-item label="用户 ID" required>
                    <el-input-number v-model="addForm.user_id" :min="1" style="width: 220px" placeholder="用户ID" />
                </el-form-item>
                <el-form-item label="真实姓名" required>
                    <el-input v-model="addForm.real_name" maxlength="30" placeholder="2-30 字" />
                </el-form-item>
                <el-form-item label="身份证号" required>
                    <el-input v-model="addForm.idcard" maxlength="18" placeholder="18 位身份证号" />
                </el-form-item>
                <el-form-item label="备注">
                    <el-input v-model="addForm.remark" maxlength="120" placeholder="可空" />
                </el-form-item>
            </el-form>
            <div class="add-tip">按当前审核模式处理：auto=立即生效；third=调实名库（失败转人工）；manual=进入待审列表。占用查重开启时校验证件未被其他账号使用。</div>
            <template #footer>
                <el-button @click="addVisible = false">取消</el-button>
                <el-button type="primary" :loading="addSaving" @click="submitAdd">补录</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/kyc'
import createAxios from '/@/utils/axios'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { ElMessageBox } from 'element-plus'
import { downloadCsv } from '/@/utils/nftExport'

defineOptions({
    name: 'nft/kyc',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

const stat = reactive({ pending: 0, approved: 0, rejected: 0, users_approved: 0 })
const cfg = reactive<Record<string, string>>({
    kyc_mode: 'manual',
    kyc_check_dup: '1',
    kyc_block_trade: '0',
    kyc_third_url: '',
    kyc_third_key: '',
})
const cfgSaving = ref(false)
const addVisible = ref(false)
const addSaving = ref(false)
const addForm = reactive({ user_id: 1, real_name: '', idcard: '', remark: '' })

const modeText = ref('人工审核')
const modeType = ref<'info' | 'success' | 'warning'>('info')

const loadCfg = () => {
    createAxios({ url: url + 'cfgRead' }).then((res: any) => {
        Object.assign(cfg, res.data.cfg || {})
        Object.assign(stat, res.data.stat || {})
        const map: Record<string, string> = { manual: '人工审核', auto: '自动审核', third: '第三方实名库' }
        modeText.value = map[cfg.kyc_mode] || '人工审核'
        modeType.value = cfg.kyc_mode === 'auto' ? 'success' : cfg.kyc_mode === 'third' ? 'warning' : 'info'
    })
}

const saveCfg = () => {
    cfgSaving.value = true
    createAxios({ url: url + 'cfg', method: 'post', data: { data: { ...cfg } } })
        .then(() => loadCfg())
        .finally(() => (cfgSaving.value = false))
}

const openAdd = () => {
    addForm.user_id = 1
    addForm.real_name = ''
    addForm.idcard = ''
    addForm.remark = ''
    addVisible.value = true
}

const submitAdd = () => {
    if (!addForm.user_id || !addForm.real_name || !addForm.idcard) return
    addSaving.value = true
    createAxios({ url: url + 'add', method: 'post', data: { ...addForm } })
        .then(() => {
            addVisible.value = false
            baTable.getData()
            loadCfg()
        })
        .finally(() => (addSaving.value = false))
}

const onExport = () => {
    downloadCsv('/admin/nft.Kyc/', 'export', {}, '实名认证')
}

const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
            { prop: 'id', label: 'ID', align: 'center', operator: '=', width: 70 },
            { prop: 'user.nickname', label: '用户', align: 'center', operator: 'LIKE' },
            { prop: 'user.mobile', label: '手机号', align: 'center', operator: 'LIKE' },
            { prop: 'real_name', label: '真实姓名', align: 'center', operator: 'LIKE' },
            { prop: 'idcard', label: '身份证号', align: 'center', operator: 'LIKE' },
            { prop: 'idcard_front', label: '证件照', align: 'center', render: 'image', operator: false },
            {
                prop: 'source',
                label: '来源',
                align: 'center',
                render: 'tag',
                custom: { 1: 'info', 2: 'warning' },
                replaceValue: { 1: '用户提交', 2: '后台补录' },
                operator: '=',
            },
            {
                prop: 'status',
                label: '审核状态',
                align: 'center',
                render: 'tag',
                custom: { pending: 'warning', approved: 'success', rejected: 'danger' },
                replaceValue: { pending: '待审核', approved: '已通过', rejected: '已拒绝' },
                operator: '=',
            },
            {
                prop: 'audit_mode',
                label: '审核方式',
                align: 'center',
                render: 'tag',
                custom: { manual: 'info', auto: 'success', third: 'warning' },
                replaceValue: { manual: '人工审核', auto: '自动审核', third: '第三方' },
                operator: '=',
            },
            { prop: 'reject_reason', label: '备注/拒绝原因', align: 'center', operator: 'LIKE' },
            { prop: 'audit_time', label: '审核时间', align: 'center', render: 'datetime', operator: 'RANGE', sortable: 'custom', width: 160 },
            { prop: 'createtime', label: '提交时间', align: 'center', render: 'datetime', operator: 'RANGE', sortable: 'custom', width: 160 },
            {
                label: '操作',
                align: 'center',
                width: '256',
                render: 'buttons',
                buttons: [
                    {
                        render: 'tipButton',
                        name: 'approve',
                        icon: 'BadgeCheck',
                        title: '通过',
                        text: '通过',
                        type: 'success',
                        class: 'table-row-approve',
                        display: (row: TableRow) => row.status == 'pending',
                        click: (row: TableRow) => {
                            baTable.api.postData('approve', { ids: [row.id] }).then(() => {
                                baTable.getData()
                                loadCfg()
                            })
                        },
                    },
                    {
                        render: 'tipButton',
                        name: 'reject',
                        icon: 'CircleSlash',
                        title: '拒绝',
                        text: '拒绝',
                        type: 'danger',
                        class: 'table-row-reject',
                        display: (row: TableRow) => row.status == 'pending',
                        click: async (row: TableRow) => {
                            let inputValue = ''
                            try {
                                const res = await ElMessageBox.prompt('请输入拒绝原因', '拒绝', {
                                    inputPattern: /^.+$/,
                                    inputErrorMessage: '输入内容不合法',
                                })
                                inputValue = res.value
                            } catch (e) {
                                return
                            }
                            baTable.api.postData('reject', { ids: [row.id], reject_reason: inputValue }).then(() => {
                                baTable.getData()
                                loadCfg()
                            })
                        },
                    },
                ],
                operator: false,
            },
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
            status: 'pending',
        },
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
    loadCfg()
})
</script>

<style scoped lang="scss">
.kyc-stat-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    flex-wrap: wrap;
    .kyc-stat-card {
        min-width: 110px;
        padding: 10px 16px;
        border-radius: var(--el-border-radius-base);
        display: flex;
        flex-direction: column;
        gap: 2px;
        .num {
            font-size: 20px;
            font-weight: 700;
        }
        .label {
            font-size: 12px;
            color: var(--el-text-color-secondary);
        }
        &.pending .num { color: var(--el-color-warning); }
        &.approved .num { color: var(--el-color-success); }
        &.rejected .num { color: var(--el-color-danger); }
        &.users .num { color: var(--el-color-primary); }
    }
    .mode-tag {
        margin-left: auto;
    }
}
.kyc-cfg-card {
    margin-bottom: 12px;
    .card-title {
        font-size: 15px;
        font-weight: 600;
    }
    .cfg-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .cfg-third {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 4px;
        .cfg-tip {
            font-size: 12px;
            color: var(--el-text-color-secondary);
        }
    }
}
.add-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    line-height: 1.6;
}
</style>
