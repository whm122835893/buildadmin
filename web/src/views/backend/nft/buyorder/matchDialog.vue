<template>
    <el-dialog v-model="visible" title="撮合成交（C2C 闭环）" width="600px" destroy-on-close :close-on-click-modal="false">
        <el-alert type="warning" :closable="false" class="mb15"
            title="成交即交割：买家按求购价扣款、卖家即时收款、持仓过户，双方钱包流水同步落账" />

        <el-descriptions :column="2" border class="mb15">
            <el-descriptions-item label="求购人">{{ order?.user?.nickname || '用户#' + order?.user_id }}</el-descriptions-item>
            <el-descriptions-item label="求购藏品">{{ order?.collection?.name || '-' }}</el-descriptions-item>
            <el-descriptions-item label="求购单价">{{ order?.price }} 元</el-descriptions-item>
            <el-descriptions-item label="买家余额">{{ buyerBalance }} 元</el-descriptions-item>
        </el-descriptions>

        <el-form label-width="100px">
            <el-form-item label="选择持仓">
                <el-select v-model="holdId" filterable placeholder="选择卖家的可用持仓" style="width: 100%" v-loading="holdLoading">
                    <el-option
                        v-for="h in holds"
                        :key="h.id"
                        :label="'持仓#' + h.id + ' · ' + (h.user?.nickname || '用户#' + h.user_id) + ' · ' + (h.collection?.name || '')"
                        :value="h.id"
                    />
                </el-select>
                <div class="form-tip">仅展示与求购藏品一致、状态可用的持仓</div>
            </el-form-item>
        </el-form>

        <template #footer>
            <el-button @click="visible = false">取消</el-button>
            <el-button type="primary" :loading="loading" @click="onMatch">确认成交</el-button>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import createAxios from '/@/utils/axios'

const props = defineProps<{
    modelValue: boolean
    order: any
}>()
const emit = defineEmits<{
    (e: 'update:modelValue', v: boolean): void
    (e: 'success'): void
}>()

const url = '/admin/nft.Buyorder/'

const visible = ref(props.modelValue)
watch(
    () => props.modelValue,
    (v) => {
        visible.value = v
        if (v) {
            holdId.value = 0
            loadBuyer()
            loadHolds()
        }
    }
)
watch(visible, (v) => emit('update:modelValue', v))

const holdId = ref(0)
const holds = ref<any[]>([])
const holdLoading = ref(false)
const buyerBalance = ref('-')
const loading = ref(false)

const loadBuyer = () => {
    buyerBalance.value = '-'
    if (!props.order?.user_id) return
    createAxios({ url: '/admin/nft.User/index', method: 'get', params: { limit: 1 } }).then(() => {
        // 余额从 order 数据取不到时由后端校验兜底；此处展示行内已有余额
        buyerBalance.value = props.order?.user?.balance ?? '-'
    })
}

const loadHolds = () => {
    holdLoading.value = true
    holds.value = []
    createAxios({
        url: '/admin/nft.Usercollection/index',
        method: 'get',
        params: { collection_id: props.order?.collection_id, status: 'normal', limit: 50 },
    })
        .then((res: any) => {
            holds.value = (res.data.list || []).filter((h: any) => h.user_id !== props.order?.user_id)
        })
        .finally(() => (holdLoading.value = false))
}

const onMatch = () => {
    if (!holdId.value) {
        ElMessage.warning('请选择要过户的持仓')
        return
    }
    ElMessageBox.confirm(
        '确认成交吗？买家将支付 ' + props.order?.price + ' 元，持仓立即过户且不可恢复。',
        '成交确认',
        { type: 'warning' }
    ).then(() => {
        loading.value = true
        createAxios({ url: url + 'match', method: 'post', data: { id: props.order.id, hold_id: holdId.value } })
            .then(() => {
                ElMessage.success('撮合成交完成：持仓已过户，双方钱包已动账')
                visible.value = false
                emit('success')
            })
            .finally(() => (loading.value = false))
    })
}
</script>

<style scoped lang="scss">
.form-tip {
    margin-left: 8px;
    color: var(--el-text-color-secondary);
    font-size: 12px;
}

.mb15 {
    margin-bottom: 15px;
}
</style>
