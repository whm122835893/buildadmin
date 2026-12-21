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
                        :label="'配方名称'"
                        type="string"
                        v-model="baTable.form.items!.name"
                        prop="name"
                    />
                    <FormItem
                        :label="'产出藏品'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.result_collection_id"
                        prop="result_collection_id"
                        :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/nft.Collection/index' }"
                    />
                    <FormItem
                        :label="'产出数量'"
                        type="number"
                        v-model="baTable.form.items!.result_quantity"
                        prop="result_quantity"
                    />
                    <FormItem
                        :label="'消耗描述'"
                        type="string"
                        v-model="baTable.form.items!.cost_description"
                        prop="cost_description"
                    />
                    <FormItem
                        :label="'消耗明细'"
                        type="array"
                        v-model="baTable.form.items!.cost_items"
                        prop="cost_items"
                        :input-attr="{
                            tip: '填合成需要消耗的藏品，左边写藏品名称或ID、右边写数量。比如：星辰一号→2。填完点「添加」再加下一行。',
                            keyTitle: '消耗藏品',
                            valueTitle: '数量',
                            keyPlaceholder: '如：星辰一号',
                            valuePlaceholder: '如：2',
                        }"
                    />
                    <FormItem
                        :label="'可合成次数'"
                        type="number"
                        v-model="baTable.form.items!.max_times"
                        prop="max_times"
                    />
                    <FormItem
                        :label="'开始时间'"
                        type="datetime"
                        v-model="baTable.form.items!.start_time"
                        prop="start_time"
                    />
                    <FormItem
                        :label="'结束时间'"
                        type="datetime"
                        v-model="baTable.form.items!.end_time"
                        prop="end_time"
                    />
                    <FormItem
                        :label="'描述'"
                        type="textarea"
                        v-model="baTable.form.items!.description"
                        prop="description"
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
    name: [buildValidatorData({ name: 'required', title: '配方名称' })],
})
</script>

<style scoped lang="scss"></style>
