<script setup lang="ts">
import { ref, computed } from 'vue';
import {
    Check,
    Copy,
    Eraser,
    Grid3X3,
    Layers,
    Play,
    RotateCcw,
    Send,
    ShieldCheck,
    Sparkles,
    Square,
    Wand2,
    Wrench,
} from 'lucide-vue-next';
import FlowBoard from '@/components/Flow/FlowBoard.vue';
import { COLOR_ORDER, getColorMeta } from '@/utils/colors';
import { computeBoardProgress, cellKey } from '@/utils/flowRules';
import { useGameStore } from '@/stores/gameStore';
import { useI18n } from '@/i18n';
import type {
    BoardConfig,
    BoardProgress,
    ColorMeta,
    Difficulty,
    FlowColor,
    GridPoint,
    Level,
    NodePair,
    PathMap,
    PublishLevelResponse,
} from '@/types/packetflow';

type BuilderStep = 'design' | 'test' | 'published';
type BuilderTool = FlowColor | 'wall' | 'bridge' | 'erase';
type CellBadge =
    | { type: 'wall' }
    | { type: 'bridge' }
    | { type: 'node'; color: FlowColor; meta: ColorMeta };

interface PublishedSuccessResult extends PublishLevelResponse {
    level: Level;
    share_url: string;
}

const store = useGameStore();
const { t } = useI18n();

const step = ref<BuilderStep>('design');
const gridSize = ref<number>(5);
const activeTool = ref<BuilderTool>('cyan');
const title = ref<string>('');
const authorName = ref<string>(store.playerName || 'Community Architect');
const difficulty = ref<Difficulty>('medium');

const pairPoints = ref<Partial<Record<FlowColor, GridPoint[]>>>({});
const walls = ref<GridPoint[]>([]);
const bridges = ref<GridPoint[]>([]);

const testPaths = ref<PathMap>({});
const powerSurgeTick = ref<number>(0);
const isPublishing = ref<boolean>(false);
const publishError = ref<string>('');
const publishedResult = ref<PublishedSuccessResult | null>(null);
const copied = ref<boolean>(false);

const boardConfig = computed<BoardConfig>(() => {
    const pairs: NodePair[] = [];
    for (const color of COLOR_ORDER) {
        const pts = pairPoints.value[color] || [];
        if (pts.length === 2) {
            pairs.push({ color, start: pts[0], end: pts[1] });
        }
    }
    return {
        pairs,
        walls: walls.value,
        bridges: bridges.value,
    };
});

const incompleteColors = computed<FlowColor[]>(() =>
    COLOR_ORDER.filter((c) => (pairPoints.value[c]?.length || 0) === 1)
);

const canEnterTest = computed<boolean>(
    () => boardConfig.value.pairs.length >= 2 && incompleteColors.value.length === 0
);

const testProgress = computed<BoardProgress>(() =>
    computeBoardProgress(gridSize.value, boardConfig.value, testPaths.value)
);

const activeToolLabel = computed<string>(() => {
    if (activeTool.value === 'wall') return t('builder.toolWall').toUpperCase();
    if (activeTool.value === 'bridge') return t('builder.toolBridge').toUpperCase();
    if (activeTool.value === 'erase') return t('builder.toolErase').toUpperCase();
    return activeTool.value.toUpperCase();
});

function setGridSize(nextSize: number): void {
    gridSize.value = nextSize;
    clearDesign();
}

function clearDesign(): void {
    pairPoints.value = {};
    walls.value = [];
    bridges.value = [];
    testPaths.value = {};
    publishError.value = '';
    publishedResult.value = null;
    step.value = 'design';
}

function loadStarterTemplate(): void {
    gridSize.value = 5;
    pairPoints.value = {
        cyan: [
            [0, 0],
            [2, 4],
        ],
        amber: [
            [0, 2],
            [4, 2],
        ],
        rose: [
            [1, 0],
            [4, 0],
        ],
        emerald: [
            [3, 4],
            [4, 4],
        ],
    };
    walls.value = [[1, 3]];
    bridges.value = [[2, 2]];
    title.value = 'Relay Overpass';
    difficulty.value = 'medium';
    testPaths.value = {};
    publishError.value = '';
    step.value = 'design';
    store.showToast(t('builder.templateToast'), 'info');
}

