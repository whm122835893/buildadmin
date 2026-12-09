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
import { url } from '/@/api/backend/nft/banner'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/banner',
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
            prop: 'image',
            label: '图片',
            align: 'center',
            render: 'image',
            operator: false
        },
{
            prop: 'link',
            label: '链接',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'target',
            label: '打开方式',
            align: 'center',
            render: 'tag',
            custom: { _self: 'info', _blank: 'success' },
            replaceValue: { _self: '当前窗口', _blank: '新窗口' },
            operator: '='
        },
{
            prop: 'group',
            label: '分组',
            align: 'center',
            operator: 'LIKE'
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
                target: '_self',
                group: 'default',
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
