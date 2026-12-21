<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'code' })"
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
import { url } from '/@/api/backend/nft/rightsLog'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/rightsLog',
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
            prop: 'rights.title',
            label: '权益',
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
            prop: 'code',
            label: '核销码',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { unused: 'warning', used: 'success', expired: 'info' },
            replaceValue: { unused: '未核销', used: '已核销', expired: '已过期' },
            operator: '='
        },
{
            prop: 'usetime',
            label: '核销时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'createtime',
            label: '领取时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
            {
                label: '操作',
                align: 'center',
                width: '100',
                render: 'buttons',
                buttons: [
                    
                ],
                operator: false,
            }
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
                status: 'unused'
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
