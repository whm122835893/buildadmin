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
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/announcement'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/announcement',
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
            prop: 'title',
            label: '标题',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'type',
            label: '类型',
            align: 'center',
            render: 'tag',
            custom: { notice: 'info', activity: 'success', update: 'warning' },
            replaceValue: { notice: '公告', activity: '活动', update: '更新' },
            operator: '='
        },
{
            prop: 'category_name',
            label: '分类',
            align: 'center',
            width: 100
        },
{
            prop: 'is_top',
            label: '置顶',
            align: 'center',
            render: 'switch',
            operator: '=',
            sortable: 'custom'
        },

{
            prop: 'publish_state',
            label: '发布状态',
            align: 'center',
            render: 'tag',
            custom: { 0: 'warning', 1: 'success' },
            replaceValue: { 0: '待发布', 1: '已发布' },
            width: 100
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
                type: 'notice',
                is_top: 0,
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
