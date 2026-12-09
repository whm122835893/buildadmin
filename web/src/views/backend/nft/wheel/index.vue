<template>
    <div class="default-main wheel-page">
        <el-alert title="抽奖转盘：多场次活动，奖池按概率（万分比）+ 库存出奖；次数获取规则绑定到每个场次。与「抽签申购」相互独立。" type="info" show-icon :closable="false" class="page-alert" />

        <div class="toolbar">
            <el-button v-blur type="primary" @click="openForm()">新增活动</el-button>
            <el-input v-model="keyword" placeholder="搜索活动名称" clearable style="width: 220px" @keyup.enter="load(1)" />
            <el-button v-blur @click="load(1)">搜索</el-button>
        </div>

        <el-table :data="list" border stripe v-loading="loading">
            <el-table-column prop="id" label="ID" width="70" align="center" />
            <el-table-column prop="title" label="活动名称" min-width="160" />
            <el-table-column label="活动时间" align="center" width="320">
                <template #default="{ row }">{{ formatTime(row.start_time) }} ~ {{ formatTime(row.end_time) || '长期' }}</template>
            </el-table-column>
            <el-table-column prop="prize_count" label="奖品数" align="center" width="90" />
            <el-table-column prop="total_stock" label="奖池总库存" align="center" width="110" />
            <el-table-column label="状态" align="center" width="100">
                <template #default="{ row }">
                    <el-tag :type="row.status === 1 ? 'success' : 'info'" size="small">{{ row.status === 1 ? '已开启' : '已关闭' }}</el-tag>
                </template>
            </el-table-column>
            <el-table-column label="操作" align="center" width="340" fixed="right">
                <template #default="{ row }">
                    <el-button size="small" @click="openForm(row)">编辑</el-button>
                    <el-button size="small" type="success" @click="openPrizes(row)">奖池配置</el-button>
                    <el-button size="small" type="warning" @click="openDraw(row)">试抽</el-button>
                    <el-button size="small" type="danger" @click="doDelete(row)">删除</el-button>
                </template>
            </el-table-column>
        </el-table>
        <el-pagination layout="total, prev, pager, next" :total="total" :page-size="pageSize" :current-page="page" @current-change="load" style="margin-top: 12px; justify-content: flex-end" />

        <!-- 活动/次数规则表单 -->
        <el-dialog v-model="formVisible" :title="form.id ? '编辑抽奖活动' : '新增抽奖活动'" width="720px" destroy-on-close>
            <el-form label-width="150px">
                <el-form-item label="活动名称" required>
                    <el-input v-model="form.title" maxlength="50" style="width: 320px" />
                </el-form-item>
                <el-form-item label="开始时间">
                    <el-date-picker v-model="form.start_time" type="datetime" value-format="YYYY-MM-DD HH:mm:ss" placeholder="可空" />
                </el-form-item>
                <el-form-item label="结束时间">
                    <el-date-picker v-model="form.end_time" type="datetime" value-format="YYYY-MM-DD HH:mm:ss" placeholder="可空=长期" />
                </el-form-item>

                <el-divider content-position="left">次数获取规则</el-divider>
                <el-form-item label="每日签到赠送">
                    <el-switch v-model="rules.daily_free.enabled" />
                    <el-input-number v-model="rules.daily_free.num" :min="0" :max="99" :disabled="!rules.daily_free.enabled" style="margin-left: 12px" />
                    <span class="rule-tip">签到每日赠送次数</span>
                </el-form-item>
                <el-form-item label="新人注册赠送">
                    <el-switch v-model="rules.register.enabled" />
                    <el-input-number v-model="rules.register.num" :min="0" :max="99" :disabled="!rules.register.enabled" style="margin-left: 12px" />
                </el-form-item>
                <el-form-item label="持有指定藏品">
                    <el-switch v-model="rules.hold.enabled" />
                    <div v-if="rules.hold.enabled" class="items-box">
                        <div v-for="(it, idx) in rules.hold.items" :key="idx" class="item-row">
                            <el-select v-model="it.collection_id" filterable remote :remote-method="searchCollection" :loading="colLoading" placeholder="选择藏品" style="width: 220px">
                                <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                            </el-select>
                            <span>每件获得</span>
                            <el-input-number v-model="it.num" :min="1" :max="99" size="small" />
                            <el-button size="small" type="danger" text @click="rules.hold.items.splice(idx, 1)">删除</el-button>
                        </div>
                        <el-button size="small" @click="rules.hold.items.push({ collection_id: 0, num: 1 })">添加藏品</el-button>
                    </div>
                </el-form-item>
                <el-form-item label="邀请好友">
                    <el-switch v-model="rules.invite.enabled" />
                    <el-input-number v-model="rules.invite.num" :min="0" :max="99" :disabled="!rules.invite.enabled" style="margin-left: 12px" />
                    <span style="margin: 0 8px">每日上限</span>
                    <el-input-number v-model="rules.invite.daily_cap" :min="0" :max="999" :disabled="!rules.invite.enabled" />
                    <span class="rule-tip">0=不限制</span>
                </el-form-item>
                <el-form-item label="消耗指定藏品">
                    <el-switch v-model="rules.consume.enabled" />
                    <div v-if="rules.consume.enabled" class="items-box">
                        <div v-for="(it, idx) in rules.consume.items" :key="idx" class="item-row">
                            <el-select v-model="it.collection_id" filterable remote :remote-method="searchCollection" :loading="colLoading" placeholder="选择藏品" style="width: 220px">
                                <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                            </el-select>
                            <span>销毁每件获得</span>
                            <el-input-number v-model="it.num" :min="1" :max="99" size="small" />
                            <el-button size="small" type="danger" text @click="rules.consume.items.splice(idx, 1)">删除</el-button>
                        </div>
                        <el-button size="small" @click="rules.consume.items.push({ collection_id: 0, num: 1 })">添加藏品</el-button>
                    </div>
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="formVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="saving" @click="doSave">保存</el-button>
            </template>
        </el-dialog>

        <!-- 奖池配置 -->
        <el-dialog v-model="prizeVisible" :title="'奖池配置 - ' + prizeActivity?.title" width="900px" destroy-on-close>
            <el-table :data="prizes" border size="small">
                <el-table-column label="奖品名称" width="150">
                    <template #default="{ row }"><el-input v-model="row.name" size="small" /></template>
                </el-table-column>
                <el-table-column label="类型" width="140">
                    <template #default="{ row }">
                        <el-select v-model="row.type" size="small">
                            <el-option label="藏品" :value="1" />
                            <el-option label="抽奖次数" :value="2" />
                            <el-option label="谢谢参与" :value="3" />
                        </el-select>
                    </template>
                </el-table-column>
                <el-table-column label="藏品(类型=藏品)" width="190">
                    <template #default="{ row }">
                        <el-select v-if="row.type === 1" v-model="row.collection_id" size="small" filterable remote :remote-method="searchCollection" :loading="colLoading">
                            <el-option v-for="c in collectionOptions" :key="c.id" :label="c.name" :value="c.id" />
                        </el-select>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column label="次数(类型=次数)" width="120">
                    <template #default="{ row }">
                        <el-input-number v-if="row.type === 2" v-model="row.num" size="small" :min="1" controls-position="right" style="width: 100px" />
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column label="概率(万分比)" width="120">
                    <template #default="{ row }"><el-input-number v-model="row.probability" size="small" :min="0" :max="10000" controls-position="right" style="width: 100px" /></template>
                </el-table-column>
                <el-table-column label="库存" width="110">
                    <template #default="{ row }">
                        <el-input-number v-if="row.type !== 3" v-model="row.stock" size="small" :min="0" controls-position="right" style="width: 90px" />
                        <span v-else>-</span>
                    </template>
                </el-table-column>
                <el-table-column prop="sent" label="已发出" width="80" align="center" />
                <el-table-column label="操作" width="70" align="center">
                    <template #default="{ $index }">
                        <el-button size="small" type="danger" text @click="prizes.splice($index, 1)">删除</el-button>
                    </template>
                </el-table-column>
            </el-table>
            <div class="prize-foot">
                <el-button size="small" @click="addPrize">添加奖品</el-button>
                <span class="prob-sum">概率合计：{{ probSum }} / 10000</span>
            </div>
            <template #footer>
                <el-button @click="prizeVisible = false">取消</el-button>
                <el-button v-blur type="primary" :loading="prizeSaving" @click="savePrizeList">保存奖池</el-button>
            </template>
        </el-dialog>

        <!-- 试抽 -->
        <el-dialog v-model="drawVisible" :title="'试抽 - ' + drawActivity?.title" width="420px">
            <el-form label-width="90px">
                <el-form-item label="用户ID">
                    <el-input-number v-model="drawUserId" :min="1" style="width: 100%" />
                </el-form-item>
            </el-form>
            <el-alert v-if="drawResult" :title="drawResult" type="success" show-icon :closable="false" />
            <template #footer>
                <el-button @click="drawVisible = false">关闭</el-button>
                <el-button v-blur type="warning" :loading="drawing" @click="doDraw">抽一次</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { url } from '/@/api/backend/nft/wheel'
