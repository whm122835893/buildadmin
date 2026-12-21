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
import { url } from '/@/api/backend/nft/series'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/series',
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
            prop: 'category.name',
            label: '分类',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'name',
            label: '系列名称',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'cover',
            label: '封面图',
            align: 'center',
            render: 'image',
            operator: false
        },
{
            prop: 'is_box',
            label: '是否盲盒',
            align: 'center',
            render: 'switch',
            operator: '=',
            sortable: 'custom'
        },
{
            prop: 'box_price',
            label: '盲盒价格',
            align: 'center',
            operator: 'RANGE'
        },
{
            prop: 'total_supply',
            label: '总供应量',
            align: 'center'
        },
{
            prop: 'sold_count',
            label: '已售数量',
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
            prop: 'weigh',
            label: '权重',
            align: 'center',
            sortable: 'custom'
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
                width: '220',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['weigh-sort', 'edit', 'delete'])
                ],
                operator: false,
            }
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
                is_box: 0,
                box_price: 0,
                total_supply: 0,
                weigh: 0,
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
