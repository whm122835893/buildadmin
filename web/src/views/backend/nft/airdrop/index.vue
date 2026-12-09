<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'title' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 发放名录预览弹窗 -->
        <el-dialog v-model="previewVisible" title="发放名录预览" width="640px">
            <div v-loading="previewLoading">
                <el-descriptions :column="4" size="small" border class="preview-stats">
                    <el-descriptions-item label="可发放份额">{{ previewData.remain }}</el-descriptions-item>
                    <el-descriptions-item label="圈中人数">{{ previewData.eligible }}</el-descriptions-item>
                    <el-descriptions-item label="跳过已拥有">{{ previewData.skip_owned }}</el-descriptions-item>
                    <el-descriptions-item label="到账方式">{{ previewData.claim_mode == 1 ? '需用户领取' : '直接到账' }}</el-descriptions-item>
                </el-descriptions>
                <el-table :data="previewData.list" size="small" max-height="360" style="width: 100%">
                    <el-table-column prop="id" label="用户ID" width="80" align="center" />
                    <el-table-column prop="nickname" label="用户昵称" align="center" />
                    <el-table-column prop="action" label="处理方式" align="center">
                        <template #default="{ row }">
                            <el-tag :type="row.action.startsWith('补发') ? 'warning' : row.action.startsWith('跳过') ? 'info' : 'success'" size="small">
                                {{ row.action }}
                            </el-tag>
                        </template>
                    </el-table-column>
                </el-table>
                <div class="preview-tip">仅展示前 50 条圈人明细；执行发放时按可发放份额从名单顺序发放。</div>
            </div>
            <template #footer>
                <el-button @click="previewVisible = false">关闭</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/airdrop'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

defineOptions({
    name: 'nft/airdrop',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')
const router = useRouter()

// 发放名录预览状态
const previewVisible = ref(false)
const previewLoading = ref(false)
const previewData = reactive<AnyObject>({ remain: 0, eligible: 0, skip_owned: 0, claim_mode: 0, list: [] })

const openPreview = (row: TableRow) => {
    previewLoading.value = true
    previewVisible.value = true
    baTable.api
        .postData('preview', { id: row.id })
        .then((res: AnyObject) => {
            Object.assign(previewData, res.data)
        })
        .finally(() => {
            previewLoading.value = false
        })
}

const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
{
            prop: 'id',
            label: 'ID',
            align: 'center',
            operator: '=',
            width: 70
        },
{
            prop: 'title',
            label: '活动标题',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'collection.name',
            label: '空投藏品',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'blindbox.name',
            label: '空投盲盒',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'target_type',
            label: '对象',
            align: 'center',
            render: 'tag',
            custom: { '1': 'primary', '2': 'warning' },
            replaceValue: { '1': '藏品', '2': '盲盒' },
            operator: '='
        },
{
            prop: 'total_count',
            label: '空投总量',
            align: 'center'
        },
{
            prop: 'sent_count',
            label: '已发送',
            align: 'center'
        },
{
            prop: 'revoke_num',
            label: '已撤销',
            align: 'center'
        },
{
            prop: 'claim_mode',
            label: '到账方式',
            align: 'center',
            render: 'tag',
            custom: { '0': 'success', '1': 'warning' },
            replaceValue: { '0': '直接到账', '1': '需领取' },
            operator: '='
        },
{
            prop: 'claim_pending',
            label: '待领取',
            align: 'center',
            operator: '='
        },
{
            prop: 'plan_time',
            label: '定时发放',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            width: 160
        },
{
            prop: 'rule_type',
            label: '定向规则',
            align: 'center',
            render: 'tag',
            custom: { '1': 'primary', '2': 'success', '3': 'warning', '4': 'warning', '5': 'primary', '6': 'success', '7': 'primary', '8': 'info', '9': 'warning', '10': 'success', '11': 'warning', '13': 'success', '14': 'danger' },
            replaceValue: { '1': '指定用户', '2': '全部用户', '3': '按邀请数', '4': '持有藏品', '5': '持仓门槛', '6': '白名单', '7': '按消费', '8': '老用户', '9': '随机抽样', '10': '按标签', '11': '邀请排行', '13': '按名单', '14': '按持仓编号尾号' },
            operator: '='
        },
{
            prop: 'rule_value',
            label: '规则参数',
            align: 'center',
            showOverflowTooltip: true
        },
{
            prop: 'condition_type',
            label: '条件类型（旧版）',
            align: 'center',
            render: 'tag',
            custom: { all: 'info', new_user: 'success', vip: 'warning', specified: 'primary' },
            replaceValue: { all: '全部用户', new_user: '新用户', vip: 'VIP用户', specified: '指定用户' },
            operator: '='
        },
{
            prop: 'start_time',
            label: '开始时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'end_time',
            label: '结束时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { normal: 'success', hidden: 'info' },
            replaceValue: { normal: '正常', hidden: '隐藏' },
            operator: '='
        },
{
            prop: 'createtime',
            label: '创建时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
            {
                label: '操作',
                align: 'center',
                width: '440',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['edit', 'delete']),
                    {
                                    render: 'tipButton',
                                    name: 'preview',
                                    icon: 'Eye',
                                    title: '发放名录预览',
                                    text: '名录',
                                    type: 'primary',
                                    class: 'table-row-preview',
                                    click: (row: TableRow) => openPreview(row)
                                },
                    {
                                    render: 'confirmButton',
                                    name: 'execute',
                                    icon: 'Rocket',
                                    title: '执行空投',
                                    text: '执行空投',
                                    type: 'success',
                                    class: 'table-row-execute',
                                    popconfirm: { title: '确定要执行「执行空投」吗？' },
                                    click: (row: TableRow) => {
                                    baTable.api.postData('execute', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'confirmButton',
                                    name: 'claim',
                                    icon: 'BadgeCheck',
                                    title: '确认领取（待领取持仓标记到账）',
                                    text: '确认领取',
                                    type: 'warning',
                                    class: 'table-row-claim',
                                    popconfirm: { title: '确认将该活动全部待领取持仓标记为已到账吗？' },
                                    display: (row: TableRow) => row.claim_mode == 1 && (row.claim_pending ?? 0) > 0,
                                    click: (row: TableRow) => {
                                    baTable.api.postData('claim', { id: row.id }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'confirmButton',
                                    name: 'revoke',
                                    icon: 'Undo2',
                                    title: '撤销批次',
                                    text: '撤销',
                                    type: 'danger',
                                    class: 'table-row-revoke',
                                    popconfirm: { title: '确定撤销该批次吗？未寄售/未锁定的空投持仓将被回收，已寄售部分不可回收。' },
                                    display: (row: TableRow) => (row.sent_count ?? 0) > 0,
                                    click: (row: TableRow) => {
                                    baTable.api.postData('revoke', { id: row.id }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'log',
                                    icon: 'ScrollText',
                                    title: '记录',
                                    text: '记录',
                                    type: 'info',
                                    class: 'table-row-log',
                                    click: (row: TableRow) => {
                                    router.push({ path: '/admin/nft/airdropLog', query: { airdrop_id: row.id } })
                                }
                                }
                ],
                operator: false,
            }
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
                target_type: '1',
                total_count: 0,
                rule_type: '2',
                condition_type: 'all',
                duplicate_policy: 'skip',
                claim_mode: 0,
                status: 'normal'
        },
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss">
.preview-stats {
    margin-bottom: 12px;
}
.preview-tip {
    margin-top: 10px;
    color: var(--el-text-color-secondary);
    font-size: 12px;
}
</style>
