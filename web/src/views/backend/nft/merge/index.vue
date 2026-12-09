<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'name' })"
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
import { url } from '/@/api/backend/nft/merge'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

defineOptions({
    name: 'nft/merge',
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
            prop: 'name',
            label: '配方名称',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'resultCollection.name',
            label: '产出藏品',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'result_quantity',
            label: '产出数量',
            align: 'center'
        },
{
            prop: 'cost_description',
            label: '消耗描述',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'max_times',
            label: '可合成次数',
            align: 'center'
        },
{
            prop: 'used_times',
            label: '已合成次数',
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
                width: '258',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['edit', 'delete']),
                    {
                                    render: 'tipButton',
                                    name: 'log',
                                    icon: 'ScrollText',
                                    title: '记录',
                                    text: '记录',
                                    type: 'info',
                                    class: 'table-row-log',
                                    click: (row: TableRow) => {
                                    router.push({ path: '/admin/nft/mergeLog', query: { merge_id: row.id } })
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
                result_quantity: 1,
                max_times: 0,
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
