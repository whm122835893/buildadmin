<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 上链统计 -->
        <div class="chain-stat-row">
            <div class="chain-stat-card pending">
                <span class="num">{{ stat.pending }}</span>
                <span class="label">待上链</span>
            </div>
            <div class="chain-stat-card ok">
                <span class="num">{{ stat.success }}</span>
                <span class="label">已上链</span>
            </div>
            <div class="chain-stat-card fail">
                <span class="num">{{ stat.fail }}</span>
                <span class="label">上链失败</span>
            </div>
            <div class="chain-stat-card total">
                <span class="num">{{ stat.pending + stat.success + stat.fail }}</span>
                <span class="label">总记录</span>
            </div>
            <el-tag class="enabled-tag" :type="config.chain_enabled === '1' ? 'success' : 'info'" effect="dark">
                上链开关：{{ config.chain_enabled === '1' ? '开启' : '关闭' }}{{ config.chain_name ? ' · ' + config.chain_name : '' }}{{ config.chain_net ? ' · ' + (config.chain_net === 'main' ? '主网' : '测试网') : '' }}
            </el-tag>
        </div>

        <!-- 链配置卡片 -->
        <el-card shadow="hover" class="chain-cfg-card">
            <template #header>
                <div class="cfg-head">
                    <span class="card-title">链配置</span>
                    <el-button size="small" link type="primary" @click="loadConfig">刷新</el-button>
                </div>
            </template>
            <el-form inline label-width="110px">
                <el-form-item label="上链开关">
                    <el-switch v-model="config.chain_enabled" active-value="1" inactive-value="0" active-text="业务单据生成上链记录" />
                </el-form-item>
                <el-form-item label="链名称">
                    <el-input v-model="config.chain_name" placeholder="如:长安链/FabricBFT/BSN" style="width: 200px" />
                </el-form-item>
                <el-form-item label="网络环境">
                    <el-select v-model="config.chain_net" style="width: 120px">
                        <el-option label="主网" value="main" />
                        <el-option label="测试网" value="test" />
                    </el-select>
                </el-form-item>
                <el-form-item>
                    <el-button type="primary" :loading="cfgSaving" @click="saveConfig">保存配置</el-button>
                </el-form-item>
            </el-form>
            <el-form inline label-width="110px">
                <el-form-item label="RPC 地址">
                    <el-input v-model="config.chain_rpc" placeholder="节点 RPC 地址（可空）" style="width: 260px" />
                </el-form-item>
                <el-form-item label="合约/链码">
                    <el-input v-model="config.chain_contract" placeholder="合约地址/链码名称（可空）" style="width: 220px" />
                </el-form-item>
                <el-form-item label="浏览器地址">
                    <el-input v-model="config.chain_scan" placeholder="区块链浏览器地址（可空）" style="width: 220px" />
                </el-form-item>
                <el-form-item label="平台钱包">
                    <el-input v-model="config.chain_platform_wallet" placeholder="平台钱包地址（可空）" style="width: 220px" />
                </el-form-item>
            </el-form>
        </el-card>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: '哈希' })"
        >
            <el-button plain size="small" @click="openRecord">补录哈希</el-button>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <!-- 补录哈希弹窗 -->
        <el-dialog v-model="recordVisible" title="补录上链哈希" width="500px" :close-on-click-modal="false">
            <el-form label-width="110px">
                <el-form-item label="业务类型" required>
                    <el-select v-model="recordForm.type" style="width: 220px">
                        <el-option v-for="(t, k) in bizTypes" :key="k" :label="t" :value="k" />
                    </el-select>
                </el-form-item>
                <el-form-item label="业务单据 ID" required>
                    <el-input-number v-model="recordForm.biz_id" :min="1" style="width: 220px" />
                </el-form-item>
                <el-form-item label="交易哈希" required>
                    <el-input v-model="recordForm.tx_hash" placeholder="0x 开头的十六进制串" />
                </el-form-item>
                <el-form-item label="用户 / 藏品 ID">
                    <div style="display: flex; gap: 10px">
                        <el-input-number v-model="recordForm.user_id" :min="0" controls-position="right" />
                        <el-input-number v-model="recordForm.collection_id" :min="0" controls-position="right" />
                    </div>
                </el-form-item>
                <el-form-item label="区块高度">
                    <el-input-number v-model="recordForm.block_number" :min="0" style="width: 220px" />
                </el-form-item>
                <el-form-item label="备注">
                    <el-input v-model="recordForm.remark" maxlength="120" placeholder="默认「管理员补录」" />
                </el-form-item>
            </el-form>
            <div class="record-tip">同单据 + 哈希防重；补录记录直接标记为「已上链」。</div>
            <template #footer>
                <el-button @click="recordVisible = false">取消</el-button>
                <el-button type="primary" :loading="recordSaving" @click="submitRecord">补录</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url } from '/@/api/backend/nft/chain'
import createAxios from '/@/utils/axios'
import PopupForm from './popupForm.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'

