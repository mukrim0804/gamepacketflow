<script setup lang="ts">
import { Trophy, Play, Star, ShieldCheck, X, Clock } from 'lucide-vue-next';
import { useGameStore } from '@/stores/gameStore';
import { formatDuration } from '@/utils/flowRules';
import { useI18n } from '@/i18n';

const store = useGameStore();
const { t, formatNumber } = useI18n();

function rankBadgeClass(rank: number): string {
    if (rank === 1) return 'bg-amber-500/20 text-amber-800 dark:text-amber-300 border-amber-500/40';
    if (rank === 2) return 'bg-stone-300/60 text-stone-800 dark:bg-stone-700/50 dark:text-stone-200 border-stone-400/50';
    if (rank === 3) return 'bg-orange-500/20 text-orange-800 dark:text-orange-300 border-orange-500/40';
    return 'bg-paper-soft text-stone-600 dark:bg-carbon-soft dark:text-stone-400 border-paper-border dark:border-carbon-border';
}
</script>

<template>
    <div
        v-if="store.leaderboardModalOpen"
        class="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/65 p-4 backdrop-blur-xs"
        @click.self="store.leaderboardModalOpen = false"
    >
        <div class="flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-paper-border bg-paper-card shadow-2xl dark:border-carbon-border dark:bg-carbon-card">
            <!-- Header -->
            <div class="flex items-center justify-between border-b border-paper-border px-5 py-4 dark:border-carbon-border">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-amber-500/15 text-amber-700 dark:text-amber-400">
                        <Trophy class="h-5 w-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-stone-900 dark:text-stone-100">
                            {{ t('leaderboard.title') }}
                        </h2>
                        <p class="text-xs text-stone-500 dark:text-stone-400">
                            {{ store.currentLevel?.title }} &middot;
                            <span class="font-mono font-semibold">{{ store.currentLevel?.share_code }}</span>
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="store.leaderboardModalOpen = false"
                    class="cursor-pointer rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-paper-soft hover:text-stone-800 dark:hover:bg-carbon-soft dark:hover:text-white"
                    :aria-label="t('leaderboard.closeAria')"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- List -->
            <div class="overflow-y-auto p-4 sm:p-5">
                <div
                    v-if="store.leaderboard.length === 0"
                    class="rounded-xl border border-dashed border-paper-border p-8 text-center text-sm text-stone-500 dark:border-carbon-border dark:text-stone-400"
                >
                    {{ t('leaderboard.empty') }}
                </div>

                <div v-else class="space-y-2">
                    <div
                        v-for="entry in store.leaderboard"
                        :key="entry.id"
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-paper-border bg-paper/70 px-3.5 py-2.5 transition-colors hover:border-signal/60 dark:border-carbon-border dark:bg-carbon/70"
                    >
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border font-mono text-xs font-bold"
                                :class="rankBadgeClass(entry.rank)"
                            >
                                #{{ entry.rank }}
                            </span>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="truncate text-sm font-bold text-stone-900 dark:text-stone-100">
                                        {{ entry.player_name }}
                                    </span>
                                    <span class="inline-flex items-center gap-0.5 text-amber-500">
                                        <Star
                                            v-for="n in 3"
                                            :key="n"
                                            class="h-3 w-3"
                                            :class="n <= entry.stars ? 'fill-amber-500 text-amber-500' : 'text-stone-300 dark:text-stone-700'"
                                        />
                                    </span>
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-2.5 font-mono text-[11px] text-stone-500 dark:text-stone-400">
                                    <span class="inline-flex items-center gap-1">
                                        <Clock class="h-3 w-3" />
                                        {{ formatDuration(entry.duration_ms) }}
                                    </span>
                                    <span>{{ entry.coverage_pct }}% {{ t('leaderboard.covSuffix') }}</span>
                                    <span class="inline-flex items-center gap-1 text-teal-700 dark:text-teal-400" :title="`SHA-256: ${entry.verified_hash}`">
                                        <ShieldCheck class="h-3 w-3" />
                                        {{ String(entry.verified_hash || '').slice(0, 8) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <div class="text-right">
                                <div class="font-mono text-sm font-bold text-signal dark:text-orange-400">
                                    {{ formatNumber(entry.score) }}
                                </div>
                                <div class="text-[10px] uppercase tracking-wider text-stone-400">{{ t('leaderboard.ptsLabel') }}</div>
                            </div>

                            <button
                                type="button"
                                @click="store.startReplay(entry.id)"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-stone-900 px-3 py-1.5 text-xs font-semibold text-white shadow-xs transition-colors hover:bg-signal dark:bg-signal dark:hover:bg-signal-hover"
                            >
                                <Play class="h-3.5 w-3.5 fill-current" />
                                <span>{{ t('leaderboard.watchReplay') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
