<template>
    <div class="default-main">
        <el-card shadow="never" class="mb15">
            <div class="filter-bar">
                <el-select v-model="query.status" style="width: 120px" @change="loadData(true)">
                    <el-option label="全部状态" :value="-1" />
                    <el-option label="在售" :value="1" />
                    <el-option label="停售" :value="0" />
                </el-select>
                <el-input
                    v-model="query.keyword"
                    placeholder="盲盒名称"
                    clearable
                    style="width: 200px"
                    @keyup.enter="loadData(true)"
                    @clear="loadData(true)"
                />
                <el-button type="primary" @click="loadData(true)">查询</el-button>
                <span class="filter-tip">
                    按份销售，开启后按概率随机产出藏品；概率 0.0001~100（4 位小数），总和必须等于 100%；开盒时校验奖品库存，不足自动降级为空盒并记录异常
                </span>
                <el-button type="primary" @click="openForm()">创建盲盒</el-button>
            </div>

            <el-table :data="list" v-loading="loading" border stripe>
                <el-table-column prop="id" label="ID" width="60" align="center" />
                <el-table-column label="盲盒" min-width="160" align="center">
                    <template #default="{ row }">
                        <div class="cell-main">{{ row.name }}</div>
                    </template>
                </el-table-column>
                <el-table-column label="售价(元)" width="100" align="center">
                    <template #default="{ row }">{{ row.price }}</template>
                </el-table-column>
                <el-table-column prop="total_supply" label="发行总量" width="90" align="center" />
                <el-table-column label="已售" width="110" align="center">
                    <template #default="{ row }">
                        {{ row.sold_count }}
                        <div class="cell-sub">已空投 {{ row.airdropped }}</div>
                    </template>
                </el-table-column>
                <el-table-column prop="remaining" label="剩余可投" width="90" align="center" />
                <el-table-column label="奖品池" min-width="220">
                    <template #default="{ row }">
                        <template v-if="row.prizes.length">
                            <el-tag v-for="(p, i) in row.prizes" :key="i" size="small" class="prize-tag" type="info">
                                {{ p.name }} {{ p.probability }}%
                            </el-tag>
                        </template>
                        <el-tag v-else type="warning" size="small">奖池未配置</el-tag>
                    </template>
                </el-table-column>
                <el-table-column label="状态" width="80" align="center">
                    <template #default="{ row }">
                        <el-tag :type="row.status === 1 ? 'success' : 'info'" size="small">{{ row.status_text }}</el-tag>
                    </template>
                </el-table-column>
                <el-table-column label="操作" width="240" align="center" fixed="right">
                    <template #default="{ row }">
                        <el-button type="primary" size="small" link @click="openForm(row)">配置</el-button>
                        <el-button :type="row.status === 1 ? 'danger' : 'success'" size="small" link @click="onToggle(row)">
                            {{ row.status === 1 ? '停售' : '上架' }}
                        </el-button>
                        <el-button type="primary" size="small" link @click="openRecords(row)">开盒记录</el-button>
                        <el-button type="warning" size="small" link :disabled="row.status !== 1" @click="openDrawer(row)">代开盒</el-button>
                    </template>
                </el-table-column>
            </el-table>
            <div class="pager">
                <el-pagination v-model:current-page="page" :page-size="limit" :total="total" layout="total, prev, pager, next" @current-change="loadData()" />
            </div>
        </el-card>

        <!-- 创建/配置盲盒 -->
        <el-dialog v-model="formVisible" :title="form.id ? '配置盲盒' : '创建盲盒'" width="680px" destroy-on-close :close-on-click-modal="false">
            <el-form ref="formRef" :model="form" :rules="rules" label-width="110px">
                <el-form-item label="盲盒名称" prop="name">
                    <el-input v-model="form.name" placeholder="如：国风幸运福袋" maxlength="100" />
                </el-form-item>
                <el-form-item label="售价（元）" prop="price">
                    <el-input-number v-model="form.price" :min="0.01" :precision="2" :step="1" />
                </el-form-item>
                <el-form-item label="发行总量" prop="total_supply">
                    <el-input-number v-model="form.total_supply" :min="1" :step="100" />
                </el-form-item>
                <el-form-item label="每人限购" prop="limit_per_user">
                    <el-input-number v-model="form.limit_per_user" :min="1" :max="999" />
                </el-form-item>
                <el-form-item label="描述">
                    <el-input v-model="form.description" maxlength="500" />
                </el-form-item>
                <el-form-item label="玩法规则">
                    <el-input v-model="form.rule_text" type="textarea" :rows="3" maxlength="2000" placeholder="开盒规则说明" />
                </el-form-item>
                <el-form-item label="奖品池" prop="prizes">
                    <div class="prize-rows">
                        <div v-for="(p, i) in form.prizes" :key="i" class="prize-row">
                            <el-select v-model="p.collection_id" filterable placeholder="请选择藏品" style="flex: 2">
                                <el-option
                                    v-for="c in collectionOptions"
                                    :key="c.id"
                                    :label="c.name + '（库存 ' + c.stock + '）'"
                                    :value="c.id"
                                />
                            </el-select>
                            <el-input-number v-model="p.probability" :min="0.0001" :max="100" :precision="4" :step="1" :controls="false" placeholder="概率%" style="flex: 1" />
                            <el-input-number v-model="p.quantity" :min="1" :step="10" :controls="false" placeholder="投放量" style="flex: 1" />
                            <el-button type="danger" size="small" @click="removePrize(i)">移除</el-button>
                        </div>
                        <div class="prize-actions">
                            <el-button size="small" @click="addPrize">添加奖品</el-button>
                            <span class="prize-sum" :class="{ ok: probSumOk }">
                                当前合计：{{ probSumText }}{{ probSumOk ? '（合规）' : '（须等于 100%）' }}
                            </span>
                        </div>
                    </div>
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="formVisible = false">取消</el-button>
                <el-button type="primary" :loading="saving" @click="onSave">保存</el-button>
            </template>
        </el-dialog>

        <!-- 开盒记录抽屉 -->
        <el-drawer v-model="recordsVisible" :title="recordsBox ? recordsBox.name + ' · 开盒记录' : '开盒记录'" size="640px">
            <el-table :data="recordList" v-loading="recordLoading" border size="small">
                <el-table-column label="用户" width="120" align="center">
                    <template #default="{ row }">{{ row.user_name || '用户#' + row.user_id }}</template>
                </el-table-column>
                <el-table-column label="开出藏品" min-width="150" align="center">
                    <template #default="{ row }">
                        <el-tag v-if="row.collection_id === 0" type="warning" size="small">{{ row.prize_name }}</el-tag>
                        <span v-else>{{ row.prize_name }}</span>
                    </template>
                </el-table-column>
                <el-table-column label="开盒时间" width="150" align="center">
                    <template #default="{ row }">{{ timeFormat(row.createtime) }}</template>
                </el-table-column>
            </el-table>
            <div class="pager">
                <el-pagination
                    v-model:current-page="recordPage"
                    :page-size="recordLimit"
                    :total="recordTotal"
                    layout="total, prev, pager, next"
                    @current-change="loadRecords()"
                />
            </div>
        </el-drawer>

        <!-- 代开盒 -->
        <el-dialog v-model="openVisible" title="代开盒（购买 1 份并立即开盒）" width="480px" destroy-on-close :close-on-click-modal="false">
            <el-alert type="warning" :closable="false" class="mb15"
                title="开盒立即生效：按概率抽取奖品并发放持仓；奖品库存不足自动降级为空盒" />
            <el-form label-width="90px">
                <el-form-item label="开盒用户">
                    <el-select v-model="openPickForm.user_id" filterable remote :remote-method="searchUsers" placeholder="搜索昵称/ID" style="width: 100%">
                        <el-option v-for="u in userOptions" :key="u.id" :label="'#' + u.id + ' ' + u.nickname" :value="u.id" />
                    </el-select>
                </el-form-item>
                <el-form-item label="开盒方式">
                    <el-checkbox v-model="openPickForm.use_airdrop">优先使用空投资格（若有，不占用剩余可投）</el-checkbox>
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="openVisible = false">取消</el-button>
                <el-button type="primary" :loading="opening" @click="onOpen">执行开盒</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { FormItemRule } from 'element-plus'
