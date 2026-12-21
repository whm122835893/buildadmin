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
                        :label="'用户'"
                        type="remoteSelect"
                        v-model="baTable.form.items!.user_id"
                        prop="user_id"
                        :input-attr="{ pk: 'id', field: 'nickname', remoteUrl: '/admin/user.User/index' }"
                    />
                    <FormItem
                        :label="'真实姓名'"
                        type="string"
                        v-model="baTable.form.items!.real_name"
                        prop="real_name"
                    />
                    <FormItem
                        :label="'身份证号'"
                        type="string"
                        v-model="baTable.form.items!.idcard"
                        prop="idcard"
                    />
                    <FormItem
                        :label="'身份证人像面'"
                        type="image"
                        v-model="baTable.form.items!.idcard_front"
                        prop="idcard_front"
                    />
                    <FormItem
                        :label="'身份证国徽面'"
                        type="image"
                        v-model="baTable.form.items!.idcard_back"
                        prop="idcard_back"
                    />
                    <FormItem
                        :label="'审核状态'"
                        type="select"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{ content: { 'pending': '待审核', 'approved': '已通过', 'rejected': '已拒绝' } }"
                    />
                    <FormItem
                        :label="'拒绝原因'"
                        type="textarea"
                        v-model="baTable.form.items!.reject_reason"
                        prop="reject_reason"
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
    real_name: [buildValidatorData({ name: 'required', title: '真实姓名' })],
})
</script>

<style scoped lang="scss"></style>
