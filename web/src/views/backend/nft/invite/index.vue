<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <div class="nft-toolbar">
            <el-button v-blur type="primary" @click="configVisible = true">邀请奖励配置</el-button>
            <el-button v-blur type="success" @click="openRules">阶梯规则</el-button>
            <el-button v-blur type="warning" @click="grantLadder">按阶梯补发</el-button>
            <span class="toolbar-tip">基础积分 + 阶梯奖励（藏品/抽奖次数/优先购资格，按累计邀请人数命中）</span>
        </div>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: 'user_id' })"
        />

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 表单 -->
        <PopupForm />

        <el-dialog v-model="configVisible" title="邀请奖励配置" width="440px">
            <el-form label-width="140px">
                <FormItem label="邀请人奖励积分" type="number" v-model="config.inviter_score" />
                <FormItem label="被邀请人奖励积分" type="number" v-model="config.invitee_score" />
            </el-form>
            <template #footer>
                <el-button @click="configVisible = false">{{ t('Cancel') }}</el-button>
                <el-button v-blur type="primary" :loading="configSaving" @click="saveConfig">{{ t('Save') }}</el-button>
            </template>
        </el-dialog>

        <!-- 阶梯规则弹窗 -->
        <el-dialog v-model="rulesVisible" title="邀请阶梯奖励规则" width="880px" destroy-on-close>
            <el-alert title="按累计有效邀请人数命中对应阶梯；奖励类型：1=藏品、2=抽奖次数、3=优先购资格（需选目标藏品）。" type="info" show-icon :closable="false" style="margin-bottom: 12px" />
            <el-table :data="rules" border size="small">
                <el-table-column label="邀请人数门槛" width="130">
                    <template #default="{ row }"><el-input-number v-model="row.invite_num" size="small" :min="1" controls-position="right" style="width: 110px" /></template>
                </el-table-column>
                <el-table-column label="奖励类型" width="140">
                    <template #default="{ row }">
                        <el-select v-model="row.reward_type" size="small">
                            <el-option label="藏品" :value="1" />
                            <el-option label="抽奖次数" :value="2" />
                            <el-option label="优先购资格" :value="3" />
                        </el-select>
                    </template>
                </el-table-column>
                <el-table-column label="奖励藏品(类型=藏品)" width="190">
                    <template #default="{ row }">
                        <el-select v-if="row.reward_type === 1" v-model="row.collection_id" size="small" filterable remote :remote-method="searchCollection" :loading="colLoading">
                            <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                        </el-select>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column label="数量/次数" width="120">
                    <template #default="{ row }">
                        <el-input-number v-if="row.reward_type !== 1" v-model="row.reward_num" size="small" :min="1" controls-position="right" style="width: 100px" />
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column label="优先购目标藏品(类型=资格)" width="190">
                    <template #default="{ row }">
                        <el-select v-if="row.reward_type === 3" v-model="row.pre_collection_id" size="small" filterable remote :remote-method="searchCollection" :loading="colLoading">
                            <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                        </el-select>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column label="状态" width="100">
                    <template #default="{ row }">
                        <el-switch v-model="row.status" :active-value="1" :inactive-value="0" />
                    </template>
                </el-table-column>
                <el-table-column label="活动场次" width="170">
                    <template #default="{ row }">
                        <el-select v-model="row.activity_id" size="small" clearable placeholder="常驻默认场">
                            <el-option label="常驻默认场" :value="0" />
                            <el-option v-for="ses in sessionOptions" :key="ses.id" :label="ses.title + '（' + ses.state_text + '）'" :value="ses.id" />
                        </el-select>
                    </template>
                </el-table-column>
                <el-table-column label="操作" width="70" align="center">
                    <template #default="{ $index }"><el-button size="small" type="danger" text @click="rules.splice($index, 1)">删除</el-button></template>
                </el-table-column>
            </el-table>
            <div style="margin-top: 10px">
                <el-button size="small" @click="rules.push({ invite_num: 3, reward_type: 2, reward_num: 1, collection_id: 0, pre_collection_id: 0, status: 1, activity_id: 0 })">添加阶梯</el-button>
            </div>
            <template #footer>
                <el-button @click="rulesVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="rulesSaving" @click="saveRules">保存阶梯</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref, useTemplateRef } from 'vue'
