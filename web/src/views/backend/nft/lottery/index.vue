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
        <CodeDrawer v-model="codeDrawerVisible" :lottery-id="codeDrawerLotteryId" />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/lottery'
import PopupForm from './popupForm.vue'
import CodeDrawer from './codeDrawer.vue'
import { ref } from 'vue'

const codeDrawerVisible = ref(false)
const codeDrawerLotteryId = ref(0)
const codeDrawerOpen = (lotteryId: number) => {
    codeDrawerLotteryId.value = lotteryId
    codeDrawerVisible.value = true
}
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

defineOptions({
    name: 'nft/lottery',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')
const router = useRouter()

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
            label: '藏品',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'total_number',
            label: '申购份数',
            align: 'center'
        },
{
            prop: 'win_number',
            label: '中签份数',
            align: 'center'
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
            label: '截止时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'open_time',
            label: '开奖时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'per_limit',
            label: '每人限购',
            align: 'center',
            width: 90
        },
{
            prop: 'buy_deadline',
            label: '购买截止',
            align: 'center',
            render: 'datetime',
            width: 160
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { draft: 'info', not_started: 'primary', drawing: 'success', finished: 'warning' },
            replaceValue: { draft: '草稿', not_started: '申购中', drawing: '已开奖', finished: '已结束' },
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
                width: '336',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['edit', 'delete']),
                    {
                                    render: 'confirmButton',
                                    name: 'draw',
                                    icon: 'Dices',
                                    title: '开奖',
                                    text: '开奖',
                                    type: 'success',
                                    class: 'table-row-draw',
                                    display: (row: TableRow) => row.status == 'draft' || row.status == 'not_started',
                                    popconfirm: { title: '确定要执行「开奖」吗？' },
                                    click: (row: TableRow) => {
                                    baTable.api.postData('draw', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'log',
                                    icon: 'ScrollText',
                                    title: '申购记录',
                                    text: '申购记录',
                                    type: 'info',
                                    class: 'table-row-log',
                                    click: (row: TableRow) => {
                                    router.push({ path: '/admin/nft/lotteryLog', query: { lottery_id: row.id } })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'codes',
                                    icon: 'Ticket',
                                    title: '抽签码',
                                    text: '抽签码',
                                    type: 'warning',
                                    class: 'table-row-codes',
                                    click: (row: TableRow) => {
                                    codeDrawerOpen(row.id)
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
                total_number: 0,
                win_number: 0,
                status: 'draft'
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

<style scoped lang="scss"></style>
