<script setup>
import { formatColor, parseColor } from '@/lib/layout-design';
import { computed } from 'vue';

/** A color picker with transparency. v-model is a CSS color (#rrggbb or rgba()), or null when allowNone. */
const model = defineModel({ type: String, default: null });
const props = defineProps({ label: String, allowNone: Boolean });

const SWATCHES = ['#ffffff', '#000000', '#d4ff00', '#ff3b30', '#ff9500', '#ffcc00', '#34c759', '#0a84ff', '#5e5ce6', '#ff2d55', '#18181b', '#f4f4f5'];

const parsed = computed(() => parseColor(model.value));
const isNone = computed(() => props.allowNone && !model.value);

function setHex(hex) {
    model.value = formatColor(hex, isNone.value ? 1 : parsed.value.a || 1);
}
function setAlpha(a) {
    model.value = formatColor(parsed.value.hex, Number(a) / 100);
}
</script>

<template>
    <div>
        <div v-if="label" class="mb-1 flex items-center justify-between">
            <span class="text-[11px] font-semibold text-zinc-600">{{ label }}</span>
            <button v-if="allowNone && !isNone" type="button" class="text-[11px] font-semibold text-zinc-400 hover:text-zinc-900" @click="model = null">None</button>
        </div>
        <div class="flex items-center gap-2">
            <label
                class="relative h-8 w-8 shrink-0 cursor-pointer overflow-hidden rounded-lg border border-zinc-300"
                style="background-image: linear-gradient(45deg, #e4e4e7 25%, transparent 25%, transparent 75%, #e4e4e7 75%), linear-gradient(45deg, #e4e4e7 25%, transparent 25%, transparent 75%, #e4e4e7 75%); background-size: 8px 8px; background-position: 0 0, 4px 4px"
                :title="isNone ? 'No color' : model"
            >
                <span class="absolute inset-0" :style="{ background: isNone ? 'transparent' : model }" />
                <span v-if="isNone" class="absolute left-1/2 top-1/2 h-px w-10 -translate-x-1/2 -translate-y-1/2 -rotate-45 bg-red-500" />
                <input type="color" class="absolute inset-0 cursor-pointer opacity-0" :value="parsed.hex" @input="setHex($event.target.value)" />
            </label>
            <input
                type="range"
                min="0"
                max="100"
                class="h-1.5 min-w-0 flex-1 cursor-pointer accent-zinc-900"
                :value="isNone ? 0 : Math.round(parsed.a * 100)"
                :disabled="isNone"
                aria-label="Opacity"
                @input="setAlpha($event.target.value)"
            />
            <span class="w-9 text-right font-mono text-[10px] text-zinc-500">{{ isNone ? '—' : `${Math.round(parsed.a * 100)}%` }}</span>
        </div>
        <div class="mt-1.5 flex flex-wrap gap-1">
            <button
                v-for="s in SWATCHES"
                :key="s"
                type="button"
                class="h-4 w-4 rounded border border-zinc-300"
                :style="{ background: s }"
                :title="s"
                @click="setHex(s)"
            />
        </div>
    </div>
</template>
