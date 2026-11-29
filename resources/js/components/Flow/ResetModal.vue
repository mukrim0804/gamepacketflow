<script setup>
import { ref } from 'vue';
import { AlertTriangle, Eye, EyeOff, Lock, RotateCcw, Trash2, X } from 'lucide-vue-next';
import { useGameStore } from '@/stores/gameStore';

const store = useGameStore();

const password = ref('');
const showPassword = ref(false);
const scope = ref('runs_only'); // runs_only | factory_reset
const submitting = ref(false);
const errorMsg = ref('');

function cleanUrlToHome() {
    if (typeof window !== 'undefined' && window.location.pathname === '/reset') {
        window.history.replaceState({}, '', '/');
    }
}

function closeModal() {
    if (submitting.value) return;
    password.value = '';
    errorMsg.value = '';
    store.resetModalOpen = false;
    cleanUrlToHome();
}

async function handleSubmit() {
    if (!password.value.trim()) {
        errorMsg.value = 'Masukkan password admin terlebih dahulu.';
        return;
    }

    submitting.value = true;
    errorMsg.value = '';
    try {
        const res = await store.executeAdminReset({
            password: password.value,
            scope: scope.value,
        });

        if (res.ok && res.data?.reset) {
            password.value = '';
            store.resetModalOpen = false;
            cleanUrlToHome();
        } else {
            errorMsg.value = res.data?.message || `Reset gagal (HTTP ${res.status}).`;
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div
        v-if="store.resetModalOpen"
        class="fixed inset-0 z-50 flex items-center justify-center bg-stone-950/75 p-4 backdrop-blur-xs"
        @click.self="closeModal"
    >
        <div class="w-full max-w-md overflow-hidden rounded-2xl border border-rose-500/40 bg-paper-card shadow-2xl dark:border-rose-800/70 dark:bg-carbon-card">
            <!-- Header -->
            <div class="flex items-center justify-between border-b border-paper-border bg-rose-50/70 px-5 py-4 dark:border-carbon-border dark:bg-rose-950/30">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-600 text-white shadow-xs">
                        <Lock class="h-5 w-5" />
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-stone-900 dark:text-stone-100">
                            Panel Reset Rahasia
                        </h2>
                        <p class="font-mono text-[11px] text-rose-700 dark:text-rose-300">
                            /reset · Otorisasi Admin Diperlukan
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="closeModal"
                    class="cursor-pointer rounded-lg p-1.5 text-stone-400 transition-colors hover:bg-paper-soft hover:text-stone-800 dark:hover:bg-carbon-soft dark:hover:text-white"
                    aria-label="Tutup popup reset"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Form Body -->
            <form @submit.prevent="handleSubmit" class="space-y-4 p-5">
                <div class="flex items-start gap-2.5 rounded-xl border border-amber-400/60 bg-amber-50/80 p-3 text-xs text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-200">
                    <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400" />
                    <p class="leading-relaxed">
                        Tindakan ini akan menghapus progres pemain di database server dan progres lokal browser ini.
                    </p>
                </div>

                <!-- Scope Choice -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold uppercase tracking-wider text-stone-500 dark:text-stone-400">
                        Mode Penghapusan
                    </label>

                    <label
                        class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-xs transition-colors"
                        :class="
                            scope === 'runs_only'
                                ? 'border-rose-500 bg-rose-500/10'
                                : 'border-paper-border bg-paper/70 dark:border-carbon-border dark:bg-carbon/70'
                        "
                    >
                        <input
                            v-model="scope"
                            type="radio"
                            value="runs_only"
                            class="mt-0.5 accent-rose-600"
                        />
                        <div>
                            <div class="font-bold text-stone-900 dark:text-stone-100">
                                Hapus Semua Progres &amp; Leaderboard (0 Bersih)
                            </div>
                            <p class="mt-0.5 text-[11px] text-stone-600 dark:text-stone-400">
                                Menghapus seluruh entri <code>level_runs</code>, mereset <code>attempts/clears/best_time</code> jadi 0, dan menghapus ceklis selesai lokal.
                            </p>
                        </div>
                    </label>

                    <label
                        class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-xs transition-colors"
                        :class="
                            scope === 'factory_reset'
                                ? 'border-rose-500 bg-rose-500/10'
                                : 'border-paper-border bg-paper/70 dark:border-carbon-border dark:bg-carbon/70'
                        "
                    >
                        <input
                            v-model="scope"
                            type="radio"
                            value="factory_reset"
                            class="mt-0.5 accent-rose-600"
                        />
                        <div>
                            <div class="font-bold text-stone-900 dark:text-stone-100">
                                Factory Reset + Re-seed Demo Awal
                            </div>
                            <p class="mt-0.5 text-[11px] text-stone-600 dark:text-stone-400">
                                Menghapus seluruh progres &amp; level buatan pengunjung, lalu mengisi ulang 12 Campaign, 3 Community starter, Daily, dan leaderboard contoh.
                            </p>
                        </div>
                    </label>
                </div>

                <!-- Password Input -->
                <div>
                    <label
                        for="pf-reset-password"
                        class="mb-1.5 block text-xs font-bold text-stone-700 dark:text-stone-200"
                    >
                        Password Admin
                    </label>
                    <div class="relative">
                        <input
                            id="pf-reset-password"
                            v-model="password"
                            :type="showPassword ? 'text' : 'password'"
                            autocomplete="current-password"
                            placeholder="Masukkan password reset..."
                            class="w-full rounded-xl border border-paper-border bg-paper px-3.5 py-2.5 pr-10 font-mono text-sm text-stone-900 focus:border-rose-500 focus:outline-none dark:border-carbon-border dark:bg-carbon dark:text-stone-100"
                            autofocus
                        />
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            class="absolute inset-y-0 right-2.5 flex cursor-pointer items-center text-stone-400 hover:text-stone-700 dark:hover:text-stone-200"
                            :aria-label="showPassword ? 'Sembunyikan password' : 'Lihat password'"
                        >
                            <EyeOff v-if="showPassword" class="h-4 w-4" />
                            <Eye v-else class="h-4 w-4" />
                        </button>
                    </div>
                </div>

                <!-- Error -->
                <p
                    v-if="errorMsg"
                    class="rounded-xl border border-rose-400/50 bg-rose-500/10 px-3 py-2 text-xs font-semibold text-rose-700 dark:text-rose-300"
                >
                    {{ errorMsg }}
                </p>

                <!-- Actions -->
                <div class="flex items-center justify-end gap-2 pt-1">
                    <button
                        type="button"
                        :disabled="submitting"
                        @click="closeModal"
                        class="cursor-pointer rounded-xl border border-paper-border bg-white px-4 py-2 text-xs font-semibold text-stone-700 hover:bg-paper-soft dark:border-carbon-border dark:bg-carbon-soft dark:text-stone-200"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition-colors hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-55"
                    >
                        <RotateCcw v-if="submitting" class="h-3.5 w-3.5 animate-spin" />
                        <Trash2 v-else class="h-3.5 w-3.5" />
                        <span>{{ submitting ? 'Menghapus...' : 'Konfirmasi Reset Semua' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
