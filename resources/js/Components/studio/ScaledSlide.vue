<script setup>
import { SLIDE_HEIGHT, SLIDE_WIDTH } from '@/lib/slide-engine';
import { onBeforeUnmount, onMounted, ref } from 'vue';

/** Shows a 468×585 slide scaled to the width of its container. */
const props = defineProps({ maxScale: { type: Number, default: Infinity } });

const box = ref(null);
const scale = ref(0);
let observer;

onMounted(() => {
    observer = new ResizeObserver(([entry]) => {
        scale.value = Math.min(entry.contentRect.width / SLIDE_WIDTH, props.maxScale);
    });
    observer.observe(box.value);
});
onBeforeUnmount(() => observer?.disconnect());

defineExpose({ scale });
</script>

<template>
    <div ref="box" class="relative overflow-hidden" :style="{ aspectRatio: `${SLIDE_WIDTH} / ${SLIDE_HEIGHT}` }">
        <div
            class="absolute left-0 top-0 isolate origin-top-left overflow-hidden"
            :style="{ width: `${SLIDE_WIDTH}px`, height: `${SLIDE_HEIGHT}px`, transform: `scale(${scale})`, fontFamily: `'Google Sans', 'Noto Sans', Inter, sans-serif` }"
        >
            <slot />
        </div>
    </div>
</template>