import { buildValidatorData } from '/@/utils/validate'
import createAxios from '/@/utils/axios'
import { timeFormat } from '/@/utils/common'
import { blindboxList, blindboxSave, blindboxToggle, blindboxRecords, blindboxOpen, searchUsers } from '/@/api/backend/nft/blindbox'

defineOptions({
    name: 'nft/blindbox',
})

const loading = ref(false)
const list = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const limit = 15
const query = reactive({ status: -1, keyword: '' })

/* 表单 */
const formVisible = ref(false)
const saving = ref(false)
const formRef = ref()
const form = reactive({
    id: 0,
    name: '',
    price: 1,
    total_supply: 100,
    limit_per_user: 1,
    description: '',
    rule_text: '',
    prizes: [] as { collection_id: number; probability: number; quantity: number }[],
})
const collectionOptions = ref<any[]>([])
const userOptions = ref<any[]>([])

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    name: [buildValidatorData({ name: 'required', title: '盲盒名称' })],
    price: [buildValidatorData({ name: 'required', title: '售价' })],
    total_supply: [buildValidatorData({ name: 'required', title: '发行总量' })],
})

const probSum = computed(() => form.prizes.reduce((s, p) => s + (p.probability || 0), 0))
const probSumText = computed(() => probSum.value.toFixed(4) + '%')
const probSumOk = computed(() => Math.abs(probSum.value - 100) < 0.00005)

