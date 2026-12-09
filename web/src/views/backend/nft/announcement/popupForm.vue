<template>
    <!-- 对话框表单 -->
    <el-dialog
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :model-value="['Add', 'Edit'].includes(baTable.form.operate!)"
        @close="baTable.toggleForm"
    >
        <template #header>
            <div class="title" v-drag="['.ba-operate-dialog', '.el-dialog__header']" v-zoom="'.ba-operate-dialog'">
                {{ baTable.form.operate ? t(baTable.form.operate) : '' }}
            </div>
        </template>
        <el-scrollbar v-loading="baTable.form.loading" class="ba-table-form-scrollbar">
            <div
                class="ba-operate-form"
                :class="'ba-' + baTable.form.operate + '-form'"
                :style="config.layout.shrink ? '' : 'width: calc(100% - ' + baTable.form.labelWidth! / 2 + 'px)'"
            >
                <el-form
                    v-if="!baTable.form.loading"
                    ref="formRef"
                    @keyup.enter="baTable.onSubmit(formRef)"
                    :model="baTable.form.items"
                    :label-position="config.layout.shrink ? 'top' : 'right'"
                    :label-width="baTable.form.labelWidth + 'px'"
                    :rules="rules"
                >
                    <FormItem
                        :label="'标题'"
                        type="string"
                        v-model="baTable.form.items!.title"
                        prop="title"
                    />
                    <FormItem
                        :label="'内容'"
                        type="editor"
                        v-model="baTable.form.items!.content"
                        prop="content"
                    />
                    <FormItem
                        :label="'分类'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.category_id"
                        prop="category_id"
                        :input-attr="{ pk: 'id', field: 'title', remoteUrl: '/admin/nft.NoticeCategory/index' }"
                        :placeholder="'留空 = 未分类'"
                    />
                    <FormItem
                        :label="'类型'"
                        type="radio"
                        v-model="baTable.form.items!.type"
                        prop="type"
                        :input-attr="{ content: { 'notice': '公告', 'activity': '活动', 'update': '更新' } }"
                    />
                    <FormItem
                        :label="'置顶'"
                        type="switch"
                        v-model="baTable.form.items!.is_top"
                        prop="is_top"
                        :input-attr="{ activeValue: 1, inactiveValue: 0 }"
                    />
                    <FormItem
                        :label="'定时发布'"
                        type="datetime"
                        v-model="baTable.form.items!.publish_time"
                        prop="publish_time"
                        :placeholder="'留空 = 立即发布'"
                    />
                    <FormItem
                        :label="'权重'"
                        type="number"
                        v-model="baTable.form.items!.weigh"
                        prop="weigh"
                    />
                    <FormItem
                        :label="'状态'"
                        type="radio"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{ content: { 'normal': '正常', 'hidden': '隐藏' } }"
                    />
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div :style="'width: calc(100% - ' + baTable.form.labelWidth! / 1.8 + 'px)'">
                <el-button @click="baTable.toggleForm('')">{{ t('Cancel') }}</el-button>
                <el-button v-blur :loading="baTable.form.submitLoading" @click="baTable.onSubmit(formRef)" type="primary">
                    {{ baTable.form.operateIds && baTable.form.operateIds.length > 1 ? t('Save and edit next item') : t('Save') }}
                </el-button>
            </div>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { reactive, inject, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import type { FormItemRule } from 'element-plus'
import { buildValidatorData } from '/@/utils/validate'
import { useConfig } from '/@/stores/config'

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const { t } = useI18n()

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    title: [buildValidatorData({ name: 'required', title: '标题' })],
})
</script>

<style scoped lang="scss"></style>