function removeCellContent(r: number, c: number): void {
    const key = cellKey(r, c);
    walls.value = walls.value.filter(([wr, wc]) => cellKey(wr, wc) !== key);
    bridges.value = bridges.value.filter(([br, bc]) => cellKey(br, bc) !== key);
    const nextPairs: Partial<Record<FlowColor, GridPoint[]>> = { ...pairPoints.value };
    for (const color of COLOR_ORDER) {
        const coords = nextPairs[color];
        if (!coords) continue;
        const filtered = coords.filter(([pr, pc]) => cellKey(pr, pc) !== key);
        if (filtered.length === 0) {
            delete nextPairs[color];
        } else {
            nextPairs[color] = filtered;
        }
    }
    pairPoints.value = nextPairs;
}

function handleCellClick(r: number, c: number): void {
    publishError.value = '';
    if (activeTool.value === 'erase') {
        removeCellContent(r, c);
        return;
    }

    if (activeTool.value === 'wall') {
        const exists = walls.value.some(([wr, wc]) => wr === r && wc === c);
        removeCellContent(r, c);
        if (!exists) {
            walls.value = [...walls.value, [r, c]];
        }
        return;
    }

    if (activeTool.value === 'bridge') {
        const exists = bridges.value.some(([br, bc]) => br === r && bc === c);
        removeCellContent(r, c);
        if (!exists) {
            bridges.value = [...bridges.value, [r, c]];
        }
        return;
    }

    const color: FlowColor = activeTool.value;
    const current: GridPoint[] = [...(pairPoints.value[color] || [])];
    const alreadySame = current.findIndex(([pr, pc]) => pr === r && pc === c);

    if (alreadySame !== -1) {
        current.splice(alreadySame, 1);
        const nextPairs: Partial<Record<FlowColor, GridPoint[]>> = {
            ...pairPoints.value,
            [color]: current,
        };
        if (current.length === 0) delete nextPairs[color];
        pairPoints.value = nextPairs;
        return;
    }

    removeCellContent(r, c);

    const updated: GridPoint[] = [...(pairPoints.value[color] || [])];
    if (updated.length >= 2) {
        updated.shift();
    }
    updated.push([r, c]);
    pairPoints.value = { ...pairPoints.value, [color]: updated };
}

function getCellBadge(r: number, c: number): CellBadge | null {
    if (walls.value.some(([wr, wc]) => wr === r && wc === c)) {
        return { type: 'wall' };
    }
    if (bridges.value.some(([br, bc]) => br === r && bc === c)) {
        return { type: 'bridge' };
    }
    for (const color of COLOR_ORDER) {
        const pts = pairPoints.value[color] || [];
        const idx = pts.findIndex(([pr, pc]) => pr === r && pc === c);
        if (idx !== -1) {
            return { type: 'node', color, meta: getColorMeta(color) };
        }
    }
    return null;
}

function getCellNodeMeta(r: number, c: number): ColorMeta | null {
    const badge = getCellBadge(r, c);
    return badge?.type === 'node' ? badge.meta : null;
}

function enterTestMode(): void {
    if (!canEnterTest.value) {
        publishError.value = t('builder.errMinPairs');
        return;
    }
    publishError.value = '';
    testPaths.value = {};
    step.value = 'test';
}

function handleTestAllConnected(): void {
    powerSurgeTick.value += 1;
    store.showToast(t('builder.allConnectedToast'), 'success');
}

async function publishLevel(): Promise<void> {
    if (!testProgress.value.allConnected) {
        publishError.value = t('builder.errNotConnected');
        return;
    }
    if (title.value.trim().length < 3) {
        publishError.value = t('builder.errTitleMin');
        return;
    }

    isPublishing.value = true;
    publishError.value = '';
    try {
        const res = await store.publishBuiltLevel({
            title: title.value.trim(),
            author_name: authorName.value.trim() || 'Community Architect',
            difficulty: difficulty.value,
            grid_size: gridSize.value,
            board_config: boardConfig.value,
            solution_paths: testPaths.value,
        });

        if (res.ok && res.data.published && res.data.level && res.data.share_url) {
            publishedResult.value = {
                ...res.data,
                level: res.data.level,
                share_url: res.data.share_url,
            };
            step.value = 'published';
            store.showToast(
                t('builder.publishedToast', { code: res.data.level.share_code }),
                'success'
            );
        } else {
            publishError.value = res.data?.message || t('builder.errRejected');
        }
    } finally {
        isPublishing.value = false;
    }
}

async function copyShareLink(): Promise<void> {
    const url = publishedResult.value?.share_url;
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        store.showToast(url, 'info');
    }
}

