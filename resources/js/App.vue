<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import type { BlockedReason, Difficulty, GameMode, LevelSummary } from '@/types/packetflow';
import {
    ArrowUpRight,
    Calendar,
    Check,
    CheckCircle2,
    ChevronRight,
    Clock,
    Compass,
    Copy,
    Cpu,
    Globe,
    Infinity as InfinityIcon,
    Languages,
    Lightbulb,
    Moon,
    Pause,
    Play,
    RotateCcw,
    ShieldCheck,
    Shuffle,
    Star,
    Sun,
    Terminal,
    Trophy,
    Undo2,
    User,
    Volume2,
    VolumeX,
    Wrench,
    X,
} from 'lucide-vue-next';
import { useGameStore } from '@/stores/gameStore';
import { formatDuration } from '@/utils/flowRules';
import { useI18n } from '@/i18n';
import FlowBoard from '@/components/Flow/FlowBoard.vue';
import GuideBanner from '@/components/Flow/GuideBanner.vue';
import LeaderboardModal from '@/components/Flow/LeaderboardModal.vue';
import VerifierInspector from '@/components/Flow/VerifierInspector.vue';
import LevelBuilder from '@/components/Flow/LevelBuilder.vue';
import ResetModal from '@/components/Flow/ResetModal.vue';

const store = useGameStore();
const { locale, t, toggleLocale, formatNumber } = useI18n();
const cfg = window.__PACKETFLOW_CONFIG__ || {};
const portfolioUrl = cfg.portfolioUrl || 'https://mukrim.my.id';

const editingName = ref<boolean>(false);
const draftName = ref<string>(store.playerName);
const copiedShare = ref<boolean>(false);

const visibleLevelList = computed<LevelSummary[]>(() => {
    if (store.mode === 'community') return store.communityLevels;
    return store.campaignLevels;
});

const isLastCampaignLevel = computed<boolean>(() => {
    if (store.mode !== 'campaign' || !store.currentLevel || store.isEndless) return false;
    const currentCode = store.currentLevel.share_code;
    const idx = store.campaignLevels.findIndex((l) => l.share_code === currentCode);
    return idx !== -1 && idx === store.campaignLevels.length - 1;
});

const hasNextCampaign = computed<boolean>(() => {
    if (store.isEndless) return true;
    if (store.mode !== 'campaign' || !store.currentLevel) return false;
    const currentCode = store.currentLevel.share_code;
    const idx = store.campaignLevels.findIndex((l) => l.share_code === currentCode);
    return idx !== -1 && idx < store.campaignLevels.length;
});

function saveName(): void {
    store.setPlayerName(draftName.value);
    editingName.value = false;
}

async function copyCurrentShareLink(): Promise<void> {
    if (!store.currentLevel) return;
    const url = `${window.location.origin}/play/${store.currentLevel.share_code}`;
    try {
        await navigator.clipboard.writeText(url);
        copiedShare.value = true;
        store.showToast(t('toasts.shareCopied', { code: store.currentLevel.share_code }), 'success');
        setTimeout(() => {
            copiedShare.value = false;
        }, 2000);
    } catch {
        store.showToast(url, 'info');
    }
}

function difficultyBadge(diff: Difficulty): string {
    if (diff === 'easy') return 'bg-teal-600/12 text-teal-800 dark:text-teal-300 border-teal-600/30';
    if (diff === 'medium') return 'bg-amber-600/15 text-amber-800 dark:text-amber-300 border-amber-600/35';
    return 'bg-rose-600/12 text-rose-800 dark:text-rose-300 border-rose-600/30';
}

function difficultyLabel(diff: Difficulty): string {
    const key = `difficulty.${diff}`;
    const label = t(key);
    return label === key ? diff : label;
}

function switchTab(nextMode: GameMode): void {
    store.stopReplay();
    if (nextMode === 'daily') {
        void store.loadDaily();
        return;
    }
    store.mode = nextMode;
    if (nextMode === 'campaign' && store.campaignLevels.length > 0) {
        if (store.currentLevel?.category !== 'campaign') {
            void store.selectLevel(store.campaignLevels[0].share_code, 'campaign');
        }
    } else if (nextMode === 'community') {
        void store.loadCommunityLevels().then(() => {
            if (store.communityLevels.length > 0 && store.currentLevel?.category !== 'community') {
                void store.selectLevel(store.communityLevels[0].share_code, 'community');
            }
        });
    }
}

function handleBlocked(reason: BlockedReason): void {
    if (reason === 'bridge_turn_forbidden') {
        store.showToast(t('toasts.bridgeTurnForbidden'), 'info');
    }
}

onMounted(() => {
    if (cfg.openResetModal) {
        store.resetModalOpen = true;
    }
    store.init(cfg.initialShareCode || null);
});
</script>

