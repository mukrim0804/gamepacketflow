<script setup lang="ts">
import { ref } from 'vue';
import { ChevronDown, ShieldCheck } from 'lucide-vue-next';
import { useI18n } from '@/i18n';

const { t } = useI18n();
const isOpen = ref<boolean>(true);
</script>

<template>
    <section
        class="overflow-hidden rounded-2xl border border-paper-border bg-paper-card shadow-xs transition-colors dark:border-carbon-border dark:bg-carbon-card"
        :aria-label="t('guide.ariaLabel')"
    >
        <div
            class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 sm:px-5"
            :class="isOpen ? 'border-b border-paper-border bg-paper-soft/75 dark:border-carbon-border dark:bg-carbon-soft/75' : ''"
        >
            <div class="flex flex-wrap items-center gap-2 text-xs text-stone-600 dark:text-stone-300">
                <span>
                    {{ t('guide.summaryLead') }}
                    <strong class="font-semibold text-stone-900 dark:text-stone-100">{{ t('guide.summaryStrong') }}</strong>.
                </span>
            </div>

            <button
                type="button"
                @click="isOpen = !isOpen"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-paper-border bg-white px-3 py-1 text-[11px] font-semibold text-stone-700 transition-colors hover:border-signal hover:text-signal dark:border-carbon-border dark:bg-carbon dark:text-stone-200 dark:hover:border-orange-400 dark:hover:text-orange-300"
            >
                <span>{{ isOpen ? t('guide.hideBtn') : t('guide.showBtn') }}</span>
                <ChevronDown class="h-3.5 w-3.5 transition-transform" :class="isOpen ? 'rotate-180' : ''" />
            </button>
        </div>

        <div v-if="isOpen" class="grid grid-cols-1 gap-2.5 p-3.5 sm:grid-cols-3 sm:px-5">
            <div class="flex items-start gap-2.5 rounded-xl border border-paper-border/80 bg-paper/75 p-3 dark:border-carbon-border dark:bg-carbon/70">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-signal/15 font-mono text-xs font-bold text-signal dark:text-orange-400">
                    01
                </span>
                <div class="text-xs leading-relaxed">
                    <div class="font-bold text-stone-900 dark:text-stone-100">{{ t('guide.step1Title') }}</div>
                    <p class="mt-0.5 text-[11px] text-stone-600 dark:text-stone-400">
                        {{ t('guide.step1Prefix') }}<code class="font-mono">A&ndash;H</code>{{ t('guide.step1Suffix') }}
                    </p>
                </div>
            </div>

            <div class="flex items-start gap-2.5 rounded-xl border border-paper-border/80 bg-paper/75 p-3 dark:border-carbon-border dark:bg-carbon/70">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-amber-600/15 font-mono text-xs font-bold text-amber-800 dark:text-amber-400">
                    02
                </span>
                <div class="text-xs leading-relaxed">
                    <div class="font-bold text-stone-900 dark:text-stone-100">{{ t('guide.step2Title') }}</div>
                    <p class="mt-0.5 text-[11px] text-stone-600 dark:text-stone-400">
                        {{ t('guide.step2Part1') }} <strong>{{ t('guide.step2Wall') }}</strong> {{ t('guide.step2Part2') }} <strong>{{ t('guide.step2Bridge') }}</strong> {{ t('guide.step2Part3') }}
                    </p>
                </div>
            </div>

            <div class="flex items-start gap-2.5 rounded-xl border border-paper-border/80 bg-paper/75 p-3 dark:border-carbon-border dark:bg-carbon/70">
                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-teal-700/15 font-mono text-xs font-bold text-teal-800 dark:text-teal-300">
                    03
                </span>
                <div class="text-xs leading-relaxed">
                    <div class="flex items-center gap-1 font-bold text-stone-900 dark:text-stone-100">
                        <ShieldCheck class="h-3.5 w-3.5 text-teal-600 dark:text-teal-400" />
                        <span>{{ t('guide.step3Title') }}</span>
                    </div>
                    <p class="mt-0.5 text-[11px] text-stone-600 dark:text-stone-400">
                        {{ t('guide.step3Part1') }} <strong>{{ t('guide.step3Replay') }}</strong> {{ t('guide.step3Part2') }} <strong>{{ t('guide.step3Inspector') }}</strong> {{ t('guide.step3Part3') }} <strong>{{ t('guide.step3Builder') }}</strong>.
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>
