<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单（只读：无添加/编辑） -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: '操作人/模块/目标/详情' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/operlog'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/operlog',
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
                prop: 'admin_name',
                label: '操作人',
                align: 'center',
                operator: 'LIKE',
                width: 110
            },
            {
                prop: 'module',
                label: '模块',
                align: 'center',
                render: 'tag',
                custom: {
                    '藏品管理': 'primary',
                    '藏品分类': 'info',
                    '藏品系列': 'info',
                    '订单管理': 'warning',
                    '用户藏品': 'success',
                    '空投管理': 'success',
                    '抽签管理': 'warning',
                    '寄售市场': 'primary',
                    '转赠管理': 'info',
                    '实名认证': 'danger',
                    '合成管理': 'warning',
                    '链上记录': 'info',
                    '权益管理': 'success',
                    '优先购白名单': 'info',
                    '公告管理': 'info',
                    '轮播图管理': 'info',
                    '签到管理': 'success',
                    '邀请管理': 'success'
                },
                operator: '=',
                width: 110
            },
            {
                prop: 'action',
                label: '动作',
                align: 'center',
                operator: '=',
                width: 100
            },
            {
                prop: 'target',
                label: '目标',
                align: 'center',
                operator: 'LIKE',
                width: 130
            },
            {
                prop: 'detail',
                label: '详情',
                align: 'center',
                operator: 'LIKE',
                showOverflowTooltip: true
            },
            {
                prop: 'ip',
                label: 'IP',
                align: 'center',
                operator: '=',
                width: 130
            },
            {
                prop: 'createtime',
                label: '操作时间',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160
            },
            {
                label: '操作',
                align: 'center',
                width: '80',
                render: 'buttons',
                buttons: [],
                operator: false
            }
        ],
        dblClickNotEditColumn: [undefined]
    },
    {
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