<template>
    <div class="min-h-screen bg-paper text-stone-900 transition-colors duration-200 dark:bg-carbon dark:text-stone-100">
        <!-- Sticky Top Toolbar -->
        <header class="sticky top-0 z-30 border-b border-paper-border bg-paper-card/95 backdrop-blur-md dark:border-carbon-border dark:bg-carbon-card/95">
            <div class="mx-auto flex max-w-390 flex-wrap items-center justify-between gap-3 px-4 py-2.5 sm:px-6">
                <!-- Brand -->
                <div class="flex items-center gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-signal text-white shadow-sm shadow-orange-900/20">
                        <Cpu class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h1 class="text-sm font-bold tracking-tight text-stone-900 dark:text-stone-100 sm:text-base">
                                PacketFlow
                            </h1>
                            <span class="hidden rounded-md border border-paper-border bg-paper-soft px-1.5 py-0.5 font-mono text-[10px] font-bold text-stone-700 dark:border-carbon-border dark:bg-carbon-soft dark:text-orange-300 sm:inline-flex">
                                {{ t('header.badge') }}
                            </span>
                        </div>
                        <p class="hidden text-[11px] text-stone-500 dark:text-stone-400 md:block">
                            {{ t('header.subtitle') }}
                        </p>
                    </div>
                </div>

                <!-- Mode Navigation Tabs -->
                <nav class="flex flex-wrap items-center gap-1 rounded-xl border border-paper-border bg-paper-soft p-1 dark:border-carbon-border dark:bg-carbon">
                    <button
                        type="button"
                        @click="switchTab('campaign')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-all"
                        :class="
                            store.mode === 'campaign'
                                ? 'bg-stone-900 text-white shadow-xs dark:bg-signal dark:text-white'
                                : 'text-stone-600 hover:text-stone-900 dark:text-stone-400 dark:hover:text-stone-100'
                        "
                    >
                        <Compass class="h-3.5 w-3.5" />
                        <span>{{ t('nav.campaign') }}</span>
                        <span class="font-mono text-[10px] opacity-75">({{ store.campaignLevels.length }})</span>
                    </button>

                    <button
                        type="button"
                        @click="switchTab('daily')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-all"
                        :class="
                            store.mode === 'daily'
                                ? 'bg-amber-700 text-white shadow-xs dark:bg-amber-600 dark:text-white'
                                : 'text-stone-600 hover:text-stone-900 dark:text-stone-400 dark:hover:text-stone-100'
                        "
                    >
                        <Calendar class="h-3.5 w-3.5" />
                        <span>{{ t('nav.daily') }}</span>
                    </button>

                    <button
                        type="button"
                        @click="switchTab('community')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-all"
                        :class="
                            store.mode === 'community'
                                ? 'bg-teal-700 text-white shadow-xs dark:bg-teal-600 dark:text-white'
                                : 'text-stone-600 hover:text-stone-900 dark:text-stone-400 dark:hover:text-stone-100'
                        "
                    >
                        <Globe class="h-3.5 w-3.5" />
                        <span>{{ t('nav.community') }}</span>
                        <span class="font-mono text-[10px] opacity-75">({{ store.communityLevels.length }})</span>
                    </button>

                    <button
                        type="button"
                        @click="switchTab('builder')"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-all"
                        :class="
                            store.mode === 'builder'
                                ? 'bg-signal text-white shadow-xs'
                                : 'text-stone-600 hover:text-stone-900 dark:text-stone-400 dark:hover:text-stone-100'
                        "
                    >
                        <Wrench class="h-3.5 w-3.5" />
                        <span>{{ t('nav.builder') }}</span>
                    </button>
                </nav>

                <!-- Utility Controls -->
                <div class="flex flex-wrap items-center gap-1.5">
                    <!-- Player Name Pill -->
                    <div class="relative">
                        <form v-if="editingName" @submit.prevent="saveName" class="flex items-center gap-1">
                            <input
                                v-model="draftName"
                                type="text"
                                maxlength="40"
                                class="w-28 rounded-lg border border-signal bg-white px-2 py-1 text-xs text-stone-900 focus:outline-none dark:bg-carbon dark:text-stone-100"
                                :placeholder="t('header.playerPlaceholder')"
                            />
                            <button
                                type="submit"
                                class="cursor-pointer rounded-lg bg-signal p-1.5 text-white hover:bg-signal-hover"
                                :title="t('header.saveNameTitle')"
                            >
                                <Check class="h-3.5 w-3.5" />
                            </button>
                        </form>
                        <button
                            v-else
                            type="button"
                            @click="draftName = store.playerName; editingName = true"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-paper-border bg-white px-2.5 py-1.5 text-xs font-semibold text-stone-700 transition-colors hover:border-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                            :title="t('header.editNameTitle')"
                        >
                            <User class="h-3.5 w-3.5 text-signal dark:text-orange-400" />
                            <span class="max-w-24 truncate">{{ store.playerName }}</span>
                        </button>
                    </div>

                    <!-- Language Toggle (ID / EN) - 1-click cross-subdomain sync -->
                    <button
                        type="button"
                        @click="toggleLocale"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-paper-border bg-white px-2 py-1.5 font-mono text-[11px] font-semibold text-stone-700 transition-colors hover:border-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                        :title="t('header.langToggleTitle')"
                        :aria-label="t('header.langToggleAria')"
                    >
                        <Languages class="h-3.5 w-3.5 text-signal dark:text-orange-400" />
                        <span :class="locale === 'id' ? 'font-bold text-signal dark:text-orange-400' : 'text-stone-400 dark:text-stone-500'">ID</span>
                        <span class="text-stone-300 dark:text-stone-600">/</span>
                        <span :class="locale === 'en' ? 'font-bold text-signal dark:text-orange-400' : 'text-stone-400 dark:text-stone-500'">EN</span>
                    </button>

                    <!-- Sound Toggle -->
                    <button
                        type="button"
                        @click="store.toggleSound()"
                        class="cursor-pointer rounded-lg border border-paper-border bg-white p-1.5 text-stone-600 transition-colors hover:border-signal hover:text-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-300"
                        :title="store.soundEnabled ? t('header.muteAudioTitle') : t('header.enableAudioTitle')"
                    >
                        <Volume2 v-if="store.soundEnabled" class="h-4 w-4 text-signal dark:text-orange-400" />
                        <VolumeX v-else class="h-4 w-4 text-stone-400" />
                    </button>

                    <!-- Theme Toggle (Studio Paper <-> Carbon PCB) -->
                    <button
                        type="button"
                        @click="store.toggleTheme()"
                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-paper-border bg-white px-2 py-1.5 text-xs font-semibold text-stone-700 transition-colors hover:border-signal hover:text-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                        :title="store.theme === 'dark' ? t('header.switchToLightTitle') : t('header.switchToDarkTitle')"
                    >
                        <Sun v-if="store.theme === 'dark'" class="h-3.5 w-3.5 text-amber-400" />
                        <Moon v-else class="h-3.5 w-3.5 text-stone-700" />
                        <span class="hidden md:inline">{{ store.theme === 'dark' ? t('header.themeLightLabel') : t('header.themeDarkLabel') }}</span>
                    </button>

                    <!-- Verifier Inspector Toggle -->
                    <button
                        type="button"
                        @click="store.inspectorOpen = !store.inspectorOpen"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors"
                        :class="
                            store.inspectorOpen
                                ? 'border-signal bg-signal text-white'
                                : 'border-paper-border bg-white text-stone-700 hover:border-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200'
                        "
                        :title="t('header.inspectorTitle')"
                    >
                        <Terminal class="h-3.5 w-3.5" />
                        <span class="hidden sm:inline">{{ t('header.inspectorLabel') }}</span>
                    </button>

                    <!-- Portfolio Link -->
                    <a
                        :href="portfolioUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="hidden items-center gap-1 rounded-lg px-2 py-1.5 text-xs font-medium text-stone-500 transition-colors hover:bg-paper-soft hover:text-stone-900 dark:text-stone-400 dark:hover:bg-carbon-soft dark:hover:text-white xl:inline-flex"
                    >
                        <span>mukrim.my.id</span>
                        <ArrowUpRight class="h-3.5 w-3.5" />
                    </a>
                </div>
            </div>
        </header>

        <!-- Main Container -->
        <main class="mx-auto max-w-390 space-y-4 px-4 py-4 sm:px-6">
            <!-- Collapsible 3-Step Guide Banner -->
            <GuideBanner />

            <!-- Toast Notification -->
            <div
                v-if="store.toastMessage"
                class="fixed right-4 bottom-4 z-50 flex max-w-sm items-center gap-2 rounded-xl border px-4 py-2.5 text-xs font-semibold shadow-xl backdrop-blur-md"
                :class="
                    store.toastType === 'error'
                        ? 'border-rose-500/40 bg-rose-950/95 text-rose-100'
                        : store.toastType === 'success'
                          ? 'border-teal-500/40 bg-teal-950/95 text-teal-100'
                          : 'border-stone-700 bg-stone-900/95 text-stone-100'
                "
            >
                <span>{{ store.toastMessage }}</span>
            </div>

            <!-- LEVEL BUILDER VIEW -->
            <div v-if="store.mode === 'builder'" class="grid grid-cols-1 gap-4" :class="store.inspectorOpen ? 'xl:grid-cols-12' : ''">
                <div :class="store.inspectorOpen ? 'xl:col-span-8' : ''">
                    <LevelBuilder />
                </div>
                <div v-if="store.inspectorOpen" class="xl:col-span-4">
                    <VerifierInspector />
                </div>
            </div>

            <!-- PLAYGROUND VIEW (Campaign / Daily / Community) -->
            <div
                v-else
                class="grid grid-cols-1 gap-4 lg:grid-cols-12"
            >
                <!-- Left Column: Level List (Campaign or Community) or Daily Card -->
                <section
                    class="rounded-2xl border border-paper-border bg-paper-card p-3.5 shadow-xs dark:border-carbon-border dark:bg-carbon-card"
                    :class="store.inspectorOpen ? 'lg:col-span-3' : 'lg:col-span-4 xl:col-span-3'"
                >
                    <template v-if="store.mode === 'daily'">
                        <div class="rounded-xl border border-amber-500/40 bg-amber-500/10 p-4">
                            <div class="flex items-center gap-2 font-mono text-xs font-bold text-amber-800 dark:text-amber-300">
                                <Calendar class="h-4 w-4" />
                                <span>{{ t('sidebar.dailyBadge') }}</span>
                            </div>
                            <h2 class="mt-2 text-base font-bold text-stone-900 dark:text-stone-100">
                                {{ store.currentLevel?.title || t('sidebar.loading') }}
                            </h2>
                            <p class="mt-1 text-xs leading-relaxed text-stone-600 dark:text-stone-300">
                                {{ t('sidebar.dailyDesc') }}
                            </p>
                            <div class="mt-3 flex flex-wrap gap-2 font-mono text-[11px]">
                                <span class="rounded-lg border border-paper-border bg-white px-2 py-1 text-stone-700 dark:border-carbon-border dark:bg-carbon dark:text-stone-300">
                                    {{ store.currentLevel?.grid_size }}&times;{{ store.currentLevel?.grid_size }}
                                </span>
                                <span class="rounded-lg border border-paper-border bg-white px-2 py-1 text-stone-700 dark:border-carbon-border dark:bg-carbon dark:text-stone-300">
                                    {{ t('sidebar.dailyClearRate', { rate: store.currentLevel?.clear_rate ?? 0 }) }}
                                </span>
                            </div>
                        </div>

                        <!-- Mini Daily Leaderboard Preview -->
                        <div class="mt-4">
                            <div class="mb-2 flex items-center justify-between">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                                    {{ t('sidebar.dailyTop5') }}
                                </h3>
                                <button
                                    type="button"
                                    @click="store.leaderboardModalOpen = true"
                                    class="cursor-pointer text-[11px] font-semibold text-signal hover:underline dark:text-orange-400"
                                >
                                    {{ t('sidebar.dailySeeAll') }}
                                </button>
                            </div>
                            <div
                                v-if="store.leaderboard.length === 0"
                                class="rounded-xl border border-dashed border-paper-border p-4 text-center text-xs text-stone-500 dark:border-carbon-border dark:text-stone-400"
                            >
                                {{ t('sidebar.dailyEmpty') }}
                            </div>
                            <div v-else class="space-y-1.5">
                                <div
                                    v-for="entry in store.leaderboard.slice(0, 5)"
                                    :key="entry.id"
                                    class="flex items-center justify-between rounded-lg border border-paper-border bg-paper/75 px-2.5 py-2 text-xs dark:border-carbon-border dark:bg-carbon/75"
                                >
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span class="font-mono text-[11px] font-bold text-amber-700 dark:text-amber-400">#{{ entry.rank }}</span>
                                        <span class="truncate font-semibold text-stone-800 dark:text-stone-200">{{ entry.player_name }}</span>
                                    </div>
                                    <button
                                        type="button"
                                        @click="store.startReplay(entry.id)"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded bg-signal/15 px-2 py-0.5 font-mono text-[10px] font-bold text-signal hover:bg-signal hover:text-white dark:text-orange-300"
                                    >
                                        <Play class="h-2.5 w-2.5 fill-current" />
                                        {{ formatNumber(entry.score) }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div class="mb-3 flex items-center justify-between px-1">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                                {{ store.mode === 'campaign' ? t('sidebar.campaignHeading') : t('sidebar.communityHeading') }}
                            </h2>
                            <button
                                v-if="store.mode === 'community'"
                                type="button"
                                @click="switchTab('builder')"
                                class="cursor-pointer rounded-lg bg-signal px-2.5 py-1 text-[11px] font-bold text-white hover:bg-signal-hover"
                            >
                                {{ t('sidebar.createLevel') }}
                            </button>
                        </div>

                        <div
                            v-if="store.mode === 'community' && visibleLevelList.length === 0"
                            class="rounded-xl border border-dashed border-paper-border p-6 text-center text-xs text-stone-500 dark:border-carbon-border dark:text-stone-400"
                        >
                            {{ t('sidebar.communityEmpty') }}
                        </div>

                        <div v-else class="max-h-140 space-y-1.5 overflow-y-auto pr-1">
                            <button
                                v-for="(lvl, index) in visibleLevelList"
                                :key="lvl.share_code"
                                type="button"
                                @click="store.selectLevel(lvl.share_code, store.mode)"
                                class="group flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border p-2.5 text-left transition-all"
                                :class="
                                    store.currentLevel?.share_code === lvl.share_code
                                        ? 'border-signal bg-signal/10 ring-1 ring-signal/35'
                                        : 'border-paper-border/80 bg-paper/70 hover:border-stone-400 hover:bg-white dark:border-carbon-border dark:bg-carbon/70 dark:hover:border-stone-600 dark:hover:bg-carbon-soft'
                                "
                            >
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono text-[10px] font-bold text-stone-400">
                                            {{ store.mode === 'campaign' ? String(index + 1).padStart(2, '0') : lvl.share_code }}
                                        </span>
                                        <span class="truncate text-xs font-bold text-stone-900 dark:text-stone-100">
                                            {{ lvl.title }}
                                        </span>
                                        <CheckCircle2
                                            v-if="store.completedCodes.includes(lvl.share_code)"
                                            class="h-3.5 w-3.5 shrink-0 text-teal-600 dark:text-teal-400"
                                        />
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5 font-mono text-[10px] text-stone-500 dark:text-stone-400">
                                        <span>{{ lvl.grid_size }}&times;{{ lvl.grid_size }}</span>
                                        <span>&middot;</span>
                                        <span
                                            class="rounded border px-1 py-0.5 capitalize"
                                            :class="difficultyBadge(lvl.difficulty)"
                                        >
                                            {{ difficultyLabel(lvl.difficulty) }}
                                        </span>
                                        <span v-if="lvl.bridges_count > 0" class="text-signal dark:text-orange-400">
                                            {{ lvl.bridges_count }}B
                                        </span>
                                        <span v-if="lvl.walls_count > 0" class="text-stone-500">
                                            {{ lvl.walls_count }}W
                                        </span>
                                        <span>&middot; {{ lvl.clear_rate }}%</span>
                                    </div>
                                </div>
                                <ChevronRight class="h-4 w-4 shrink-0 text-stone-400 transition-transform group-hover:translate-x-0.5" />
                            </button>

                            <!-- Level 13: Endless Procedural Mode -->
                            <button
                                v-if="store.mode === 'campaign'"
                                type="button"
                                @click="store.startEndless(store.isEndless ? store.endlessStage : 1)"
                                class="group flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border-2 border-dashed p-2.5 text-left transition-all"
                                :class="
                                    store.isEndless
                                        ? 'border-signal bg-signal/15 ring-1 ring-signal/40'
                                        : 'border-amber-500/50 bg-amber-50/70 hover:border-signal hover:bg-signal/10 dark:border-amber-600/40 dark:bg-amber-950/20 dark:hover:border-orange-500'
                                "
                            >
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono text-[10px] font-bold text-signal dark:text-orange-400">
                                            13
                                        </span>
                                        <span class="truncate text-xs font-bold text-stone-900 dark:text-stone-100">
                                            {{ t('sidebar.endlessTitle') }}
                                        </span>
                                        <InfinityIcon class="h-3.5 w-3.5 shrink-0 text-signal dark:text-orange-400" />
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5 font-mono text-[10px] text-stone-600 dark:text-stone-400">
                                        <span>6×6–8×8</span>
                                        <span>&middot;</span>
                                        <span class="rounded border border-signal/35 bg-signal/10 px-1 py-0.5 font-bold text-signal dark:text-orange-300">
                                            {{ t('sidebar.endlessRandomBadge') }}
                                        </span>
                                        <span v-if="store.bestEndlessStreak > 0" class="text-teal-700 dark:text-teal-400">
                                            &middot; {{ t('sidebar.endlessBest', { count: store.bestEndlessStreak }) }}
                                        </span>
                                    </div>
                                </div>
                                <ChevronRight class="h-4 w-4 shrink-0 text-signal transition-transform group-hover:translate-x-0.5 dark:text-orange-400" />
                            </button>
                        </div>
                    </template>
                </section>

                <!-- Center Column: Active Game Board & HUD -->
                <section
                    class="flex flex-col space-y-3"
                    :class="store.inspectorOpen ? 'lg:col-span-5' : 'lg:col-span-8 xl:col-span-9'"
                >
                    <div
                        v-if="store.currentLevel"
                        class="rounded-2xl border border-paper-border bg-paper-card p-4 shadow-xs dark:border-carbon-border dark:bg-carbon-card sm:p-5"
                    >
                        <!-- Level Header + Telemetry HUD -->
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-lg font-bold tracking-tight text-stone-900 dark:text-stone-100">
                                        {{ store.currentLevel.title }}
                                    </h2>
                                    <button
                                        type="button"
                                        @click="copyCurrentShareLink"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-md border border-paper-border bg-paper-soft px-2 py-0.5 font-mono text-[11px] font-bold text-stone-700 transition-colors hover:border-signal hover:text-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-300"
                                        :title="t('board.copyLinkTitle')"
                                    >
                                        <span>{{ store.currentLevel.share_code }}</span>
                                        <Check v-if="copiedShare" class="h-3 w-3 text-teal-600" />
                                        <Copy v-else class="h-3 w-3" />
                                    </button>
                                    <span
                                        class="rounded-md border px-2 py-0.5 font-mono text-[10px] font-bold uppercase"
                                        :class="difficultyBadge(store.currentLevel.difficulty)"
                                    >
                                        {{ difficultyLabel(store.currentLevel.difficulty) }}
                                    </span>
                                </div>
                                <p v-if="store.isEndless" class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-stone-500 dark:text-stone-400">
                                    <span>
                                        {{ t('board.generatedIn') }} <strong class="font-mono text-teal-700 dark:text-teal-400">{{ store.endlessGenerationMs ?? '—' }}ms</strong>
                                    </span>
                                    <span>&middot;</span>
                                    <span>
                                        {{ t('board.streak') }} <strong class="font-mono text-signal dark:text-orange-400">{{ store.endlessStreak }}</strong>
                                        ({{ t('board.best') }} <strong class="font-mono">{{ store.bestEndlessStreak }}</strong>)
                                    </span>
                                </p>
                                <p v-else class="mt-0.5 text-xs text-stone-500 dark:text-stone-400">
                                    {{ t('board.byAuthor') }} <strong>{{ store.currentLevel.author_name }}</strong> &middot;
                                    {{ t('board.clearRate') }} <strong class="font-mono text-teal-700 dark:text-teal-400">{{ store.currentLevel.clear_rate }}%</strong>
                                    ({{ store.currentLevel.clears_count }}/{{ store.currentLevel.attempts_count }})
                                </p>
                            </div>

                            <!-- Live Stats Pills -->
                            <div class="flex flex-wrap items-center gap-2 font-mono text-xs">
                                <div class="rounded-xl border border-paper-border bg-paper px-3 py-1.5 dark:border-carbon-border dark:bg-carbon">
                                    <span class="block text-[9px] uppercase text-stone-400">{{ t('board.statTimer') }}</span>
                                    <span class="flex items-center gap-1 font-bold text-stone-900 dark:text-stone-100">
                                        <Clock class="h-3 w-3 text-signal dark:text-orange-400" />
                                        {{ formatDuration(store.elapsedMs) }}
                                    </span>
                                </div>

                                <div class="rounded-xl border border-paper-border bg-paper px-3 py-1.5 dark:border-carbon-border dark:bg-carbon">
                                    <span class="block text-[9px] uppercase text-stone-400">{{ t('board.statPairs') }}</span>
                                    <span class="font-bold text-signal dark:text-orange-400">
                                        {{ store.progress.connectedCount }}/{{ store.progress.totalPairs }}
                                    </span>
                                </div>

                                <div class="rounded-xl border border-paper-border bg-paper px-3 py-1.5 dark:border-carbon-border dark:bg-carbon">
                                    <span class="block text-[9px] uppercase text-stone-400">{{ t('board.statCoverage') }}</span>
                                    <span
                                        class="font-bold"
                                        :class="store.progress.coveragePct >= 100 ? 'text-teal-600 dark:text-teal-400' : 'text-amber-600 dark:text-amber-400'"
                                    >
                                        {{ store.progress.coveragePct }}%
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Coverage Progress Bar -->
                        <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-paper-soft dark:bg-carbon-soft">
                            <div
                                class="h-full rounded-full bg-linear-to-r from-signal via-amber-500 to-teal-600 transition-all duration-200"
                                :style="{ width: `${store.progress.coveragePct}%` }"
                            />
                        </div>

                        <!-- Endless Procedural Controls Strip -->
                        <div
                            v-if="store.isEndless"
                            class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-400/50 bg-amber-50/70 px-3 py-2 text-xs dark:border-amber-700/50 dark:bg-amber-950/25"
                        >
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="font-mono text-[10px] font-bold uppercase text-amber-800 dark:text-amber-300">
                                    {{ t('board.gridLabel') }}
                                </span>
                                <button
                                    v-for="opt in [null, 5, 6, 7, 8]"
                                    :key="String(opt)"
                                    type="button"
                                    :disabled="store.generatingEndless"
                                    @click="store.rerollEndlessMap(opt)"
                                    class="cursor-pointer rounded-md border px-2 py-0.5 font-mono text-[11px] font-bold transition-colors"
                                    :class="
                                        store.endlessGridPref === opt
                                            ? 'border-signal bg-signal text-white'
                                            : 'border-paper-border bg-white text-stone-600 hover:border-signal dark:border-carbon-border dark:bg-carbon dark:text-stone-300'
                                    "
                                >
                                    {{ opt === null ? t('board.gridAuto') : `${opt}×${opt}` }}
                                </button>
                            </div>

                            <button
                                type="button"
                                :disabled="store.generatingEndless"
                                @click="store.rerollEndlessMap()"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-stone-900 px-2.5 py-1 text-[11px] font-bold text-white transition-colors hover:bg-signal disabled:opacity-50 dark:bg-signal dark:hover:bg-signal-hover"
                            >
                                <Shuffle class="h-3 w-3" :class="{ 'animate-spin': store.generatingEndless }" />
                                <span>{{ t('board.rerollMap') }}</span>
                            </button>
                        </div>

                        <!-- Replay Banner when Watching Replay -->
                        <div
                            v-if="store.replayState.active"
                            class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-signal/40 bg-signal/10 px-3.5 py-2 text-xs"
                        >
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-2 w-2 animate-pulse rounded-full bg-signal" />
                                <span class="font-bold text-stone-900 dark:text-orange-200">
                                    {{ t('board.watchReplayPrefix') }} {{ store.replayState.run?.player_name }}
                                </span>
                                <span class="font-mono text-[11px] text-stone-600 dark:text-stone-300">
                                    ({{ formatNumber(store.replayState.run?.score) }} {{ t('board.pts') }} · {{ formatDuration(store.replayState.run?.duration_ms) }})
                                </span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="store.toggleReplayPause()"
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-signal px-2.5 py-1 text-[11px] font-bold text-white hover:bg-signal-hover"
                                >
                                    <Pause v-if="store.replayState.playing" class="h-3 w-3" />
                                    <Play v-else class="h-3 w-3 fill-current" />
                                    <span>{{ store.replayState.playing ? t('board.replayPause') : t('board.replayPlay') }}</span>
                                </button>
                                <button
                                    type="button"
                                    @click="store.stopReplay()"
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-paper-border bg-white px-2.5 py-1 text-[11px] font-semibold text-stone-700 hover:bg-paper-soft dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                                >
                                    <X class="h-3 w-3" />
                                    <span>{{ t('board.replayExit') }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- 60FPS FLOW BOARD -->
                        <div class="relative mt-4">
                            <FlowBoard
                                :grid-size="store.currentLevel.grid_size"
                                :board-config="store.currentLevel.board_config"
                                :paths="store.activePaths"
                                :theme="store.theme"
                                :readonly="store.replayState.active || Boolean(store.victoryResult) || store.isSubmitting"
                                :power-surge-tick="store.powerSurgeTick"
                                @before-drag="store.pushUndoSnapshot()"
                                @update:paths="store.applyPaths($event, false)"
                                @move-completed="store.movesCount += 1"
                                @all-connected="store.submitSolution()"
                                @blocked="handleBlocked"
                            />

                            <!-- Server-Verified Victory Overlay -->
                            <div
                                v-if="store.victoryResult && !store.replayState.active"
                                class="mt-4 rounded-2xl border border-teal-500/50 bg-teal-500/10 p-4 shadow-sm dark:border-teal-700/70 dark:bg-teal-950/35"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div class="flex items-center gap-2">
                                            <span class="inline-flex items-center gap-1 rounded-full bg-teal-700 px-2.5 py-0.5 font-mono text-[10px] font-bold text-white">
                                                <ShieldCheck class="h-3 w-3" />
                                                {{ t('board.serverVerified') }}
                                            </span>
                                            <span class="inline-flex items-center gap-0.5">
                                                <Star
                                                    v-for="n in 3"
                                                    :key="n"
                                                    class="h-4 w-4"
                                                    :class="
                                                        n <= store.victoryResult.run.stars
                                                            ? 'fill-amber-500 text-amber-500'
                                                            : 'text-stone-300 dark:text-stone-700'
                                                    "
                                                />
                                            </span>
                                        </div>
                                        <h3 class="mt-1.5 text-base font-bold text-stone-900 dark:text-stone-100">
                                            {{ t('board.victoryHeading') }}
                                            <span class="font-mono text-signal dark:text-orange-400">
                                                {{ formatNumber(store.victoryResult.run.score) }} {{ t('board.pts') }}
                                            </span>
                                        </h3>
                                        <p class="mt-0.5 font-mono text-[11px] text-stone-600 dark:text-stone-300">
                                            {{ t('board.victoryTime') }} {{ formatDuration(store.victoryResult.run.duration_ms) }} &middot;
                                            {{ t('board.victoryCoverage') }} {{ store.victoryResult.run.coverage_pct }}% &middot;
                                            {{ t('board.victoryHash') }} {{ String(store.victoryResult.run.verified_hash).slice(0, 12) }}…
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            v-if="!store.isEndless"
                                            type="button"
                                            @click="store.leaderboardModalOpen = true"
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-paper-border bg-white px-3 py-2 text-xs font-bold text-stone-700 hover:border-amber-500 dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                                        >
                                            <Trophy class="h-3.5 w-3.5 text-amber-500" />
                                            {{ t('board.btnLeaderboard') }}
                                        </button>
                                        <button
                                            type="button"
                                            @click="store.resetBoard()"
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-paper-border bg-white px-3 py-2 text-xs font-bold text-stone-700 hover:border-signal dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                                        >
                                            <RotateCcw class="h-3.5 w-3.5" />
                                            {{ t('board.btnRetry') }}
                                        </button>
                                        <button
                                            v-if="hasNextCampaign"
                                            type="button"
                                            :disabled="store.generatingEndless"
                                            @click="store.selectNextCampaignLevel()"
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-signal px-3.5 py-2 text-xs font-bold text-white shadow-sm hover:bg-signal-hover disabled:opacity-50"
                                        >
                                            <span v-if="store.isEndless">
                                                {{ t('board.btnNextEndless', { stage: store.endlessStage + 1 }) }}
                                            </span>
                                            <span v-else-if="isLastCampaignLevel">
                                                {{ t('board.btnContinueEndless') }}
                                            </span>
                                            <span v-else>{{ t('board.btnNextLevel') }}</span>
                                            <ChevronRight class="h-4 w-4" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Bottom Action Bar -->
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-paper-border pt-4 dark:border-carbon-border">
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    :disabled="store.undoStack.length === 0 || store.replayState.active || Boolean(store.victoryResult)"
                                    @click="store.undo()"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-paper-border bg-paper px-3 py-2 text-xs font-semibold text-stone-700 transition-colors hover:border-stone-500 hover:bg-white disabled:cursor-not-allowed disabled:opacity-45 dark:border-carbon-border dark:bg-carbon dark:text-stone-200 dark:hover:border-stone-500"
                                >
                                    <Undo2 class="h-3.5 w-3.5" />
                                    <span>{{ t('board.btnUndo') }}</span>
                                </button>

                                <button
                                    type="button"
                                    @click="store.resetBoard()"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-paper-border bg-paper px-3 py-2 text-xs font-semibold text-stone-700 transition-colors hover:border-stone-500 hover:bg-white dark:border-carbon-border dark:bg-carbon dark:text-stone-200 dark:hover:border-stone-500"
                                >
                                    <RotateCcw class="h-3.5 w-3.5" />
                                    <span>{{ t('board.btnReset') }}</span>
                                </button>

                                <button
                                    type="button"
                                    :disabled="store.replayState.active || Boolean(store.victoryResult)"
                                    @click="store.requestHint()"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-amber-400/70 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-900 transition-colors hover:bg-amber-100 disabled:cursor-not-allowed disabled:opacity-45 dark:border-amber-700/60 dark:bg-amber-950/40 dark:text-amber-300 dark:hover:bg-amber-900/50"
                                    :title="t('board.btnHintTitle')"
                                >
                                    <Lightbulb class="h-3.5 w-3.5" />
                                    <span>{{ t('board.btnHint') }}</span>
                                </button>
                            </div>

                            <button
                                v-if="store.isEndless"
                                type="button"
                                :disabled="store.generatingEndless"
                                @click="store.nextEndlessStage()"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-stone-900 px-3.5 py-2 text-xs font-bold text-white transition-colors hover:bg-signal disabled:opacity-50 dark:bg-signal dark:hover:bg-signal-hover"
                            >
                                <Shuffle class="h-3.5 w-3.5" />
                                <span>{{ t('board.btnSkipEndless', { stage: store.endlessStage + 1 }) }}</span>
                            </button>

                            <button
                                v-else
                                type="button"
                                @click="store.leaderboardModalOpen = true"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-stone-900 px-3.5 py-2 text-xs font-bold text-white transition-colors hover:bg-signal dark:bg-signal dark:hover:bg-signal-hover"
                            >
                                <Trophy class="h-3.5 w-3.5 text-amber-400 dark:text-amber-100" />
                                <span>{{ t('board.btnLeaderboardReplay', { count: store.leaderboard.length }) }}</span>
                            </button>
                        </div>
                    </div>

                    <div
                        v-else
                        class="flex h-96 items-center justify-center rounded-2xl border border-paper-border bg-paper-card text-sm text-stone-500 dark:border-carbon-border dark:bg-carbon-card"
                    >
                        {{ t('board.loadingCircuit') }}
                    </div>
                </section>

                <!-- Optional Right Column: Verifier Inspector -->
                <div v-if="store.inspectorOpen" class="lg:col-span-4">
                    <VerifierInspector />
                </div>
            </div>
        </main>

        <!-- Leaderboard + Watch Replay Modal -->
        <LeaderboardModal />

        <!-- Secret Admin Reset Modal (/reset) -->
        <ResetModal />
    </div>
</template>
