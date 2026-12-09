<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'sn' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/transfer'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { ElMessageBox } from 'element-plus'

defineOptions({
    name: 'nft/transfer',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')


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
            prop: 'sn',
            label: '转赠单号',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'fromUser.nickname',
            label: '转赠人',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'toUser.nickname',
            label: '受赠人',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'user_collection_id',
            label: '用户藏品ID',
            align: 'center',
            operator: '='
        },
{
            prop: 'chain_tx_hash',
            label: '链上哈希',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { pending: 'warning', success: 'success', rejected: 'danger', cancelled: 'info', revoked: 'danger' },
            replaceValue: { pending: '待处理', success: '转赠成功', rejected: '已拒绝', cancelled: '已取消', revoked: '已撤销' },
            operator: '='
        },
{
            prop: 'remark',
            label: '备注',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'revoke_reason',
            label: '撤销原因',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'createtime',
            label: '申请时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
            {
                label: '操作',
                align: 'center',
                width: '256',
                render: 'buttons',
                buttons: [
                    {
                                    render: 'tipButton',
                                    name: 'revoke',
                                    icon: 'RotateCcw',
                                    title: '撤销转赠',
                                    text: '撤销',
                                    type: 'danger',
                                    class: 'table-row-revoke',
                                    display: (row: TableRow) => row.status == 'success',
                                    click: (row: TableRow) => {
                                        ElMessageBox.prompt('系统将校验接收方当前是否仍持有该藏品；若已再次转赠/寄售/合成/消耗将被拦截。撤销成功后持仓回收至转出方。', '撤销转赠 · ' + row.sn, {
                                            type: 'warning',
                                            inputPlaceholder: '请填写撤销原因（必填，100 字以内，写入审计日志）',
                                            inputValidator: (v: string) => (v && v.trim().length <= 100 ? true : '撤销原因必填且不超过 100 字'),
                                        }).then(({ value }) => {
                                            baTable.api.postData('revoke', { id: row.id, reason: value }).then(() => {
                                                baTable.getData()
                                            })
                                        })
                                    }
                                },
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
                                    })
                                }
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
                                    click: (row: TableRow) => {
                                    baTable.api.postData('reject', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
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
                user_collection_id: 0,
                status: 'pending'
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
