<template>
    <Head><title>{{ title }}</title></Head>
    <el-config-provider :locale="ru">
        <div class="flex">
            <h1 class="font-medium text-xl">Метка {{ tag.name }}</h1>
            <el-tooltip content="Помощь" placement="bottom-start" effect="dark">
                <el-button circle class="ml-2" @click="showHelp = !showHelp">
                    <i class="fa-light fa-lightbulb-on text-orange-500"></i>
                </el-button>
            </el-tooltip>
        </div>
        <div class="p-5 bg-white rounded-md">
            <TagInfo :tag="tag" />

            <HelpBlock v-if="showHelp">
                <p><b>Название метки</b> является обязательным полем.</p>
                <p>Поле <b>Slug</b> (ссылка) можно не заполнять, тогда оно заполнится автоматически.</p>
                <p>Поле <b>SVG</b> хранит SVG-разметку иконки метки.</p>
            </HelpBlock>
        </div>

        <el-tabs>
            <PanelProducts :tag-id="tag.id" />
            <PanelBlocks :blocks="blocks || []" :tag-id="tag.id"/>
        </el-tabs>
    </el-config-provider>
</template>
<script lang="ts" setup>
import {ref, defineProps} from "vue";
import {Head} from '@inertiajs/vue3'
import ru from 'element-plus/dist/locale/ru.mjs'
import TagInfo from  './Block/Info.vue'
import HelpBlock from "@Comp/HelpBlock.vue";
import PanelProducts from "./Panels/Products.vue";
import PanelBlocks from "./Panels/Blocks.vue";

const props = defineProps({
    tag: Object,
    title: {
        type: String,
        default: 'Карточка метки',
    },
    blocks: Array,
})

const showHelp = ref(false);

</script>