const loadData = (resetPage = false) => {
    if (resetPage) page.value = 1
    loading.value = true
    blindboxList({ status: query.status, keyword: query.keyword, page: page.value, limit })
        .then((res: any) => {
            list.value = res.data.list
            total.value = res.data.total
        })
        .finally(() => (loading.value = false))
}

const loadCollections = () => {
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { limit: 100 } }).then((res: any) => {
        collectionOptions.value = res.data.list
    })
}

const addPrize = () => {
    form.prizes.push({ collection_id: 0, probability: 0, quantity: 1 })
}

const removePrize = (i: number) => {
    form.prizes.splice(i, 1)
}

const openForm = (row?: any) => {
    loadCollections()
    if (row) {
        form.id = row.id
        form.name = row.name
        form.price = Number(row.price)
        form.total_supply = row.total_supply
        form.limit_per_user = row.limit_per_user
        form.description = row.description || ''
        form.rule_text = row.rule_text || ''
        form.prizes = (row.prizes || []).map((p: any) => ({
            collection_id: p.collection_id,
            probability: Number(p.probability),
            quantity: p.quantity,
        }))
    } else {
        form.id = 0
        form.name = ''
        form.price = 1
        form.total_supply = 100
        form.limit_per_user = 1
        form.description = ''
        form.rule_text = ''
        form.prizes = []
    }
    formVisible.value = true
}

const onSave = () => {
    formRef.value.validate((valid: boolean) => {
        if (!valid) return
        if (!form.prizes.length) {
            ElMessage.warning('请至少配置一个奖品')
            return
        }
        if (form.prizes.some((p) => !p.collection_id)) {
            ElMessage.warning('奖池中有行未选择藏品')
            return
        }
        if (!probSumOk.value) {
            ElMessage.warning('概率总和必须等于 100%（当前 ' + probSumText.value + '）')
            return
        }
        saving.value = true
        blindboxSave({
            id: form.id || undefined,
            name: form.name,
            price: form.price,
            total_supply: form.total_supply,
            limit_per_user: form.limit_per_user,
            description: form.description,
            rule_text: form.rule_text,
            prizes: form.prizes,
        })
            .then((res: any) => {
                ElMessage.success(res.msg || '保存成功')
                formVisible.value = false
                loadData()
            })
            .finally(() => (saving.value = false))
    })
}

