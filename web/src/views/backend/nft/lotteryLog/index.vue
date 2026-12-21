<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'user_id' })"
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
import { url } from '/@/api/backend/nft/lotteryLog'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/lotteryLog',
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
            prop: 'lottery.title',
            label: '活动',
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
            prop: 'user.mobile',
            label: '手机号',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'is_win',
            label: '是否中签',
            align: 'center',
            operator: '='
        },
{
            prop: 'status',
            label: '结果',
            align: 'center',
            render: 'tag',
            custom: { pending: 'info', win: 'success', missed: 'danger' },
            replaceValue: { pending: '待开奖', win: '已中签', missed: '未中签' },
            operator: '='
        },
{
            prop: 'createtime',
            label: '申购时间',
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
                is_win: 0,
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
