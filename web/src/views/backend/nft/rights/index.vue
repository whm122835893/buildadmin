<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'id' })"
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
import { url } from '/@/api/backend/nft/rights'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

defineOptions({
    name: 'nft/rights',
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
            label: '权益名称',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'type',
            label: '权益类型',
            align: 'center',
            render: 'tag',
            custom: { physical: 'warning', coupon: 'success', offline: 'info', virtual: 'primary' },
            replaceValue: { physical: '实物兑换', coupon: '优惠券', offline: '线下权益', virtual: '虚拟权益' },
            operator: '='
        },
{
            prop: 'collection.name',
            label: '关联藏品',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'image',
            label: '权益图片',
            align: 'center',
            render: 'image',
            operator: false
        },
{
            prop: 'stock',
            label: '库存',
            align: 'center'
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
                width: '258',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['edit', 'delete']),
                    {
                                    render: 'tipButton',
                                    name: 'log',
                                    icon: 'ScrollText',
                                    title: '核销记录',
                                    text: '核销记录',
                                    type: 'info',
                                    class: 'table-row-log',
                                    click: (row: TableRow) => {
                                    router.push({ path: '/admin/nft/rightsLog', query: { rights_id: row.id } })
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
                type: 'virtual',
                stock: 0,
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

<style scoped lang="scss"></style>