const onToggle = (row: any) => {
    const toStatus = row.status === 1 ? 0 : 1
    const tip = toStatus === 1 ? '确认上架「' + row.name + '」？C 端即时开售' : '确认停售「' + row.name + '」？C 端立即下架'
    ElMessageBox.confirm(tip, '状态变更', { type: 'warning' }).then(() => {
        blindboxToggle(row.id, toStatus).then((res: any) => {
            ElMessage.success(res.msg || '操作成功')
            loadData()
        })
    })
}

/* 开盒记录抽屉 */
const recordsVisible = ref(false)
const recordsBox = ref<any>(null)
const recordList = ref<any[]>([])
const recordTotal = ref(0)
const recordPage = ref(1)
const recordLimit = 10
const recordLoading = ref(false)

const openRecords = (row: any) => {
    recordsBox.value = row
    recordPage.value = 1
    recordsVisible.value = true
    loadRecords()
}

const loadRecords = () => {
    recordLoading.value = true
    blindboxRecords({ box_id: recordsBox.value?.id, page: recordPage.value, limit: recordLimit })
        .then((res: any) => {
            recordList.value = res.data.list
            recordTotal.value = res.data.total
        })
        .finally(() => (recordLoading.value = false))
}

/* 代开盒 */
const openVisible = ref(false)
const opening = ref(false)
const openBoxRow = ref<any>(null)
const openPickForm = reactive({ user_id: 0, use_airdrop: true })

const openDrawer = (row: any) => {
    openBoxRow.value = row
    openPickForm.user_id = 0
    openPickForm.use_airdrop = true
    if (!userOptions.value.length) {
        // 预加载用户列表，同时保留输入远程搜索
        searchUsers('').then((res: any) => {
            userOptions.value = res.data.list
        })
    }
    openVisible.value = true
}

const onOpen = () => {
    if (!openPickForm.user_id) {
        ElMessage.warning('请选择开盒用户')
        return
    }
    ElMessageBox.confirm(
        '确认为该用户开盒「' + openBoxRow.value.name + '」吗？将按概率立即开出奖品并发放持仓。',
        '开盒确认',
        { type: 'warning' }
    ).then(() => {
        opening.value = true
        blindboxOpen({ box_id: openBoxRow.value.id, user_id: openPickForm.user_id, use_airdrop: openPickForm.use_airdrop ? 1 : 0 })
            .then((res: any) => {
                const d = res.data
                const prefix = openPickForm.use_airdrop ? '开盒完成（优先使用空投资格）：' : '开盒完成：'
                if (d.is_degraded) {
                    ElMessage.warning('开盒完成（降级空盒）：' + d.prize_name)
                } else {
                    ElMessage.success(prefix + '开出「' + d.prize_name + '」')
                }
                openVisible.value = false
                loadData()
            })
            .finally(() => (opening.value = false))
    })
}

onMounted(() => loadData())
</script>

<style scoped lang="scss">
.filter-bar {
    display: flex;
    gap: 10px;
    margin-bottom: 14px;
    align-items: center;
    flex-wrap: wrap;
}

.filter-tip {
    flex: 1;
    min-width: 200px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
    line-height: 1.5;
}

.cell-sub {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}

.prize-tag {
    margin: 2px 4px 2px 0;
}

.prize-rows {
    width: 100%;
}

.prize-row {
    display: flex;
    gap: 8px;
    margin-bottom: 8px;
    align-items: center;
}

.prize-actions {
    display: flex;
    gap: 10px;
    align-items: center;
}

.prize-sum {
    font-size: 12px;
    color: var(--el-color-danger);

    &.ok {
        color: var(--el-color-success);
    }
}

.pager {
    margin-top: 14px;
    display: flex;
    justify-content: flex-end;
}

.mb15 {
    margin-bottom: 15px;
}
</style>
