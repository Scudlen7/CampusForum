<template>
    <ElDialog v-model="open" :title="title" class="entity-dialog" width="min(30rem, calc(100% - 2rem))"
        append-to-body @closed="$emit('finished', result)">
        <form class="forum-ui form-stack" @submit.prevent="save">
            <label v-for="field in rows" :key="field.name" :class="{ 'checkbox-label': field.type === 'checkbox' }">
                <template v-if="field.type === 'checkbox'">
                    <input v-model="form[field.name]" type="checkbox">{{ field.label }}
                </template>
                <template v-else>
                    {{ field.label }}
                    <select v-if="field.type === 'select'" v-model="form[field.name]">
                        <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.content }}</option>
                    </select>
                    <ElInput v-else v-model="form[field.name]" :type="field.type === 'textarea' ? 'textarea' : field.inputType || 'text'"
                        :rows="field.type === 'textarea' ? 4 : undefined" :required="!!field.required" :placeholder="field.placeholder" />
                </template>
            </label>
            <div class="inline-actions">
                <button class="forum-primary" type="submit">保存</button>
                <button class="forum-secondary" type="button" @click="open = false">取消</button>
            </div>
        </form>
    </ElDialog>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { ElDialog } from 'element-plus/es/components/dialog/index.mjs';
import { ElInput } from 'element-plus/es/components/input/index.mjs';
import 'element-plus/es/components/dialog/style/css';
import 'element-plus/es/components/input/style/css';

const props = defineProps({
    title: { type: String, required: true },
    rows: { type: Array, required: true },
    values: { type: Object, default: () => ({}) },
});
defineEmits(['finished']);
const open = ref(true);
const result = ref(null);
const form = reactive(Object.fromEntries(props.rows.map((field) => [
    field.name,
    props.values[field.name] ?? (field.type === 'checkbox' ? Boolean(field.checked) : field.options?.[0]?.value ?? ''),
])));
function save() {
    result.value = { ...form };
    open.value = false;
}
</script>
