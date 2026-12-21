<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'id' })"
        >
            <el-button plain size="small" @click="importRef?.open()">批量导入</el-button>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- Excel 批量导入 -->
        <ImportDialog
            ref="importRef"
            title="批量导入藏品"
            api-base="/admin/nft.Collection/"
            template-header="藏品名称*,分类*,发行方*,封面链接,售价(元)*,市场价(元),发行量*,详情,可转赠(是/否),发售时间,发售结束时间"
            template-demo="星辰大海·首发,数字艺术,优码云,,128,168,1000,藏品详情文本,是,2026-12-01 10:00,2026-12-31 23:59"
            template-name="藏品导入模板.csv"
            tips="分类需已存在（按名称匹配）；售价为元；发售时间格式 2026-12-01 10:00（可空）；导入后藏品为「未发售」状态，需在列表中手动开售"
            @success="() => baTable.getData()"
        />
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/collection'
import PopupForm from './popupForm.vue'
import ImportDialog from '../components/importDialog.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/collection',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')
const importRef = useTemplateRef<InstanceType<typeof ImportDialog>>('importRef')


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
            prop: 'series.name',
            label: '系列',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'name',
            label: '藏品名称',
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
            prop: 'creator',
            label: '创作者',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'price',
            label: '售价',
            align: 'center',
            operator: 'RANGE'
        },
{
            prop: 'stock',
            label: '库存',
            align: 'center'
        },
{
            prop: 'pool',
            label: '库存池',
            align: 'center',
            render: 'customTemplate',
            customTemplate: (row: TableRow) => {
                const p = (row.pool || {}) as Record<string, number>
                const remain = Number(p.remain ?? row.stock ?? 0)
                const parts = [`空投 ${p.airdropped ?? 0}`, `盲盒 ${p.bbin ?? 0}`]
                if (Number(p.destroyed ?? 0) > 0) parts.push(`销毁 ${p.destroyed}`)
                if (Number(p.recycled ?? 0) > 0) parts.push(`回收 ${p.recycled}`)
                return (
                    '<div class="pool-main">' + remain.toLocaleString() + '</div>' +
                    '<div class="pool-sub">空投 ' + (p.airdropped ?? 0) + ' · 盲盒 ' + (p.bbin ?? 0) + '</div>'
                )
            }
        },
{
            prop: 'pre_rule_type',
            label: '优先购',
            align: 'center',
            render: 'customTemplate',
            customTemplate: (row: TableRow) => {
                const t = Number(row.pre_rule_type ?? 0)
                if (!t) return '<span class="pool-sub">不启用</span>'
                const mode = t === 1 ? '持有指定藏品' : '白名单用户'
                const act = row.pre_active
                    ? '<span class="pre-active">优先购中</span>'
                    : '<span class="pre-idle">优先购</span>'
                return act + '<div class="pool-sub">' + mode + '</div>'
            }
        },
{
            prop: 'minted_count',
            label: '已铸造',
            align: 'center'
        },
{
            prop: 'sold_count',
            label: '已售数量',
            align: 'center',
            sortable: 'custom'
        },
{
            prop: 'sale_status',
            label: '发售状态',
            align: 'center',
            render: 'tag',
            custom: { not_started: 'info', on_sale: 'success', ended: 'warning', sold_out: 'danger' },
            replaceValue: { not_started: '未开始', on_sale: '发售中', ended: '已结束', sold_out: '已售罄' },
            operator: '='
        },
{
            prop: 'start_time',
            label: '发售开始',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'end_time',
            label: '发售结束',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
{
            prop: 'pre_sale_time',
            label: '优先购开始',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            width: 160
        },
{
            prop: 'pre_rule_type',
            label: '优先购资格',
            align: 'center',
            render: 'tag',
            custom: { '0': 'info', '1': 'warning', '2': 'success' },
            replaceValue: { '0': '不启用', '1': '持有指定藏品', '2': '白名单用户' },
            operator: '='
        },
{
            prop: 'is_recommend',
            label: '推荐',
            align: 'center',
            render: 'switch',
            operator: '=',
            sortable: 'custom'
        },
{
            prop: 'consign_open',
            label: '允许寄售',
            align: 'center',
            render: 'switch',
            operator: '=',
            sortable: 'custom'
        },
{
            prop: 'consign_price_min',
            label: '寄售限价下限',
            align: 'center'
        },
{
            prop: 'consign_price_max',
            label: '寄售限价上限',
            align: 'center'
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
                width: '454',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['weigh-sort', 'edit', 'delete']),
                    {
                                    render: 'tipButton',
                                    name: 'onsale',
                                    icon: 'Store',
                                    title: '发售 / 售罄后重新开售',
                                    text: '发售',
                                    type: 'primary',
                                    class: 'table-row-onsale',
                                    display: (row: TableRow) => row.sale_status == 'not_started' || row.sale_status == 'sold_out',
                                    click: (row: TableRow) => {
                                    baTable.api.postData('onsale', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'offline',
                                    icon: 'PackageX',
                                    title: '下架',
                                    text: '下架',
                                    type: 'warning',
                                    class: 'table-row-offline',
                                    display: (row: TableRow) => row.sale_status == 'on_sale' || row.sale_status == 'sold_out',
                                    click: (row: TableRow) => {
                                    baTable.api.postData('offline', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'soldout',
                                    icon: 'CircleX',
                                    title: '停止发售（C 端显示已售罄，可重新开售）',
                                    text: '停止发售',
                                    type: 'danger',
                                    class: 'table-row-soldout',
                                    display: (row: TableRow) => row.sale_status == 'on_sale',
                                    click: (row: TableRow) => {
                                    baTable.api.postData('soldout', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
                                }
                                },
                    {
                                    render: 'tipButton',
                                    name: 'mint',
                                    icon: 'Coins',
                                    title: '铸造',
                                    text: '铸造',
                                    type: 'success',
                                    class: 'table-row-mint',
                                    display: (row: TableRow) => row.token_id == '' || !row.token_id,
                                    click: (row: TableRow) => {
                                    baTable.api.postData('mint', { ids: [row.id] }).then(() => {
                                        baTable.getData()
                                    })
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
                price: 0,
                original_price: 0,
                stock: 0,
                max_per_user: 0,
                chain_id: 0,
                sale_status: 'not_started',
                is_recommend: 0,
                consign_open: 0,
                consign_price_min: 0,
                consign_price_max: 0,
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

<style lang="scss">
/* 库存池/优先购列（customTemplate v-html 注入，需全局样式；颜色全部走 Element Token 变量） */
.pool-main {
    font-weight: 600;
    color: var(--el-text-color-primary);
}
.pool-sub {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.pre-active {
    font-weight: 600;
    color: var(--el-color-warning);
}
.pre-idle {
    color: var(--el-color-primary);
}
</style>
