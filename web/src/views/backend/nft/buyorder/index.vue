<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: '求购人' })"
        />

        <Table ref="tableRef" />

        <!-- 撮合成交弹窗 -->
        <MatchDialog v-model="matchVisible" :order="matchOrder" @success="baTable.getData()" />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/buyorder'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import type { TableRow } from '/@/types/common'
import MatchDialog from './matchDialog.vue'
import { ref } from 'vue'

const matchVisible = ref(false)
const matchOrder = ref<any>(null)
const openMatch = (row: TableRow) => {
    matchOrder.value = row
    matchVisible.value = true
}

defineOptions({
    name: 'nft/buyorder',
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
                width: 70,
                sortable: 'custom'
            },
            {
                prop: 'user.nickname',
                label: '求购人',
                align: 'center',
                operator: 'LIKE',
                width: 140
            },
            {
                prop: 'collection.name',
                label: '求购藏品',
                align: 'center',
                operator: 'LIKE',
                width: 160
            },
            {
                prop: 'price',
                label: '求购单价',
                align: 'center',
                width: 110
            },
            {
                prop: 'status',
                label: '状态',
                align: 'center',
                render: 'tag',
                custom: { 0: 'primary', 1: 'success', 2: 'info' },
                replaceValue: { 0: '求购中', 1: '已成交', 2: '已作废' },
                operator: '=',
                width: 100
            },
            {
                prop: 'createtime',
                label: '求购时间',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160
            },
            {
                label: '操作',
                align: 'center',
                width: '180',
                render: 'buttons',
                buttons: [
                    {
                        render: 'confirmButton',
                        name: 'cancel',
                        icon: 'CircleX',
                        title: '作废求购单',
                        text: '作废',
                        type: 'danger',
                        class: 'table-row-cancel',
                        popconfirm: { title: '确定作废该求购单吗？' },
                        display: (row: TableRow) => row.status === 0,
                        click: (row: TableRow) => {
                            baTable.api.postData('cancel', { id: row.id }).then(() => {
                                baTable.getData()
                            })
                        }
                    },
                    {
                        render: 'tipButton',
                        name: 'match',
                        icon: 'ArrowLeftRight',
                        title: '撮合成交',
                        text: '撮合',
                        type: 'success',
                        class: 'table-row-match',
                        display: (row: TableRow) => row.status === 0,
                        click: (row: TableRow) => {
                            openMatch(row)
                        }
                    }
                ],
                operator: false
            }
        ],
        dblClickNotEditColumn: [undefined]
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