function playPublishedLevel(): void {
    const code = publishedResult.value?.level?.share_code;
    if (code) {
        void store.selectLevel(code, 'community');
    }
}
</script>

<template>
    <div class="mx-auto max-w-5xl space-y-4">
        <!-- Builder Stepper Header -->
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-paper-border bg-paper-card p-4 shadow-xs dark:border-carbon-border dark:bg-carbon-card">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-signal/15 text-signal dark:text-orange-400">
                    <Wrench class="h-5 w-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-stone-900 dark:text-stone-100">
                        {{ t('builder.title') }}
                    </h2>
                    <p class="text-xs text-stone-500 dark:text-stone-400">
                        {{ t('builder.subtitlePrefix') }} <code class="font-mono">FlowSolutionVerifier</code>.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 font-mono text-[11px]">
                <span
                    class="rounded-full px-2.5 py-1 font-bold"
                    :class="step === 'design' ? 'bg-signal text-white' : 'bg-paper-soft text-stone-500 dark:bg-carbon-soft dark:text-stone-400'"
                >
                    {{ t('builder.stepDesign') }}
                </span>
                <span
                    class="rounded-full px-2.5 py-1 font-bold"
                    :class="step === 'test' ? 'bg-signal text-white' : 'bg-paper-soft text-stone-500 dark:bg-carbon-soft dark:text-stone-400'"
                >
                    {{ t('builder.stepTest') }}
                </span>
                <span
                    class="rounded-full px-2.5 py-1 font-bold"
                    :class="step === 'published' ? 'bg-teal-700 text-white' : 'bg-paper-soft text-stone-500 dark:bg-carbon-soft dark:text-stone-400'"
                >
                    {{ t('builder.stepPublish') }}
                </span>
            </div>
        </div>

        <!-- STEP 1: VISUAL DESIGN -->
        <div v-if="step === 'design'" class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <!-- Left Palette -->
            <div class="space-y-4 rounded-2xl border border-paper-border bg-paper-card p-4 shadow-xs dark:border-carbon-border dark:bg-carbon-card lg:col-span-5">
                <!-- Grid Size -->
                <div>
                    <label class="mb-2 flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        <Grid3X3 class="h-3.5 w-3.5" />
                        {{ t('builder.gridSize') }}
                    </label>
                    <div class="grid grid-cols-4 gap-2">
                        <button
                            v-for="sz in [5, 6, 7, 8]"
                            :key="sz"
                            type="button"
                            @click="setGridSize(sz)"
                            class="cursor-pointer rounded-xl border py-2 font-mono text-xs font-bold transition-colors"
                            :class="
                                gridSize === sz
                                    ? 'border-signal bg-signal/15 text-signal dark:text-orange-300'
                                    : 'border-paper-border bg-paper text-stone-600 hover:border-stone-400 dark:border-carbon-border dark:bg-carbon dark:text-stone-400'
                            "
                        >
                            {{ sz }}&times;{{ sz }}
                        </button>
                    </div>
                </div>

                <!-- Color Pairs -->
                <div>
                    <label class="mb-2 block text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        {{ t('builder.colorPairs') }}
                    </label>
                    <div class="grid grid-cols-4 gap-2">
                        <button
                            v-for="color in COLOR_ORDER"
                            :key="color"
                            type="button"
                            @click="activeTool = color"
                            class="flex cursor-pointer flex-col items-center justify-center rounded-xl border p-2 transition-all"
                            :class="
                                activeTool === color
                                    ? 'border-signal bg-white ring-2 ring-signal/35 dark:bg-carbon-soft'
                                    : 'border-paper-border bg-paper/70 hover:border-stone-400 dark:border-carbon-border dark:bg-carbon/60'
                            "
                        >
                            <span
                                class="flex h-7 w-7 items-center justify-center rounded-full font-mono text-xs font-bold text-white shadow-xs"
                                :style="{ backgroundColor: getColorMeta(color).hex }"
                            >
                                {{ getColorMeta(color).symbol }}
                            </span>
                            <span class="mt-1 font-mono text-[10px] text-stone-500 dark:text-stone-400">
                                {{ (pairPoints[color] || []).length }}/2
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Obstacles & Eraser -->
                <div>
                    <label class="mb-2 block text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        {{ t('builder.boardElements') }}
                    </label>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            type="button"
                            @click="activeTool = 'wall'"
                            class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition-colors"
                            :class="
                                activeTool === 'wall'
                                    ? 'border-signal bg-signal/15 text-signal dark:text-orange-300'
                                    : 'border-paper-border bg-paper text-stone-700 dark:border-carbon-border dark:bg-carbon dark:text-stone-300'
                            "
                        >
                            <Square class="h-3.5 w-3.5" />
                            {{ t('builder.toolWall') }}
                        </button>
                        <button
                            type="button"
                            @click="activeTool = 'bridge'"
                            class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition-colors"
                            :class="
                                activeTool === 'bridge'
                                    ? 'border-signal bg-signal/15 text-signal dark:text-orange-300'
                                    : 'border-paper-border bg-paper text-stone-700 dark:border-carbon-border dark:bg-carbon dark:text-stone-300'
                            "
                        >
                            <Layers class="h-3.5 w-3.5" />
                            {{ t('builder.toolBridge') }}
                        </button>
                        <button
                            type="button"
                            @click="activeTool = 'erase'"
                            class="flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition-colors"
                            :class="
                                activeTool === 'erase'
                                    ? 'border-rose-500 bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                    : 'border-paper-border bg-paper text-stone-700 dark:border-carbon-border dark:bg-carbon dark:text-stone-300'
                            "
                        >
                            <Eraser class="h-3.5 w-3.5" />
                            {{ t('builder.toolErase') }}
                        </button>
                    </div>
                </div>

                <!-- Quick Helpers -->
                <div class="flex flex-wrap gap-2 pt-1">
                    <button
                        type="button"
                        @click="loadStarterTemplate"
                        class="inline-flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-paper-border bg-white px-3 py-2 text-xs font-semibold text-stone-700 transition-colors hover:border-signal hover:text-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                    >
                        <Wand2 class="h-3.5 w-3.5" />
                        {{ t('builder.loadTemplate') }}
                    </button>
                    <button
                        type="button"
                        @click="clearDesign"
                        class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-paper-border bg-white px-3 py-2 text-xs font-semibold text-stone-600 transition-colors hover:border-rose-400 hover:text-rose-600 dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-300"
                    >
                        <RotateCcw class="h-3.5 w-3.5" />
                        {{ t('builder.reset') }}
                    </button>
                </div>

                <p v-if="publishError" class="rounded-xl bg-rose-500/10 p-2.5 text-xs font-medium text-rose-700 dark:text-rose-300">
                    {{ publishError }}
                </p>

                <button
                    type="button"
                    :disabled="!canEnterTest"
                    @click="enterTestMode"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-signal px-4 py-2.5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-signal-hover disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <Play class="h-4 w-4 fill-current" />
                    <span>{{ t('builder.enterTest', { count: boardConfig.pairs.length }) }}</span>
                </button>
            </div>

            <!-- Right Interactive Editor Grid -->
            <div class="flex flex-col items-center justify-center rounded-2xl border border-paper-border bg-paper-card p-5 shadow-xs dark:border-carbon-border dark:bg-carbon-card lg:col-span-7">
                <div
                    class="grid w-full max-w-110 gap-1.5 rounded-2xl border-2 border-paper-border bg-paper-soft p-2.5 dark:border-carbon-border dark:bg-carbon"
                    :style="{ gridTemplateColumns: `repeat(${gridSize}, minmax(0, 1fr))` }"
                >
                    <template v-for="r in gridSize" :key="`r-${r}`">
                        <button
                            v-for="c in gridSize"
                            :key="`c-${r}-${c}`"
                            type="button"
                            @click="handleCellClick(r - 1, c - 1)"
                            class="relative flex aspect-square cursor-pointer items-center justify-center rounded-lg border transition-all hover:scale-[1.03]"
                            :class="
                                getCellBadge(r - 1, c - 1)?.type === 'wall'
                                    ? 'border-stone-500 bg-stone-700 text-stone-200'
                                    : getCellBadge(r - 1, c - 1)?.type === 'bridge'
                                      ? 'border-amber-600/70 border-dashed bg-amber-500/15 text-amber-800 dark:text-amber-300'
                                      : 'border-paper-border bg-paper-card hover:border-signal dark:border-carbon-border dark:bg-carbon-card dark:hover:border-orange-500/70'
                            "
                        >
                            <template v-if="getCellNodeMeta(r - 1, c - 1)">
                                <span
                                    class="flex h-3/4 w-3/4 items-center justify-center rounded-full font-mono text-xs font-bold text-white shadow-md"
                                    :style="{ backgroundColor: getCellNodeMeta(r - 1, c - 1)?.hex }"
                                >
                                    {{ getCellNodeMeta(r - 1, c - 1)?.symbol }}
                                </span>
                            </template>
                            <template v-else-if="getCellBadge(r - 1, c - 1)?.type === 'wall'">
                                <span class="font-mono text-[10px] font-bold">{{ t('builder.cellWall') }}</span>
                            </template>
                            <template v-else-if="getCellBadge(r - 1, c - 1)?.type === 'bridge'">
                                <span class="font-mono text-[10px] font-bold">{{ t('builder.cellBridge') }}</span>
                            </template>
                        </button>
                    </template>
                </div>

                <p class="mt-3 text-center text-xs text-stone-500 dark:text-stone-400">
                    {{ t('builder.footerPlacePrefix') }} <strong class="text-stone-800 dark:text-stone-200">{{ activeToolLabel }}</strong>.
                    {{ t('builder.footerCompletePairs') }} <strong class="font-mono text-signal dark:text-orange-400">{{ boardConfig.pairs.length }}</strong> &middot;
                    {{ t('builder.footerWall') }} <strong class="font-mono">{{ walls.length }}</strong> &middot;
                    {{ t('builder.footerBridge') }} <strong class="font-mono">{{ bridges.length }}</strong>
                </p>
            </div>
        </div>

        <!-- STEP 2: TEST-SOLVE & SERVER PUBLISH -->
        <div v-else-if="step === 'test'" class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <div class="flex flex-col items-center rounded-2xl border border-paper-border bg-paper-card p-5 shadow-xs dark:border-carbon-border dark:bg-carbon-card lg:col-span-7">
                <div class="mb-3 flex w-full items-center justify-between text-xs">
                    <span class="font-semibold text-stone-700 dark:text-stone-200">
                        {{ t('builder.testPromptPrefix') }} <strong>{{ t('builder.testPromptStrong') }}</strong>
                    </span>
                    <span class="font-mono font-bold text-signal dark:text-orange-400">
                        {{ testProgress.connectedCount }}/{{ testProgress.totalPairs }} · {{ testProgress.coveragePct }}% {{ t('builder.covSuffix') }}
                    </span>
                </div>

                <FlowBoard
                    :grid-size="gridSize"
                    :board-config="boardConfig"
                    :paths="testPaths"
                    :theme="store.theme"
                    :power-surge-tick="powerSurgeTick"
                    @update:paths="testPaths = $event"
                    @all-connected="handleTestAllConnected"
                />

                <div class="mt-4 flex gap-2">
                    <button
                        type="button"
                        @click="step = 'design'"
                        class="cursor-pointer rounded-xl border border-paper-border bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 hover:bg-paper-soft dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                    >
                        {{ t('builder.backToDesign') }}
                    </button>
                    <button
                        type="button"
                        @click="testPaths = {}"
                        class="cursor-pointer rounded-xl border border-paper-border bg-white px-3.5 py-2 text-xs font-semibold text-stone-700 hover:bg-paper-soft dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                    >
                        {{ t('builder.resetTestPaths') }}
                    </button>
                </div>
            </div>

            <div class="space-y-4 rounded-2xl border border-paper-border bg-paper-card p-5 shadow-xs dark:border-carbon-border dark:bg-carbon-card lg:col-span-5">
                <div class="flex items-center gap-2">
                    <ShieldCheck
                        class="h-5 w-5"
                        :class="testProgress.allConnected ? 'text-teal-600 dark:text-teal-400' : 'text-stone-400'"
                    />
                    <h3 class="text-sm font-bold text-stone-900 dark:text-stone-100">
                        {{ t('builder.publishHeading') }}
                    </h3>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-stone-600 dark:text-stone-300">
                        {{ t('builder.levelTitleLabel') }}
                    </label>
                    <input
                        v-model="title"
                        type="text"
                        maxlength="80"
                        :placeholder="t('builder.levelTitlePlaceholder')"
                        class="w-full rounded-xl border border-paper-border bg-paper px-3 py-2 text-sm text-stone-900 focus:border-signal focus:outline-none dark:border-carbon-border dark:bg-carbon dark:text-stone-100"
                    />
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-stone-600 dark:text-stone-300">
                        {{ t('builder.authorLabel') }}
                    </label>
                    <input
                        v-model="authorName"
                        type="text"
                        maxlength="40"
                        :placeholder="t('builder.authorPlaceholder')"
                        class="w-full rounded-xl border border-paper-border bg-paper px-3 py-2 text-sm text-stone-900 focus:border-signal focus:outline-none dark:border-carbon-border dark:bg-carbon dark:text-stone-100"
                    />
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-stone-600 dark:text-stone-300">
                        {{ t('builder.difficultyLabel') }}
                    </label>
                    <select
                        v-model="difficulty"
                        class="w-full rounded-xl border border-paper-border bg-paper px-3 py-2 text-sm text-stone-900 focus:border-signal focus:outline-none dark:border-carbon-border dark:bg-carbon dark:text-stone-100"
                    >
                        <option value="easy">{{ t('difficulty.easy') }}</option>
                        <option value="medium">{{ t('difficulty.medium') }}</option>
                        <option value="hard">{{ t('difficulty.hard') }}</option>
                    </select>
                </div>

                <div
                    class="rounded-xl border p-3 text-xs"
                    :class="
                        testProgress.allConnected
                            ? 'border-teal-400/70 bg-teal-50/75 text-teal-900 dark:border-teal-800 dark:bg-teal-950/30 dark:text-teal-200'
                            : 'border-amber-300 bg-amber-50/75 text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-300'
                    "
                >
                    <template v-if="testProgress.allConnected">
                        <strong>{{ t('builder.readyTitle') }}</strong> {{ t('builder.readyDesc', { total: testProgress.totalPairs, pct: testProgress.coveragePct }) }}
                    </template>
                    <template v-else>
                        {{ t('builder.notReadyPrefix') }} <code class="font-mono">POST /api/levels</code>.
                    </template>
                </div>

                <p v-if="publishError" class="rounded-xl bg-rose-500/10 p-2.5 text-xs font-medium text-rose-700 dark:text-rose-300">
                    {{ publishError }}
                </p>

                <button
                    type="button"
                    :disabled="!testProgress.allConnected || isPublishing"
                    @click="publishLevel"
                    class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-teal-700 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-teal-600 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <Send class="h-4 w-4" />
                    <span>{{ isPublishing ? t('builder.publishing') : t('builder.publishBtn') }}</span>
                </button>
            </div>
        </div>

        <!-- STEP 3: PUBLISHED SUCCESS -->
        <div
            v-else-if="step === 'published' && publishedResult"
            class="mx-auto max-w-xl rounded-2xl border border-teal-400/70 bg-paper-card p-6 text-center shadow-lg dark:border-teal-800 dark:bg-carbon-card"
        >
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-teal-600/15 text-teal-700 dark:text-teal-400">
                <Sparkles class="h-7 w-7" />
            </div>
            <h3 class="mt-3 text-xl font-bold text-stone-900 dark:text-stone-100">
                {{ t('builder.publishedTitle') }}
            </h3>
            <p class="mt-1 text-sm text-stone-600 dark:text-stone-400">
                <strong>{{ publishedResult.level.title }}</strong> {{ t('builder.publishedDescSuffix') }} <code class="font-mono">FlowSolutionVerifier</code>.
            </p>

            <div class="mt-4 rounded-xl border border-paper-border bg-paper p-3 font-mono text-xs dark:border-carbon-border dark:bg-carbon">
                <div class="text-[10px] uppercase tracking-wider text-stone-400">{{ t('builder.shareLinkLabel') }}</div>
                <div class="mt-1 break-all font-bold text-signal dark:text-orange-400">
                    {{ publishedResult.share_url }}
                </div>
            </div>

            <div class="mt-5 flex flex-wrap items-center justify-center gap-2.5">
                <button
                    type="button"
                    @click="copyShareLink"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-paper-border bg-white px-4 py-2 text-xs font-bold text-stone-700 hover:border-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                >
                    <Check v-if="copied" class="h-4 w-4 text-teal-600" />
                    <Copy v-else class="h-4 w-4" />
                    <span>{{ copied ? t('builder.copied') : t('builder.copyShareLink') }}</span>
                </button>
                <button
                    type="button"
                    @click="playPublishedLevel"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-signal px-4 py-2 text-xs font-bold text-white hover:bg-signal-hover"
                >
                    <Play class="h-4 w-4 fill-current" />
                    <span>{{ t('builder.playThisLevel') }}</span>
                </button>
                <button
                    type="button"
                    @click="clearDesign"
                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-paper-border px-4 py-2 text-xs font-semibold text-stone-600 hover:bg-paper-soft dark:border-carbon-border dark:text-stone-300 dark:hover:bg-carbon-soft"
                >
                    {{ t('builder.createNewLevel') }}
                </button>
            </div>
        </div>
    </div>
</template>
