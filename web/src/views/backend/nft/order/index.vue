<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'id' })"
        >
            <el-button v-blur class="btns-ml-12" plain @click="onExport">
                <Icon name="fa fa-download" />
                <span class="table-header-operate-text">导出</span>
            </el-button>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/order'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { downloadCsv } from '/@/utils/nftExport'

defineOptions({
    name: 'nft/order',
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
            prop: 'order_no',
            label: '订单号',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'user.nickname',
            label: '用户',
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
            prop: 'quantity',
            label: '数量',
            align: 'center'
        },
{
            prop: 'total_price',
            label: '总价',
            align: 'center',
            operator: 'RANGE'
        },
{
            prop: 'pay_price',
            label: '实付',
            align: 'center',
            operator: 'RANGE'
        },
{
            prop: 'pay_type',
            label: '支付方式',
            align: 'center',
            render: 'tag',
            custom: { balance: 'info', alipay: 'primary', wechat: 'success', chain: 'warning' },
            replaceValue: { balance: '余额', alipay: '支付宝', wechat: '微信', chain: '链上支付' },
            operator: '='
        },
{
            prop: 'pay_status',
            label: '支付状态',
            align: 'center',
            render: 'tag',
            custom: { unpaid: 'info', paid: 'success', refunded: 'danger' },
            replaceValue: { unpaid: '未支付', paid: '已支付', refunded: '已退款' },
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
            label: '订单状态',
            align: 'center',
            render: 'tag',
            custom: { pending: 'info', paid: 'primary', cancelled: 'danger', refunding: 'warning', refunded: 'danger', completed: 'success' },
            replaceValue: { pending: '待支付', paid: '已支付', cancelled: '已取消', refunding: '退款中', refunded: '已退款', completed: '已完成' },
            operator: '='
        },
{
            prop: 'pay_time',
            label: '支付时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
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
                width: '334',
                render: 'buttons',
                buttons: [
                    {
                                    render: 'tipButton',
                                    name: 'pay',
                                    icon: 'CreditCard',
                                    title: '确认支付',
                                    text: '确认支付',
                                    type: 'primary',
                                    class: 'table-row-pay',
                                    display: (row: TableRow) => row.status == 'pending' && row.pay_status == 'unpaid',
                                    popconfirm: { title: '确认该订单已收款到账？' },
                                    click: (row: TableRow) => {
                                    baTable.api.postData('pay', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'complete',
                                    icon: 'CircleCheck',
                                    title: '完成',
                                    text: '完成',
                                    type: 'success',
                                    class: 'table-row-complete',
                                    display: (row: TableRow) => row.status == 'paid',
                                    click: (row: TableRow) => {
                                    baTable.api.postData('complete', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'confirmButton',
                                    name: 'cancel',
                                    icon: 'X',
                                    title: '取消',
                                    text: '取消',
                                    type: 'warning',
                                    class: 'table-row-cancel',
                                    display: (row: TableRow) => row.status == 'pending',
                                    popconfirm: { title: '确定要执行「取消」吗？' },
                                    click: (row: TableRow) => {
                                    baTable.api.postData('cancel', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'confirmButton',
                                    name: 'refund',
                                    icon: 'Undo2',
                                    title: '退款',
                                    text: '退款',
                                    type: 'danger',
                                    class: 'table-row-refund',
                                    display: (row: TableRow) => row.status == 'paid' || row.status == 'completed',
                                    popconfirm: { title: '确定要执行「退款」吗？' },
                                    click: (row: TableRow) => {
                                    baTable.api.postData('refund', { ids: [row.id] }).then(() => {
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
                quantity: 1,
                price: 0,
                total_price: 0,
                pay_price: 0,
                pay_type: 'balance',
                pay_status: 'unpaid',
                status: 'pending'
        },
    }
)

const onExport = () => {
    downloadCsv('/admin/nft.Order/', 'export', {}, '订单列表')
}

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss"></style>
