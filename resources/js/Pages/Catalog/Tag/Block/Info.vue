<template>
    <el-form label-width="auto">
        <el-row :gutter="10">
            <el-col :span="4">
                <el-tooltip content="Изображение для карточек" placement="top-start" effect="dark">
                    <PhotoDTO model-type="catalog.tag" :entity-id="tag.id" type="image"/>
                </el-tooltip>
            </el-col>
            <el-col :span="10">
                <el-form-item label="Название метки">
                    <el-input v-model="info.name"/>
                </el-form-item>
                <el-form-item label="Ссылка">
                    <el-input v-model="info.slug" clearable placeholder="Slug"/>
                </el-form-item>
                <el-form-item label="Главная метка">
                    <el-switch v-model="info.isMain"/>
                </el-form-item>
            </el-col>
            <el-col :span="10">
                <el-form-item label="SVG">
                    <el-input v-model="info.svg" type="textarea" :rows="5" placeholder="<svg ...>...</svg>"/>
                </el-form-item>
            </el-col>
        </el-row>
        <el-button v-if="hasChanges" type="info" @click="onCancel" style="margin-left: 4px">
            Отмена
        </el-button>
        <el-button v-if="hasChanges" type="success" @click="onSetInfo">
            Сохранить
        </el-button>
    </el-form>
</template>

<script setup>
import {reactive, computed} from "vue";
import {router} from "@inertiajs/vue3";
import PhotoDTO from "@Comp/PhotoDTO.vue";

const props = defineProps({
    tag: Object,
})

// --- Исходные данные из пропсов (эталон для отмены и сравнения) ---
const initialInfo = reactive({
    name: props.tag.name,
    slug: props.tag.slug ?? '',
    isMain: !!props.tag.isMain,
    svg: props.tag.svg ?? '',
})

const info = reactive({
    name: initialInfo.name,
    slug: initialInfo.slug,
    isMain: initialInfo.isMain,
    svg: initialInfo.svg,
})

// --- Отслеживание изменений ---
const hasChanges = computed(() => {
    return ['name', 'slug', 'isMain', 'svg'].some(
        key => JSON.stringify(info[key]) !== JSON.stringify(initialInfo[key])
    )
})

function onCancel() {
    Object.assign(info, {...initialInfo})
}

function onSetInfo() {
    router.visit(
        route('admin.catalog.tag.update', {id: props.tag.id}), {
            method: "post",
            data: {...info},
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => {
                // Обновляем эталон реактивно — кнопки "Сохранить"/"Отмена" скроются
                Object.assign(initialInfo, JSON.parse(JSON.stringify(info)))
            }
        }
    );
}

</script>

<style scoped>

</style>
