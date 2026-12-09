<template>
    <el-dialog v-model="visible" :title="title" width="520px" :close-on-click-modal="false">
        <div class="import-steps">
            <div class="step-label">
                第一步：下载模板并按列填写
                <el-button size="small" @click="downloadTemplate">下载模板</el-button>
            </div>
            <div class="step-label">第二步：选择填好的表格文件</div>
            <input type="file" class="import-file" accept=".xlsx,.csv" @change="(e: any) => (file = e.target.files?.[0] || null)" />
            <div class="step-tip">{{ tips }}</div>
            <div v-if="result" class="import-result">
                <div><b>{{ result.success }}</b> 条成功，<b>{{ result.fail }}</b> 条失败</div>
                <div v-for="(er, i) in result.errors" :key="i" class="err-line">{{ er }}</div>
            </div>
        </div>
        <template #footer>
            <el-button @click="visible = false">关闭</el-button>
            <el-button type="primary" :disabled="!file" :loading="importing" @click="submitImport">
                {{ importing ? '导入中…' : '开始导入' }}
            </el-button>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import createAxios from '/@/utils/axios'

const props = defineProps<{
    title: string
    apiBase: string
    templateHeader: string
    templateDemo: string
    templateName: string
    tips: string
}>()

const emit = defineEmits<{
    (e: 'success'): void
}>()

const visible = ref(false)
const file = ref<File | null>(null)
const importing = ref(false)
const result = ref<{ success: number; fail: number; errors: string[] } | null>(null)

const open = () => {
    file.value = null
    result.value = null
    visible.value = true
}

const downloadTemplate = () => {
    const blob = new Blob(['\uFEFF' + props.templateHeader + '\n' + props.templateDemo + '\n'], { type: 'text/csv;charset=utf-8' })
    const a = document.createElement('a')
    a.href = URL.createObjectURL(blob)
    a.download = props.templateName
    a.click()
    URL.revokeObjectURL(a.href)
}

const submitImport = () => {
    if (!file.value) return
    const fd = new FormData()
    fd.append('file', file.value)
    importing.value = true
    createAxios(
        {
            url: props.apiBase + 'import',
            method: 'post',
            data: fd,
            headers: { 'Content-Type': 'multipart/form-data' },
        },
        { showSuccessMessage: true }
    )
        .then((res: any) => {
            result.value = {
                success: res.data?.success ?? 0,
                fail: res.data?.fail ?? 0,
                errors: res.data?.errors ?? [],
            }
            emit('success')
        })
        .finally(() => (importing.value = false))
}

defineExpose({ open })
</script>

<style scoped lang="scss">
.import-steps {
    display: flex;
    flex-direction: column;
    gap: 10px;
    .step-label {
        display: flex;
        align-items: center;
        gap: 10px;
        font-size: 13px;
        color: var(--el-text-color-regular);
    }
    .import-file {
        font-size: 13px;
    }
    .step-tip {
        font-size: 12px;
        color: var(--el-text-color-secondary);
        line-height: 1.6;
    }
    .import-result {
        padding: 10px 12px;
        border-radius: var(--el-border-radius-base);
        background: var(--el-fill-color-light);
        font-size: 13px;
        .err-line {
            color: var(--el-color-danger);
            font-size: 12px;
            line-height: 1.7;
        }
    }
}
</style>