import baTableClass from '/@/utils/baTable'
import { url, getConfig } from '/@/api/backend/nft/invite'
import PopupForm from './popupForm.vue'
import FormItem from '/@/components/formItem/index.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import { defaultOptButtons } from '/@/components/table'
import { baTableApi } from '/@/api/common'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import createAxios from '/@/utils/axios'
import type { TableRow } from '/@/types/common'

defineOptions({
    name: 'nft/invite',
})

const { t } = useI18n()
const tableRef = useTemplateRef('tableRef')
const router = useRouter()

const configVisible = ref(false)
const configSaving = ref(false)
const config = reactive({
    inviter_score: 100,
    invitee_score: 20,
})

const saveConfig = () => {
    configSaving.value = true
    baTable.api
        .postData('config', {
            inviter_score: config.inviter_score,
            invitee_score: config.invitee_score
        })
        .then(() => {
            configVisible.value = false
        })
        .finally(() => {
            configSaving.value = false
        })
}

// ---- 阶梯规则 ----
const sessionOptions = ref<any[]>([])
const loadSessionOptions = () => {
    createAxios({ url: '/admin/nft.Session/options', method: 'get', params: { type: 1 } }).then((res: any) => {
        sessionOptions.value = res.data.list || []
    })
}
const rulesVisible = ref(false)
const rulesSaving = ref(false)
const rules = ref<any[]>([])
const collectionOptions = ref<any[]>([])
const colLoading = ref(false)

const searchCollection = (query: string) => {
    colLoading.value = true
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { page: 1, limit: 20, keyword: query } })
        .then((res) => {
            collectionOptions.value = res.data.list || []
        })
        .finally(() => {
            colLoading.value = false
        })
}

const openRules = () => {
    createAxios({ url: url + 'rules', method: 'get' }).then((res) => {
        loadSessionOptions()
        rules.value = (res.data.list || []).map((r: any) => ({ ...r, activity_id: r.activity_id || 0 }))
        rulesVisible.value = true
    })
}

const saveRules = () => {
    rulesSaving.value = true
    baTable.api
        .postData('rules', { rules: rules.value })
        .then(() => {
            rulesVisible.value = false
            baTable.getData()
        })
        .finally(() => {
            rulesSaving.value = false
        })
}

const grantLadder = () => {
    baTable.api.postData('grant', {}).then(() => {
        baTable.getData()
    })
}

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
            prop: 'user.nickname',
            label: '邀请人',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'user.mobile',
            label: '邀请人手机',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'invitee.nickname',
            label: '被邀请人',
            align: 'center',
            operator: 'LIKE'
        },
{
            prop: 'score',
            label: '奖励积分',
            align: 'center'
        },
{
            prop: 'reward',
            label: '阶梯奖励快照',
            align: 'center',
            showOverflowTooltip: true
        },
{
            prop: 'status',
            label: '状态',
            align: 'center',
            render: 'tag',
            custom: { normal: 'success', invalid: 'info' },
            replaceValue: { normal: '有效', invalid: '无效' },
            operator: '='
        },
{
            prop: 'createtime',
            label: '邀请时间',
            align: 'center',
            render: 'datetime',
            operator: 'RANGE',
            sortable: 'custom',
            width: 160
        },
            {
                label: '操作',
                align: 'center',
                width: '178',
                render: 'buttons',
                buttons: [
                    {
                                    render: 'tipButton',
                                    name: 'ranking',
                                    icon: 'Trophy',
                                    title: '排行榜',
                                    text: '排行榜',
                                    type: 'info',
                                    class: 'table-row-ranking',
                                    click: (row: TableRow) => {
                                    router.push({ path: '/admin/nft/inviteRanking' })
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
                score: 0,
                status: 'normal'
        },
    }
)

provide('baTable', baTable)

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()

    getConfig().then((res) => {
        if (res.data && res.data.row) {
            Object.assign(config, res.data.row)
        }
    })
})
</script>

<style scoped lang="scss">
.nft-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    .toolbar-tip {
        font-size: 12px;
        color: var(--el-text-color-secondary);
    }
}
</style>
