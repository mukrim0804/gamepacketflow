<script setup lang="ts">
import { ref } from 'vue';
import { ShieldAlert, ShieldCheck, Terminal, X, CheckCircle2, XCircle, Bug, KeyRound } from 'lucide-vue-next';
import { useGameStore } from '@/stores/gameStore';
import { useI18n } from '@/i18n';

const store = useGameStore();
const { t } = useI18n();
const expandedLogId = ref<string | null>(null);

function toggleLog(id: string): void {
    expandedLogId.value = expandedLogId.value === id ? null : id;
}

function getCheckLabel(key: string): string {
    const translated = t(`inspector.checks.${key}`);
    return translated === `inspector.checks.${key}` ? key : translated;
}
</script>

<template>
    <aside
        v-if="store.inspectorOpen"
        class="flex h-full flex-col overflow-hidden rounded-2xl border border-paper-border bg-paper-card shadow-xs dark:border-carbon-border dark:bg-carbon-card"
    >
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-paper-border px-4 py-3 dark:border-carbon-border">
            <div class="flex items-center gap-2">
                <Terminal class="h-4 w-4 text-signal dark:text-orange-400" />
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-stone-900 dark:text-stone-100">
                        {{ t('inspector.title') }}
                    </h3>
                    <p class="text-[11px] text-stone-500 dark:text-stone-400">
                        {{ t('inspector.subtitle') }}
                    </p>
                </div>
            </div>
            <button
                type="button"
                @click="store.inspectorOpen = false"
                class="cursor-pointer rounded-lg p-1 text-stone-400 hover:bg-paper-soft hover:text-stone-800 dark:hover:bg-carbon-soft dark:hover:text-white"
                :aria-label="t('inspector.closeAria')"
            >
                <X class="h-4 w-4" />
            </button>
        </div>

        <div class="flex-1 space-y-4 overflow-y-auto p-4 text-xs">
            <!-- Active HMAC Run Token -->
            <div class="rounded-xl border border-paper-border bg-paper/75 p-3 dark:border-carbon-border dark:bg-carbon/75">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-1.5 font-mono text-[10px] font-bold uppercase text-stone-800 dark:text-stone-200">
                        <KeyRound class="h-3.5 w-3.5 text-signal dark:text-orange-400" />
                        {{ t('inspector.hmacTitle') }}
                    </span>
                    <span class="rounded-full bg-teal-700/15 px-2 py-0.5 font-mono text-[10px] font-bold text-teal-800 dark:text-teal-300">
                        {{ store.runToken ? t('inspector.statusSigned') : t('inspector.statusPending') }}
                    </span>
                </div>
                <p class="mt-1.5 break-all font-mono text-[10px] text-stone-500 dark:text-stone-400">
                    {{ store.runToken || t('inspector.tokenLoading') }}
                </p>
            </div>

            <!-- Live Anti-Cheat Simulator Buttons -->
            <div class="rounded-xl border border-rose-300/80 bg-rose-50/70 p-3 dark:border-rose-900/50 dark:bg-rose-950/25">
                <div class="flex items-center gap-1.5 font-bold text-rose-800 dark:text-rose-300">
                    <Bug class="h-3.5 w-3.5" />
                    <span>{{ t('inspector.simTitle') }}</span>
                </div>
                <p class="mt-1 text-[11px] leading-relaxed text-stone-600 dark:text-stone-400">
                    {{ t('inspector.simDescPrefix') }} <code class="font-mono">FlowSolutionVerifier</code> {{ t('inspector.simDescSuffix') }}
                </p>
                <div class="mt-2.5 flex flex-wrap gap-2">
                    <button
                        type="button"
                        @click="store.simulateCheatSubmission('wall_diagonal')"
                        class="cursor-pointer rounded-lg border border-rose-300 bg-white px-2.5 py-1.5 font-mono text-[11px] font-semibold text-rose-700 transition-colors hover:bg-rose-600 hover:text-white dark:border-rose-800 dark:bg-carbon dark:text-rose-300 dark:hover:bg-rose-600 dark:hover:text-white"
                    >
                        {{ t('inspector.simTeleport') }}
                    </button>
                    <button
                        type="button"
                        @click="store.simulateCheatSubmission('forged_token')"
                        class="cursor-pointer rounded-lg border border-rose-300 bg-white px-2.5 py-1.5 font-mono text-[11px] font-semibold text-rose-700 transition-colors hover:bg-rose-600 hover:text-white dark:border-rose-800 dark:bg-carbon dark:text-rose-300 dark:hover:bg-rose-600 dark:hover:text-white"
                    >
                        {{ t('inspector.simForgedHmac') }}
                    </button>
                </div>
            </div>

            <!-- Last Deterministic Verification Summary -->
            <div
                v-if="store.lastVerification"
                class="rounded-xl border p-3"
                :class="
                    store.lastVerification.ok
                        ? 'border-teal-400/70 bg-teal-50/70 dark:border-teal-800/70 dark:bg-teal-950/30'
                        : 'border-rose-300/80 bg-rose-50/70 dark:border-rose-800/70 dark:bg-rose-950/30'
                "
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 font-mono text-[11px] font-bold"
                        :class="store.lastVerification.ok ? 'text-teal-800 dark:text-teal-300' : 'text-rose-800 dark:text-rose-300'"
                    >
                        <ShieldCheck v-if="store.lastVerification.ok" class="h-4 w-4" />
                        <ShieldAlert v-else class="h-4 w-4" />
                        HTTP {{ store.lastVerification.status }} · {{ store.lastVerification.data?.status }}
                    </span>
                </div>

                <!-- 7 Geometric Checks -->
                <div
                    v-if="store.lastVerification.data?.verification?.checks || store.lastVerification.data?.checks"
                    class="mt-2.5 space-y-1"
                >
                    <div
                        v-for="(passed, key) in (store.lastVerification.data?.verification?.checks || store.lastVerification.data?.checks)"
                        :key="key"
                        class="flex items-center justify-between rounded-lg bg-white/85 px-2 py-1 font-mono text-[10px] dark:bg-carbon/85"
                    >
                        <span class="text-stone-700 dark:text-stone-300">{{ getCheckLabel(key) }}</span>
                        <span class="inline-flex items-center gap-1 font-bold" :class="passed ? 'text-teal-700 dark:text-teal-400' : 'text-rose-600 dark:text-rose-400'">
                            <CheckCircle2 v-if="passed" class="h-3 w-3" />
                            <XCircle v-else class="h-3 w-3" />
                            {{ passed ? t('inspector.pass') : t('inspector.fail') }}
                        </span>
                    </div>
                </div>

                <!-- SHA-256 Verified Checksum -->
                <div
                    v-if="store.lastVerification.data?.verification?.verified_hash"
                    class="mt-2.5 rounded-lg bg-stone-900 p-2 font-mono text-[10px] text-amber-300"
                >
                    <div class="text-[9px] uppercase tracking-wider text-stone-400">{{ t('inspector.checksumLabel') }}</div>
                    <div class="mt-0.5 break-all">{{ store.lastVerification.data.verification.verified_hash }}</div>
                </div>

                <p
                    v-if="!store.lastVerification.ok && store.lastVerification.data?.message"
                    class="mt-2 font-mono text-[11px] text-rose-700 dark:text-rose-300"
                >
                    {{ store.lastVerification.data.message }}
                </p>
            </div>

            <!-- Chronological API Logs -->
            <div>
                <div class="mb-2 flex items-center justify-between">
                    <span class="font-mono text-[10px] font-bold uppercase tracking-wider text-stone-500">
                        {{ t('inspector.telemetryHeader', { count: store.inspectorLogs.length }) }}
                    </span>
                </div>

                <div v-if="store.inspectorLogs.length === 0" class="text-[11px] text-stone-500">
                    {{ t('inspector.emptyLogs') }}
                </div>

                <div v-else class="space-y-2">
                    <div
                        v-for="log in store.inspectorLogs"
                        :key="log.id"
                        class="overflow-hidden rounded-xl border border-paper-border bg-paper/75 dark:border-carbon-border dark:bg-carbon/75"
                    >
                        <button
                            type="button"
                            @click="toggleLog(log.id)"
                            class="flex w-full cursor-pointer items-start justify-between gap-2 px-3 py-2 text-left"
                        >
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 font-mono text-[10px]">
                                    <span
                                        class="rounded px-1.5 py-0.5 font-bold"
                                        :class="
                                            log.ok
                                                ? 'bg-teal-700/15 text-teal-800 dark:text-teal-300'
                                                : 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                        "
                                    >
                                        {{ log.status }}
                                    </span>
                                    <span class="font-bold text-stone-800 dark:text-stone-200">{{ log.action }}</span>
                                    <span class="text-stone-400">{{ log.timestamp }}</span>
                                </div>
                                <div class="mt-1 truncate text-[11px] text-stone-600 dark:text-stone-400">
                                    {{ log.summary }}
                                </div>
                            </div>
                        </button>

                        <div
                            v-if="expandedLogId === log.id"
                            class="border-t border-paper-border bg-stone-900 p-2.5 font-mono text-[10px] text-stone-200 dark:border-carbon-border"
                        >
                            <div class="text-orange-400">{{ log.method }} {{ log.endpoint }}</div>
                            <div class="mt-1.5 text-[9px] uppercase text-stone-400">{{ t('inspector.responseJsonLabel') }}</div>
                            <pre class="mt-0.5 max-h-48 overflow-auto whitespace-pre-wrap break-all text-[10px] text-amber-200">{{ JSON.stringify(log.response, null, 2) }}</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </aside>
</template>
