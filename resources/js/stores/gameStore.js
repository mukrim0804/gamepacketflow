import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { audioEngine } from '@/utils/audioEngine';
import { clonePaths, computeBoardProgress } from '@/utils/flowRules';

const STORAGE_KEYS = {
    theme: 'packetflow_theme_v2',
    sound: 'packetflow_sound',
    playerName: 'packetflow_player_name',
    completed: 'packetflow_completed_codes',
};

function loadStorage(key, fallback) {
    try {
        const val = localStorage.getItem(key);
        return val !== null ? val : fallback;
    } catch {
        return fallback;
    }
}

function saveStorage(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch {
        // Ignore storage quota errors
    }
}

export const useGameStore = defineStore('packetflow', () => {
    // UI & preferences
    const mode = ref('campaign'); // campaign | daily | community | builder
    const theme = ref(loadStorage(STORAGE_KEYS.theme, 'light'));
    const soundEnabled = ref(loadStorage(STORAGE_KEYS.sound, 'true') !== 'false');
    const playerName = ref(loadStorage(STORAGE_KEYS.playerName, 'Guest Router'));
    const showGuideBanner = ref(true);
    const inspectorOpen = ref(false);
    const leaderboardModalOpen = ref(false);
    const toastMessage = ref('');
    const toastType = ref('info'); // info | success | error

    // Catalogs
    const campaignLevels = ref([]);
    const communityLevels = ref([]);
    const dailyMeta = ref({ date: null, level: null });
    const completedCodes = ref(
        (() => {
            try {
                return JSON.parse(loadStorage(STORAGE_KEYS.completed, '[]'));
            } catch {
                return [];
            }
        })()
    );

    // Active gameplay state
    const loadingLevel = ref(false);
    const currentLevel = ref(null);
    const leaderboard = ref([]);
    const runToken = ref(null);
    const runStartedAt = ref(null);
    const elapsedMs = ref(0);
    const movesCount = ref(0);
    const usedHint = ref(false);
    const hintedColors = ref([]);
    const paths = ref({});
    const undoStack = ref([]);
    const isSubmitting = ref(false);
    const victoryResult = ref(null);
    const powerSurgeTick = ref(0);

    // Watch Replay state
    const replayState = ref({
        active: false,
        loading: false,
        run: null,
        playing: false,
        stepIndex: 0,
        totalSteps: 0,
        paths: {},
    });

    // Technical Verifier Inspector logs
    const inspectorLogs = ref([]);
    const lastVerification = ref(null);

    let timerHandle = null;
    let toastHandle = null;
    let replayHandle = null;
    let replayFrames = [];

    audioEngine.setEnabled(soundEnabled.value);

    const progress = computed(() => {
        if (!currentLevel.value) {
            return {
                connectedCount: 0,
                totalPairs: 0,
                coveragePct: 0,
                coveredCells: 0,
                totalPlayable: 1,
                allConnected: false,
                connectedColors: [],
            };
        }
        return computeBoardProgress(
            currentLevel.value.grid_size,
            currentLevel.value.board_config,
            replayState.value.active ? replayState.value.paths : paths.value
        );
    });

    const activePaths = computed(() => (replayState.value.active ? replayState.value.paths : paths.value));

    function applyThemeClass(nextTheme) {
        if (typeof document === 'undefined') return;
        const root = document.documentElement;
        if (nextTheme === 'dark') {
            root.classList.add('dark');
        } else {
            root.classList.remove('dark');
        }
    }

    function toggleTheme() {
        theme.value = theme.value === 'dark' ? 'light' : 'dark';
        saveStorage(STORAGE_KEYS.theme, theme.value);
        applyThemeClass(theme.value);
    }

    function toggleSound() {
        soundEnabled.value = !soundEnabled.value;
        audioEngine.setEnabled(soundEnabled.value);
        saveStorage(STORAGE_KEYS.sound, String(soundEnabled.value));
        if (soundEnabled.value) {
            audioEngine.playStep(4);
        }
    }

    function setPlayerName(name) {
        const cleaned = String(name || '').trim().slice(0, 40);
        playerName.value = cleaned || 'Guest Router';
        saveStorage(STORAGE_KEYS.playerName, playerName.value);
    }

    function showToast(message, type = 'info') {
        toastMessage.value = message;
        toastType.value = type;
        if (toastHandle) clearTimeout(toastHandle);
        toastHandle = setTimeout(() => {
            toastMessage.value = '';
        }, 3600);
    }

    function markCompleted(shareCode) {
        if (!shareCode) return;
        if (!completedCodes.value.includes(shareCode)) {
            completedCodes.value = [...completedCodes.value, shareCode];
            saveStorage(STORAGE_KEYS.completed, JSON.stringify(completedCodes.value));
        }
    }

    function recordInspectorLog(entry) {
        const record = {
            id: `${Date.now()}-${Math.random().toString(16).slice(2, 6)}`,
            timestamp: new Date().toLocaleTimeString('id-ID', { hour12: false }),
            ...entry,
        };
        inspectorLogs.value = [record, ...inspectorLogs.value].slice(0, 20);
    }

    function startTimer() {
        stopTimer();
        runStartedAt.value = performance.now();
        elapsedMs.value = 0;
        timerHandle = setInterval(() => {
            if (runStartedAt.value !== null && !victoryResult.value && !replayState.value.active) {
                elapsedMs.value = Math.floor(performance.now() - runStartedAt.value);
            }
        }, 100);
    }

    function stopTimer() {
        if (timerHandle) {
            clearInterval(timerHandle);
            timerHandle = null;
        }
    }

    async function apiFetch(url, options = {}) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const headers = {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            ...(options.headers || {}),
        };

        const response = await fetch(url, { ...options, headers });
        let data = null;
        try {
            data = await response.json();
        } catch {
            data = { message: 'Invalid JSON response from server.' };
        }
        return { ok: response.ok, status: response.status, data };
    }

    async function loadCampaignLevels() {
        const res = await apiFetch('/api/levels?category=campaign');
        if (res.ok) {
            campaignLevels.value = res.data.levels || [];
        }
    }

    async function loadCommunityLevels() {
        const res = await apiFetch('/api/levels?category=community');
        if (res.ok) {
            communityLevels.value = res.data.levels || [];
        }
    }

    async function loadDaily() {
        stopReplay();
        mode.value = 'daily';
        loadingLevel.value = true;
        try {
            const res = await apiFetch('/api/levels/daily');
            if (res.ok) {
                dailyMeta.value = { date: res.data.date, level: res.data.level };
                currentLevel.value = res.data.level;
                leaderboard.value = res.data.leaderboard || [];
                resetBoardStateOnly();
                await startRun();
            } else {
                showToast('Gagal memuat Daily Challenge.', 'error');
            }
        } finally {
            loadingLevel.value = false;
        }
    }

    async function selectLevel(shareCode, switchMode = null) {
        stopReplay();
        if (switchMode) {
            mode.value = switchMode;
        }
        loadingLevel.value = true;
        try {
            const res = await apiFetch(`/api/levels/${encodeURIComponent(shareCode)}`);
            if (res.ok) {
                currentLevel.value = res.data.level;
                leaderboard.value = res.data.leaderboard || [];
                if (!switchMode && res.data.level?.category) {
                    mode.value = res.data.level.category;
                }
                resetBoardStateOnly();
                await startRun();
            } else {
                showToast(`Level ${shareCode} tidak ditemukan.`, 'error');
            }
        } finally {
            loadingLevel.value = false;
        }
    }

    function resetBoardStateOnly() {
        paths.value = {};
        undoStack.value = [];
        movesCount.value = 0;
        usedHint.value = false;
        hintedColors.value = [];
        victoryResult.value = null;
        elapsedMs.value = 0;
    }

    async function startRun() {
        if (!currentLevel.value) return;
        const code = currentLevel.value.share_code;
        const endpoint = `/api/levels/${code}/start`;
        const res = await apiFetch(endpoint, { method: 'POST' });
        if (res.ok) {
            runToken.value = res.data.run_token;
            if (currentLevel.value) {
                currentLevel.value.attempts_count = res.data.attempts_count;
                currentLevel.value.clear_rate = res.data.clear_rate;
            }
            startTimer();
            recordInspectorLog({
                action: 'START_RUN',
                method: 'POST',
                endpoint,
                status: res.status,
                ok: true,
                summary: `HMAC token issued (${String(res.data.run_token).slice(0, 18)}...)`,
                request: { share_code: code },
                response: res.data,
            });
        }
    }

    function pushUndoSnapshot() {
        undoStack.value.push(clonePaths(paths.value));
        if (undoStack.value.length > 40) {
            undoStack.value.shift();
        }
    }

    function applyPaths(nextPaths, countMove = false) {
        paths.value = nextPaths;
        if (countMove) {
            movesCount.value += 1;
        }
    }

    function undo() {
        if (replayState.value.active || victoryResult.value) return;
        if (undoStack.value.length === 0) return;
        paths.value = undoStack.value.pop();
        audioEngine.playUndo();
    }

    async function resetBoard() {
        stopReplay();
        resetBoardStateOnly();
        audioEngine.playUndo();
        await startRun();
    }

    async function requestHint() {
        if (!currentLevel.value || replayState.value.active || victoryResult.value) return;
        const code = currentLevel.value.share_code;
        const exclude = [...new Set([...progress.value.connectedColors, ...hintedColors.value])];
        const endpoint = `/api/levels/${code}/hint`;

        const res = await apiFetch(endpoint, {
            method: 'POST',
            body: JSON.stringify({ exclude_colors: exclude }),
        });

        recordInspectorLog({
            action: 'REQUEST_HINT',
            method: 'POST',
            endpoint,
            status: res.status,
            ok: res.ok,
            summary: res.ok ? `Revealed 1 path: ${res.data.hint?.color}` : res.data?.message || 'Hint failed',
            request: { exclude_colors: exclude },
            response: res.data,
        });

        if (res.ok && res.data.hint) {
            pushUndoSnapshot();
            usedHint.value = true;
            const { color, path } = res.data.hint;
            if (!hintedColors.value.includes(color)) {
                hintedColors.value.push(color);
            }

            // Clear any conflicting cells in other colors before placing hint path
            const hintSet = new Set(path.map(([r, c]) => `${r},${c}`));
            const bridges = new Set((currentLevel.value.board_config.bridges || []).map(([r, c]) => `${r},${c}`));
            const next = clonePaths(paths.value);
            for (const [otherColor, otherCoords] of Object.entries(next)) {
                if (otherColor === color) continue;
                const conflict = otherCoords.some(([r, c]) => hintSet.has(`${r},${c}`) && !bridges.has(`${r},${c}`));
                if (conflict) {
                    delete next[otherColor];
                }
            }
            next[color] = path.map(([r, c]) => [r, c]);
            paths.value = next;
            movesCount.value += 1;
            audioEngine.playHint();
            showToast(`Hint diterapkan untuk jalur ${color.toUpperCase()} (1 jalur saja).`, 'info');

            if (progress.value.allConnected) {
                await submitSolution();
            }
        }
    }

    async function submitSolution() {
        if (!currentLevel.value || isSubmitting.value || victoryResult.value || replayState.value.active) {
            return;
        }
        isSubmitting.value = true;
        stopTimer();

        const durationMs = Math.max(250, elapsedMs.value || 1000);
        const code = currentLevel.value.share_code;
        const endpoint = `/api/levels/${code}/submit`;
        const payload = {
            run_token: runToken.value || 'missing',
            player_name: playerName.value,
            duration_ms: durationMs,
            moves_count: Math.max(movesCount.value, currentLevel.value.board_config.pairs.length),
            used_hint: usedHint.value,
            paths: paths.value,
        };

        try {
            const res = await apiFetch(endpoint, {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            lastVerification.value = {
                ok: res.ok,
                status: res.status,
                data: res.data,
                endpoint,
            };

            recordInspectorLog({
                action: 'VERIFY_SUBMIT',
                method: 'POST',
                endpoint,
                status: res.status,
                ok: res.ok,
                summary: res.ok
                    ? `VERIFIED · ${res.data.run?.score} pts · ${res.data.run?.stars}★ · ${res.data.run?.coverage_pct}%`
                    : `${res.data.status || 'REJECTED'} · ${res.data.message || 'Invalid solution'}`,
                request: payload,
                response: res.data,
            });

            if (res.ok && res.data.verified) {
                victoryResult.value = res.data;
                leaderboard.value = res.data.leaderboard || leaderboard.value;
                if (res.data.level_stats && currentLevel.value) {
                    Object.assign(currentLevel.value, res.data.level_stats);
                }
                markCompleted(code);
                powerSurgeTick.value += 1;
                audioEngine.playVictory();
                updateCatalogStats(code, res.data.level_stats);
            } else {
                showToast(res.data?.message || 'Verifikasi server ditolak.', 'error');
                audioEngine.playBlocked();
                startTimer();
            }
        } finally {
            isSubmitting.value = false;
        }
    }

    /**
     * Live Anti-Cheat Demo button inside Verifier Inspector:
     * Sends a deliberately tampered payload (forged token OR wall/diagonal cheat) to Laravel.
     */
    async function simulateCheatSubmission(cheatType = 'wall_diagonal') {
        if (!currentLevel.value) return;
        const code = currentLevel.value.share_code;
        const endpoint = `/api/levels/${code}/submit`;
        const pairs = currentLevel.value.board_config.pairs || [];

        const fakePaths = {};
        for (const p of pairs) {
            // Deliberate illegal teleport straight from start to end (fails orthogonal_steps)
            fakePaths[p.color] = [p.start, p.end];
        }

        const payload = {
            run_token: cheatType === 'forged_token' ? `${runToken.value || 'abc'}.FORGED_SIG` : runToken.value || 'missing',
            player_name: 'CheatBot_99',
            duration_ms: 120,
            moves_count: 1,
            used_hint: false,
            paths: fakePaths,
        };

        const res = await apiFetch(endpoint, {
            method: 'POST',
            body: JSON.stringify(payload),
        });

        lastVerification.value = {
            ok: res.ok,
            status: res.status,
            data: res.data,
            endpoint,
            simulatedCheat: cheatType,
        };

        recordInspectorLog({
            action: cheatType === 'forged_token' ? 'SIMULATE_FORGED_HMAC' : 'SIMULATE_PATH_CHEAT',
            method: 'POST',
            endpoint,
            status: res.status,
            ok: false,
            summary: `HTTP ${res.status} · ${res.data?.status || 'REJECTED'} — ${res.data?.message || 'Blocked by server'}`,
            request: payload,
            response: res.data,
        });

        audioEngine.playBlocked();
        showToast(`Anti-Cheat aktif! Server menolak HTTP ${res.status}: ${res.data?.status}`, 'info');
    }

    function updateCatalogStats(shareCode, stats) {
        if (!stats) return;
        for (const list of [campaignLevels.value, communityLevels.value]) {
            const found = list.find((l) => l.share_code === shareCode);
            if (found) {
                Object.assign(found, stats);
            }
        }
    }

    // Watch Replay logic
    async function startReplay(runId) {
        stopReplay();
        replayState.value.loading = true;
        leaderboardModalOpen.value = false;

        try {
            const endpoint = `/api/runs/${runId}/replay`;
            const res = await apiFetch(endpoint);

            recordInspectorLog({
                action: 'LOAD_REPLAY',
                method: 'GET',
                endpoint,
                status: res.status,
                ok: res.ok,
                summary: res.ok
                    ? `Replay #${runId} · ${res.data.run?.player_name} (${res.data.run?.score} pts)`
                    : 'Replay tidak ditemukan',
                request: { run_id: runId },
                response: res.data,
            });

            if (!res.ok || !res.data.run) {
                showToast('Gagal memuat data replay.', 'error');
                return;
            }

            const { run, level } = res.data;
            if (level && (!currentLevel.value || currentLevel.value.share_code !== level.share_code)) {
                currentLevel.value = level;
            }

            // Build sequential frame steps from submitted_paths
            replayFrames = [];
            const submitted = run.submitted_paths || {};
            const colorKeys = Object.keys(submitted);
            const accumulator = {};

            for (const color of colorKeys) {
                const coords = submitted[color] || [];
                for (let i = 1; i <= coords.length; i++) {
                    accumulator[color] = coords.slice(0, i);
                    replayFrames.push({
                        paths: clonePaths(accumulator),
                        color,
                        isConnect: i === coords.length,
                    });
                }
            }

            replayState.value = {
                active: true,
                loading: false,
                run,
                playing: true,
                stepIndex: 0,
                totalSteps: replayFrames.length,
                paths: replayFrames[0]?.paths || {},
            };

            playReplayLoop();
        } finally {
            replayState.value.loading = false;
        }
    }

    function playReplayLoop() {
        if (replayHandle) clearInterval(replayHandle);
        replayState.value.playing = true;
        replayHandle = setInterval(() => {
            if (!replayState.value.active || !replayState.value.playing) {
                return;
            }
            const nextIdx = replayState.value.stepIndex + 1;
            if (nextIdx >= replayFrames.length) {
                replayState.value.playing = false;
                clearInterval(replayHandle);
                replayHandle = null;
                powerSurgeTick.value += 1;
                audioEngine.playVictory();
                return;
            }
            replayState.value.stepIndex = nextIdx;
            const frame = replayFrames[nextIdx];
            replayState.value.paths = frame.paths;
            if (frame.isConnect) {
                audioEngine.playConnect(nextIdx % 5);
            } else {
                audioEngine.playStep(nextIdx);
            }
        }, 85);
    }

    function toggleReplayPause() {
        if (!replayState.value.active) return;
        if (replayState.value.playing) {
            replayState.value.playing = false;
            if (replayHandle) clearInterval(replayHandle);
        } else {
            if (replayState.value.stepIndex >= replayFrames.length - 1) {
                replayState.value.stepIndex = 0;
                replayState.value.paths = replayFrames[0]?.paths || {};
            }
            playReplayLoop();
        }
    }

    function stopReplay() {
        if (replayHandle) {
            clearInterval(replayHandle);
            replayHandle = null;
        }
        replayFrames = [];
        replayState.value = {
            active: false,
            loading: false,
            run: null,
            playing: false,
            stepIndex: 0,
            totalSteps: 0,
            paths: {},
        };
    }

    async function publishBuiltLevel(payload) {
        const endpoint = '/api/levels';
        const res = await apiFetch(endpoint, {
            method: 'POST',
            body: JSON.stringify(payload),
        });

        lastVerification.value = {
            ok: res.ok,
            status: res.status,
            data: res.data,
            endpoint,
        };

        recordInspectorLog({
            action: 'PUBLISH_COMMUNITY_LEVEL',
            method: 'POST',
            endpoint,
            status: res.status,
            ok: res.ok,
            summary: res.ok
                ? `Published ${res.data.level?.share_code} (${res.data.level?.title})`
                : `${res.data.status || 'REJECTED'} · ${res.data.message || 'Publish failed'}`,
            request: payload,
            response: res.data,
        });

        if (res.ok) {
            await loadCommunityLevels();
        }

        return res;
    }

    function selectNextCampaignLevel() {
        if (!currentLevel.value || campaignLevels.value.length === 0) return;
        const idx = campaignLevels.value.findIndex((l) => l.share_code === currentLevel.value.share_code);
        if (idx !== -1 && idx + 1 < campaignLevels.value.length) {
            selectLevel(campaignLevels.value[idx + 1].share_code, 'campaign');
        }
    }

    async function init(initialShareCode = null) {
        applyThemeClass(theme.value);
        await Promise.all([loadCampaignLevels(), loadCommunityLevels()]);

        if (initialShareCode) {
            await selectLevel(initialShareCode);
            return;
        }

        if (campaignLevels.value.length > 0) {
            await selectLevel(campaignLevels.value[0].share_code, 'campaign');
        }
    }

    return {
        mode,
        theme,
        soundEnabled,
        playerName,
        showGuideBanner,
        inspectorOpen,
        leaderboardModalOpen,
        toastMessage,
        toastType,
        campaignLevels,
        communityLevels,
        dailyMeta,
        completedCodes,
        loadingLevel,
        currentLevel,
        leaderboard,
        runToken,
        elapsedMs,
        movesCount,
        usedHint,
        hintedColors,
        paths,
        activePaths,
        undoStack,
        isSubmitting,
        victoryResult,
        powerSurgeTick,
        replayState,
        inspectorLogs,
        lastVerification,
        progress,
        init,
        toggleTheme,
        toggleSound,
        setPlayerName,
        showToast,
        loadCampaignLevels,
        loadCommunityLevels,
        loadDaily,
        selectLevel,
        selectNextCampaignLevel,
        pushUndoSnapshot,
        applyPaths,
        undo,
        resetBoard,
        requestHint,
        submitSolution,
        simulateCheatSubmission,
        startReplay,
        toggleReplayPause,
        stopReplay,
        publishBuiltLevel,
    };
});
