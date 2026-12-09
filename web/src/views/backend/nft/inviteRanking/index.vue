<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'user_id' })"
        />

        <Table ref="tableRef" />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/inviteRanking'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/inviteRanking',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            { label: '排名', type: 'index', align: 'center', width: 70, operator: false },
            { label: '用户ID', prop: 'id', align: 'center', operator: '=', width: 90 },
            { label: '用户', prop: 'nickname', align: 'center', operator: 'LIKE' },
            { label: '手机号', prop: 'mobile', align: 'center', operator: 'LIKE' },
            { label: '邀请人数', prop: 'invite_count', align: 'center', operator: false, sortable: 'custom' },
            { label: '获得积分', prop: 'total_score', align: 'center', operator: false, sortable: 'custom' },
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {},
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