import { getPrizes, savePrizes, drawWheel } from '/@/api/backend/nft/wheel'
import createAxios from '/@/utils/axios'
import { ElMessage, ElMessageBox } from 'element-plus'

defineOptions({
    name: 'nft/wheel',
})

const formatTime = (ts: number | null | undefined) => {
    if (!ts) return ''
    const d = new Date(ts * 1000)
    const p = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}`
}

const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const pageSize = 10
const loading = ref(false)
const keyword = ref('')

const load = (p = 1) => {
    page.value = p
    loading.value = true
    createAxios({ url: url + 'index', method: 'get', params: { page: p, limit: pageSize, keyword: keyword.value } })
        .then((res) => {
            list.value = res.data.list || []
            total.value = res.data.total || 0
        })
        .finally(() => {
            loading.value = false
        })
}

// ---- 活动表单 ----
const formVisible = ref(false)
const saving = ref(false)
const form = reactive({ id: 0, title: '', status: 0, start_time: '', end_time: '' })
const rules = reactive({
    daily_free: { enabled: false, num: 1 },
    register: { enabled: false, num: 1 },
    hold: { enabled: false, items: [{ collection_id: 0, num: 1 }] },
    invite: { enabled: false, num: 1, daily_cap: 0 },
    consume: { enabled: false, items: [{ collection_id: 0, num: 1 }] },
})

const openForm = (row?: any) => {
    form.id = row?.id || 0
    form.title = row?.title || ''
    form.status = row?.status || 0
    form.start_time = row?.start_time ? formatTime(row.start_time) + ':00' : ''
    form.end_time = row?.end_time ? formatTime(row.end_time) + ':00' : ''
    const r = row?.chance_rules || {}
    rules.daily_free = { enabled: !!(r.daily_free?.enabled), num: r.daily_free?.num || 1 }
    rules.register = { enabled: !!(r.register?.enabled), num: r.register?.num || 1 }
    rules.hold = { enabled: !!(r.hold?.enabled), items: r.hold?.items?.length ? r.hold.items.map((i: any) => ({ ...i })) : [{ collection_id: 0, num: 1 }] }
    rules.invite = { enabled: !!(r.invite?.enabled), num: r.invite?.num || 1, daily_cap: r.invite?.daily_cap || 0 }
    rules.consume = { enabled: !!(r.consume?.enabled), items: r.consume?.items?.length ? r.consume.items.map((i: any) => ({ ...i })) : [{ collection_id: 0, num: 1 }] }
    formVisible.value = true
}

const doSave = () => {
    saving.value = true
    createAxios({
        url: url + 'save' + (form.id ? '?id=' + form.id : ''),
        method: 'post',
        data: {
            title: form.title,
            status: form.status,
            start_time: form.start_time,
            end_time: form.end_time,
            chance_rules: {
                daily_free: rules.daily_free,
                register: rules.register,
                hold: rules.hold,
                invite: rules.invite,
                consume: rules.consume,
            },
        },
    })
        .then(() => {
            formVisible.value = false
            load(page.value)
        })
        .finally(() => {
            saving.value = false
        })
}

const doDelete = (row: any) => {
    ElMessageBox.confirm('删除活动将级联删除奖池与次数流水（保留中奖记录），确定删除吗？', '删除活动', { type: 'warning' }).then(() => {
        createAxios({ url: url + 'del', method: 'post', data: { ids: [row.id] } }).then(() => load(page.value))
    })
}

// ---- 奖池 ----
const prizeVisible = ref(false)
const prizeSaving = ref(false)
const prizeActivity = ref<any>(null)
const prizes = ref<any[]>([])

const openPrizes = (row: any) => {
    prizeActivity.value = row
    getPrizes(row.id).then((res) => {
        prizes.value = (res.data.list || []).map((p: any) => ({ ...p }))
        prizeVisible.value = true
    })
}

const addPrize = () => {
    prizes.value.push({ name: '', type: 1, collection_id: 0, num: 1, probability: 0, stock: 0, sent: 0 })
}

const probSum = computed(() => prizes.value.reduce((s, p) => s + (Number(p.probability) || 0), 0))

const savePrizeList = () => {
    if (!prizeActivity.value) return
    prizeSaving.value = true
    savePrizes(prizeActivity.value.id, prizes.value)
        .then(() => {
            prizeVisible.value = false
            load(page.value)
        })
        .finally(() => {
            prizeSaving.value = false
        })
}

// ---- 试抽 ----
const drawVisible = ref(false)
const drawActivity = ref<any>(null)
const drawUserId = ref(1)
const drawing = ref(false)
const drawResult = ref('')

const openDraw = (row: any) => {
    drawActivity.value = row
    drawResult.value = ''
    drawVisible.value = true
}

const doDraw = () => {
    if (!drawActivity.value) return
    drawing.value = true
    drawWheel(drawUserId.value, drawActivity.value.id)
        .then((res) => {
            drawResult.value = res.msg
            load(page.value)
        })
        .finally(() => {
            drawing.value = false
        })
}

// ---- 藏品远程搜索 ----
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

onMounted(() => {
    load(1)
    searchCollection('')
})
</script>

<style scoped lang="scss">
.page-alert {
    margin-bottom: 16px;
}
.toolbar {
    display: flex;
    gap: 10px;
    margin-bottom: 12px;
}
.rule-tip {
    margin-left: 8px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.items-box {
    display: flex;
    flex-direction: column;
    gap: 6px;
    .item-row {
        display: flex;
        align-items: center;
        gap: 8px;
    }
}
.prize-foot {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 10px;
    .prob-sum {
        font-size: 13px;
        color: var(--el-text-color-secondary);
    }
}
</style>
