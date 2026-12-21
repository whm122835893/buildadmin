<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'id' })"
        >
            <el-button v-blur class="btns-ml-12" type="danger" plain @click="openRecycle('sn')">
                <Icon name="fa fa-recycle" class="table-header-operate-icon" />
                <span class="table-header-operate-text">按编号回收</span>
            </el-button>
            <el-button v-blur class="btns-ml-12" plain @click="onExport">
                <Icon name="fa fa-download" />
                <span class="table-header-operate-text">导出</span>
            </el-button>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 回收藏品弹窗（单个/批量/按编号统一走原因+确认） -->
        <RecycleDialog ref="recycleRef" @recycled="baTable.getData()" />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef, ref } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/usercollection'
import PopupForm from './popupForm.vue'
import RecycleDialog from './recycleDialog.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { downloadCsv } from '/@/utils/nftExport'
import { useI18n } from 'vue-i18n'
import { ElMessageBox } from 'element-plus'

defineOptions({
    name: 'nft/usercollection',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')
const recycleRef = useTemplateRef('recycleRef')

const openRecycle = (mode: 'ids' | 'sn') => {
    recycleRef.value?.open(mode, [])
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
            prop: 'token_id',
            label: 'TokenID',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'source',
            label: '来源',
            align: 'center',
            render: 'tag',
            custom: { purchase: 'primary', airdrop: 'success', merge: 'warning', transfer: 'info' },
            replaceValue: { purchase: '购买', airdrop: '空投', merge: '合成', transfer: '转移' },
            operator: '='
        },
{
            prop: 'purchase_price',
            label: '购入价格',
            align: 'center'
        },
{
            prop: 'quantity',
            label: '数量',
            align: 'center'
        },
{
            prop: 'claim_status',
            label: '领取状态',
            align: 'center',
            render: 'tag',
            custom: { '0': 'warning', '1': 'success' },
            replaceValue: { '0': '待领取', '1': '已到账' },
            operator: '='
        },
{
            prop: 'is_locked',
            label: '是否锁定',
            align: 'center',
            operator: '='
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { normal: 'success', locked: 'warning', burned: 'danger', transferred: 'info', recycled: 'warning' },
            replaceValue: { normal: '正常', locked: '锁定', burned: '已销毁', transferred: '已转移', recycled: '已回收' },
            operator: '='
        },
{
            prop: 'createtime',
            label: '获取时间',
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
                                    name: 'transfer',
                                    icon: 'ArrowLeftRight',
                                    title: '转移',
                                    text: '转移',
                                    type: 'primary',
                                    class: 'table-row-transfer',
                                    display: (row: TableRow) => row.status == 'normal',
                                    click: async (row: TableRow) => {
                                    let inputValue = ''
                                    try {
                                        const res = await ElMessageBox.prompt('请输入目标用户ID', '转移', {
                                            inputPattern: /^[1-9]\d*$/,
                                            inputErrorMessage: '输入内容不合法',
                                        })
                                        inputValue = res.value
                                    } catch (e) {
                                        return
                                    }
                                    baTable.api.postData('transfer', { ids: [row.id], target_user_id: inputValue }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'confirmButton',
                                    name: 'burn',
                                    icon: 'Flame',
                                    title: '销毁',
                                    text: '销毁',
                                    type: 'danger',
                                    class: 'table-row-burn',
                                    display: (row: TableRow) => row.status == 'normal',
                                    popconfirm: { title: '确定要执行「销毁」吗？' },
                                    click: (row: TableRow) => {
                                    baTable.api.postData('burn', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'recycle',
                                    icon: 'Recycle',
                                    title: '回收',
                                    text: '回收',
                                    type: 'warning',
                                    class: 'table-row-recycle',
                                    display: (row: TableRow) => row.status == 'normal',
                                    click: (row: TableRow) => {
                                    recycleRef.value?.open('ids', [row])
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
                source: 'purchase',
                purchase_price: 0,
                quantity: 1,
                status: 'normal'
        },
    }
)

const onExport = () => {
    downloadCsv('/admin/nft.Usercollection/', 'export', {}, '持仓列表')
}

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})
</script>

<style scoped lang="scss"></style>
