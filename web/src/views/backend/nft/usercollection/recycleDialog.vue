<template>
    <el-dialog v-model="visible" :title="mode === 'sn' ? '按编号回收藏品' : '回收藏品'" width="560px" destroy-on-close>
        <el-alert type="warning" :closable="false" class="mb15">
            <p>回收为<b>软操作</b>：持仓记录保留并标记「已回收」，藏品回到库存池可再次发放（区别于销毁的永久减量）。</p>
            <p>寄售中（挂单/在售）、锁定、已销毁的持仓不可回收。请确认已按平台规则告知用户。</p>
        </el-alert>

        <!-- 按编号模式：先选藏品 → 粘贴编号 -->
        <el-form label-width="100px" v-if="mode === 'sn'">
            <el-form-item label="藏品范围" required>
                <el-select v-model="form.collection_id" filterable remote :remote-method="searchCollections" placeholder="搜索藏品名称" style="width: 100%">
                    <el-option v-for="c in collectionOptions" :key="c.id" :label="'#' + c.id + ' ' + c.name" :value="c.id" />
                </el-select>
            </el-form-item>
            <el-form-item label="回收编号" required>
                <el-input v-model="form.tokens" type="textarea" :rows="5" placeholder="粘贴编号，支持换行/逗号分隔（单次上限 500 条）" />
            </el-form-item>
        </el-form>

        <!-- 选中模式：展示回收对象 -->
        <div v-else class="mb15">
            <div class="recycle-preview-title">回收对象（{{ targets.length }} 件）</div>
            <div class="recycle-preview-list">
                <div v-for="t in targets" :key="t.id" class="recycle-preview-item">
                    <span class="mono">#{{ t.id }}</span>
                    <span class="flex1">{{ t.collection?.name || '藏品#' + t.collection_id }}</span>
                    <span class="sub">{{ t.user?.nickname || '用户#' + t.user_id }}</span>
                </div>
            </div>
        </div>

        <el-form label-width="100px">
            <el-form-item label="回收原因" required>
                <el-select v-model="form.reason" placeholder="请选择回收原因（必填，落审计日志）" style="width: 100%">
                    <el-option v-for="r in reasons" :key="r" :label="r" :value="r" />
                </el-select>
            </el-form-item>
            <el-form-item label="补充备注">
                <el-input v-model="form.note" placeholder="如：对应空投任务 #2 投错名单" />
            </el-form-item>
        </el-form>

        <template #footer>
            <el-button @click="visible = false">取消</el-button>
            <el-button type="danger" :loading="submitting" @click="onSubmit">确认回收</el-button>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue'
import { ElMessage } from 'element-plus'
import createAxios from '/@/utils/axios'
import { url } from '/@/api/backend/nft/usercollection'

const visible = ref(false)
const submitting = ref(false)
const mode = ref<'ids' | 'sn'>('ids')
const reasons = ref<string[]>([])
const collectionOptions = ref<any[]>([])
const targets = ref<any[]>([])
const form = reactive({
    ids: [] as number[],
    collection_id: 0,
    tokens: '',
    reason: '',
    note: '',
})

const loadReasons = () => {
    if (reasons.value.length) return
    createAxios({ url: url + 'recycleReasons', method: 'get' }).then((res: any) => {
        reasons.value = res.data.reasons || []
    })
}

const searchCollections = (kw: string) => {
    createAxios({ url: '/admin/nft.Collection/index', method: 'get', params: { page: 1, limit: 20, keyword: kw } }).then((res: any) => {
        collectionOptions.value = res.data.list || []
    })
}

const open = (m: 'ids' | 'sn', rows: any[] = []) => {
    mode.value = m
    targets.value = rows
    form.ids = rows.map((r) => r.id)
    form.collection_id = 0
    form.tokens = ''
    form.reason = ''
    form.note = ''
    loadReasons()
    if (m === 'sn') {
        collectionOptions.value = []
        searchCollections('')
    }
    visible.value = true
}

const onSubmit = () => {
    if (!form.reason) {
        ElMessage.warning('请选择回收原因')
        return
    }
    const data: any = { reason: form.reason, note: form.note }
    if (mode.value === 'sn') {
        if (!form.collection_id) {
            ElMessage.warning('请选择藏品范围')
            return
        }
        if (!form.tokens.trim()) {
            ElMessage.warning('请粘贴要回收的编号')
            return
        }
        data.collection_id = form.collection_id
        data.tokens = form.tokens
    } else {
        if (!form.ids.length) return
        data.ids = form.ids
    }
    submitting.value = true
    createAxios({ url: url + 'recycle', method: 'post', data })
        .then((res: any) => {
            ElMessage.success(res.msg || '回收完成')
            visible.value = false
            emits('recycled')
        })
        .finally(() => {
            submitting.value = false
        })
}

const emits = defineEmits(['recycled'])

defineExpose({
    open,
})
</script>

<style scoped lang="scss">
.recycle-preview-title {
    font-size: 13px;
    margin-bottom: 6px;
    color: var(--el-text-color-secondary);
}
.recycle-preview-list {
    max-height: 160px;
    overflow: auto;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 6px;
    padding: 6px 10px;
}
.recycle-preview-item {
    display: flex;
    gap: 8px;
    font-size: 13px;
    line-height: 1.8;
    .mono {
        min-width: 46px;
        font-family: monospace;
    }
    .flex1 {
        flex: 1;
    }
    .sub {
        color: var(--el-text-color-secondary);
    }
}
</style>