defineOptions({
    name: 'nft/chain',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')

const stat = reactive({ pending: 0, success: 0, fail: 0 })
const config = reactive<Record<string, string>>({
    chain_enabled: '1',
    chain_name: '',
    chain_net: 'test',
    chain_rpc: '',
    chain_contract: '',
    chain_scan: '',
    chain_platform_wallet: '',
})
const cfgSaving = ref(false)
const recordVisible = ref(false)
const recordSaving = ref(false)
const recordForm = reactive({ type: 'transfer', biz_id: 1, tx_hash: '', user_id: 0, collection_id: 0, block_number: 0, remark: '' })
const bizTypes: Record<string, string> = {
    mint: '铸造',
    transfer: '转移',
    merge: '合成',
    burn: '销毁',
    airdrop: '空投',
    recycle: '回收',
    swap: '置换',
}

const loadStats = () => {
    createAxios({ url: url + 'stats' }).then((res: any) => {
        Object.assign(stat, res.data.stat || {})
    })
}

const loadConfig = () => {
    createAxios({ url: url + 'configRead' }).then((res: any) => {
        Object.assign(config, res.data.config || {})
    })
}

const saveConfig = () => {
    cfgSaving.value = true
    createAxios({ url: url + 'config', method: 'post', data: { data: { ...config } } })
        .then(() => loadConfig())
        .finally(() => (cfgSaving.value = false))
}

const openRecord = () => {
    recordForm.type = 'transfer'
    recordForm.biz_id = 1
    recordForm.tx_hash = ''
    recordForm.user_id = 0
    recordForm.collection_id = 0
    recordForm.block_number = 0
    recordForm.remark = ''
    recordVisible.value = true
}

const submitRecord = () => {
    if (!recordForm.tx_hash) return
    recordSaving.value = true
    createAxios({ url: url + 'record', method: 'post', data: { ...recordForm } })
        .then(() => {
            recordVisible.value = false
            baTable.getData()
            loadStats()
        })
        .finally(() => (recordSaving.value = false))
}

const baTable = new baTableClass(
    new baTableApi(url),
    {
        column: [
            { prop: 'id', label: 'ID', align: 'center', operator: '=', width: 70 },
            {
                prop: 'type',
                label: '类型',
                align: 'center',
                render: 'tag',
                custom: { mint: 'primary', transfer: 'info', merge: 'warning', burn: 'danger', airdrop: 'success', recycle: 'info', swap: 'warning' },
                replaceValue: { mint: '铸造', transfer: '转移', merge: '合成', burn: '销毁', airdrop: '空投', recycle: '回收', swap: '置换' },
                operator: '=',
            },
            { prop: 'biz_id', label: '单据ID', align: 'center', operator: '=' },
            { prop: 'collection_id', label: '藏品ID', align: 'center', operator: '=' },
            { prop: 'user_id', label: '用户ID', align: 'center', operator: '=' },
            { prop: 'token_id', label: 'TokenID', align: 'center', operator: 'LIKE' },
            { prop: 'contract_address', label: '合约地址', align: 'center', operator: 'LIKE' },
            { prop: 'tx_hash', label: '交易哈希', align: 'center', operator: 'LIKE' },
            { prop: 'block_number', label: '区块高度', align: 'center' },
            {
                prop: 'status',
                label: '状态',
                align: 'center',
                render: 'tag',
                custom: { pending: 'info', success: 'success', fail: 'danger' },
                replaceValue: { pending: '待确认', success: '成功', fail: '失败' },
                operator: '=',
            },
            { prop: 'createtime', label: '创建时间', align: 'center', render: 'datetime', operator: 'RANGE', sortable: 'custom', width: 160 },
            {
                label: '操作',
                align: 'center',
                width: '178',
                render: 'buttons',
                buttons: [
                    {
                        render: 'tipButton',
                        name: 'retry',
                        icon: 'RefreshCw',
                        title: '重试上链',
                        text: '重试上链',
                        type: 'warning',
                        class: 'table-row-retry',
                        display: (row: TableRow) => row.status == 'fail',
                        click: (row: TableRow) => {
                            baTable.api.postData('retry', { ids: [row.id] }).then(() => {
                                baTable.getData()
                                loadStats()
                            })
                        },
                    },
                ],
                operator: false,
            },
        ],
        dblClickNotEditColumn: [undefined],
    },
    {
        defaultItems: {
            type: 'mint',
            collection_id: 0,
            user_id: 0,
            block_number: 0,
            status: 'pending',
        },
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
    loadStats()
    loadConfig()
})
</script>

<style scoped lang="scss">
.chain-stat-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    flex-wrap: wrap;
    .chain-stat-card {
        min-width: 110px;
        padding: 10px 16px;
        border-radius: var(--el-border-radius-base);
        display: flex;
        flex-direction: column;
        gap: 2px;
        .num {
            font-size: 20px;
            font-weight: 700;
        }
        .label {
            font-size: 12px;
            color: var(--el-text-color-secondary);
        }
        &.pending .num { color: var(--el-color-info); }
        &.ok .num { color: var(--el-color-success); }
        &.fail .num { color: var(--el-color-danger); }
        &.total .num { color: var(--el-color-primary); }
    }
    .enabled-tag {
        margin-left: auto;
    }
}
.chain-cfg-card {
    margin-bottom: 12px;
    .card-title {
        font-size: 15px;
        font-weight: 600;
    }
    .cfg-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
}
.record-tip {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
</style>
