import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { audioEngine } from '@/utils/audioEngine';
import { clonePaths, computeBoardProgress } from '@/utils/flowRules';
import { locale, t } from '@/i18n';
import type {
    AdminResetResponse,
    ApiFetchResult,
    BoardProgress,
    CheatSimulationType,
    DailyMeta,
    GameMode,
    GridPoint,
    InspectorLogEntry,
    LastVerificationState,
    LeaderboardEntry,
    Level,
    LevelStats,
    LevelSummary,
    PathMap,
    PublishLevelPayload,
    PublishLevelResponse,
    ReplayFrame,
    ReplayRun,
    ReplayState,
    ResetScope,
    RunResult,
    ThemeMode,
    ToastType,
    VerifiedRunResult,
} from '@/types/packetflow';

const STORAGE_KEYS = {
    theme: 'packetflow_theme_v2',
    sound: 'packetflow_sound',
    playerName: 'packetflow_player_name',
    completed: 'packetflow_completed_codes',
    bestEndless: 'packetflow_best_endless',
} as const;

interface LevelsListResponse {
    category?: string;
    count?: number;
    levels?: LevelSummary[];
    message?: string;
}

interface DailyResponse {
    date: string;
    level: Level;
    leaderboard?: LeaderboardEntry[];
    message?: string;
}

interface LevelDetailResponse {
    level: Level;
    leaderboard?: LeaderboardEntry[];
    message?: string;
}

interface StartRunResponse {
    share_code: string;
    run_token: string;
    issued_at_ms: number;
    expires_in_seconds: number;
    attempts_count: number;
    clear_rate: number;
    message?: string;
}

interface EndlessNextResponse {
    level?: Level;
    endless_token?: string;
    hint_token?: string;
    issued_at_ms?: number;
    generation_ms?: number;
    message?: string;
}

interface HintResponse {
    share_code?: string;
    hint?: {
        color: string;
        path: GridPoint[];
    };
    note?: string;
    message?: string;
}

interface ReplayResponse {
    run?: ReplayRun;
    level?: Level | null;
    message?: string;
}

function loadStorage(key: string, fallback: string): string {
    try {
        const val = localStorage.getItem(key);
        return val !== null ? val : fallback;
    } catch {
        return fallback;
    }
}

function saveStorage(key: string, value: string): void {
    try {
        localStorage.setItem(key, value);
    } catch {
        // Ignore storage quota errors
    }
}

function loadTheme(): ThemeMode {
    return loadStorage(STORAGE_KEYS.theme, 'light') === 'dark' ? 'dark' : 'light';
}

function loadCompletedCodes(): string[] {
    try {
        const parsed: unknown = JSON.parse(loadStorage(STORAGE_KEYS.completed, '[]'));
        if (Array.isArray(parsed)) {
            return parsed.filter((item): item is string => typeof item === 'string');
        }
        return [];
    } catch {
        return [];
    }
}

export const useGameStore = defineStore('packetflow', () => {
    // UI & preferences
    const mode = ref<GameMode>('campaign');
    const theme = ref<ThemeMode>(loadTheme());
    const soundEnabled = ref<boolean>(loadStorage(STORAGE_KEYS.sound, 'true') !== 'false');
    const playerName = ref<string>(loadStorage(STORAGE_KEYS.playerName, 'Guest Router'));
    const showGuideBanner = ref<boolean>(true);
    const inspectorOpen = ref<boolean>(false);
    const leaderboardModalOpen = ref<boolean>(false);
    const resetModalOpen = ref<boolean>(false);
    const toastMessage = ref<string>('');
    const toastType = ref<ToastType>('info');

    // Catalogs
    const campaignLevels = ref<LevelSummary[]>([]);
    const communityLevels = ref<LevelSummary[]>([]);
    const dailyMeta = ref<DailyMeta>({ date: null, level: null });
    const completedCodes = ref<string[]>(loadCompletedCodes());

    // Active gameplay state
    const loadingLevel = ref<boolean>(false);
    const currentLevel = ref<Level | null>(null);
    const leaderboard = ref<LeaderboardEntry[]>([]);
    const runToken = ref<string | null>(null);
    const runStartedAt = ref<number | null>(null);
    const elapsedMs = ref<number>(0);
    const movesCount = ref<number>(0);
    const usedHint = ref<boolean>(false);
    const hintedColors = ref<string[]>([]);
    const paths = ref<PathMap>({});
    const undoStack = ref<PathMap[]>([]);
    const isSubmitting = ref<boolean>(false);
    const victoryResult = ref<VerifiedRunResult | null>(null);
    const powerSurgeTick = ref<number>(0);

    // Watch Replay state
    const replayState = ref<ReplayState>({
        active: false,
        loading: false,
        run: null,
        playing: false,
        stepIndex: 0,
        totalSteps: 0,
        paths: {},
    });

    // Technical Verifier Inspector logs
    const inspectorLogs = ref<InspectorLogEntry[]>([]);
    const lastVerification = ref<LastVerificationState | null>(null);

    // Level 13+ Endless Procedural Mode state
    const endlessStage = ref<number>(1);
    const endlessStreak = ref<number>(0);
    const bestEndlessStreak = ref<number>(Number(loadStorage(STORAGE_KEYS.bestEndless, '0')) || 0);
    const endlessGridPref = ref<number | null>(null); // null = auto scaling, or 5|6|7|8
    const endlessToken = ref<string | null>(null);
    const endlessHintToken = ref<string | null>(null);
    const endlessGenerationMs = ref<number | null>(null);
    const generatingEndless = ref<boolean>(false);

    const isEndless = computed<boolean>(() => currentLevel.value?.category === 'endless');

    let timerHandle: ReturnType<typeof setInterval> | null = null;
    let toastHandle: ReturnType<typeof setTimeout> | null = null;
    let replayHandle: ReturnType<typeof setInterval> | null = null;
    let replayFrames: ReplayFrame[] = [];

    audioEngine.setEnabled(soundEnabled.value);

    const progress = computed<BoardProgress>(() => {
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

    const activePaths = computed<PathMap>(() =>
        replayState.value.active ? replayState.value.paths : paths.value
    );

    function applyThemeClass(nextTheme: ThemeMode): void {
        if (typeof document === 'undefined') return;
        const root = document.documentElement;
        if (nextTheme === 'dark') {
            root.classList.add('dark');
        } else {
            root.classList.remove('dark');
        }
    }

    function toggleTheme(): void {
        theme.value = theme.value === 'dark' ? 'light' : 'dark';
        saveStorage(STORAGE_KEYS.theme, theme.value);
        applyThemeClass(theme.value);
    }

    function toggleSound(): void {
        soundEnabled.value = !soundEnabled.value;
        audioEngine.setEnabled(soundEnabled.value);
        saveStorage(STORAGE_KEYS.sound, String(soundEnabled.value));
        if (soundEnabled.value) {
            audioEngine.playStep(4);
        }
    }

    function setPlayerName(name: string): void {
        const cleaned = String(name || '').trim().slice(0, 40);
        playerName.value = cleaned || 'Guest Router';
        saveStorage(STORAGE_KEYS.playerName, playerName.value);
    }

    function showToast(message: string, type: ToastType = 'info'): void {
        toastMessage.value = message;
        toastType.value = type;
        if (toastHandle) clearTimeout(toastHandle);
        toastHandle = setTimeout(() => {
            toastMessage.value = '';
        }, 3600);
    }

    function markCompleted(shareCode: string): void {
        if (!shareCode) return;
        if (!completedCodes.value.includes(shareCode)) {
            completedCodes.value = [...completedCodes.value, shareCode];
            saveStorage(STORAGE_KEYS.completed, JSON.stringify(completedCodes.value));
        }
    }

    function recordInspectorLog(entry: Omit<InspectorLogEntry, 'id' | 'timestamp'>): void {
        const record: InspectorLogEntry = {
            id: `${Date.now()}-${Math.random().toString(16).slice(2, 6)}`,
            timestamp: new Date().toLocaleTimeString(locale.value === 'en' ? 'en-US' : 'id-ID', {
                hour12: false,
            }),
            ...entry,
        };
        inspectorLogs.value = [record, ...inspectorLogs.value].slice(0, 20);
    }

    function startTimer(): void {
        stopTimer();
        runStartedAt.value = performance.now();
        elapsedMs.value = 0;
        timerHandle = setInterval(() => {
            if (runStartedAt.value !== null && !victoryResult.value && !replayState.value.active) {
                elapsedMs.value = Math.floor(performance.now() - runStartedAt.value);
            }
        }, 100);
    }

    function stopTimer(): void {
        if (timerHandle) {
            clearInterval(timerHandle);
            timerHandle = null;
        }
    }

    async function apiFetch<T>(url: string, options: RequestInit = {}): Promise<ApiFetchResult<T>> {
        const csrfToken =
            document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const extraHeaders = (options.headers || {}) as Record<string, string>;
        const headers: Record<string, string> = {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
            ...extraHeaders,
        };

        const response = await fetch(url, { ...options, headers });
        let data: T;
        try {
            data = (await response.json()) as T;
        } catch {
            data = { message: t('toasts.invalidJson') } as T;
        }
        return { ok: response.ok, status: response.status, data };
    }

    async function loadCampaignLevels(): Promise<void> {
        const res = await apiFetch<LevelsListResponse>('/api/levels?category=campaign');
        if (res.ok) {
            campaignLevels.value = res.data.levels || [];
        }
    }

    async function loadCommunityLevels(): Promise<void> {
        const res = await apiFetch<LevelsListResponse>('/api/levels?category=community');
        if (res.ok) {
            communityLevels.value = res.data.levels || [];
        }
    }

    async function loadDaily(): Promise<void> {
        stopReplay();
        mode.value = 'daily';
        loadingLevel.value = true;
        try {
            const res = await apiFetch<DailyResponse>('/api/levels/daily');
            if (res.ok) {
                dailyMeta.value = { date: res.data.date, level: res.data.level };
                currentLevel.value = res.data.level;
                leaderboard.value = res.data.leaderboard || [];
                resetBoardStateOnly();
                await startRun();
            } else {
                showToast(t('toasts.dailyLoadFailed'), 'error');
            }
        } finally {
            loadingLevel.value = false;
        }
    }

    async function selectLevel(shareCode: string, switchMode: GameMode | null = null): Promise<void> {
        stopReplay();
        if (switchMode) {
            mode.value = switchMode;
        }
        loadingLevel.value = true;
        try {
            const res = await apiFetch<LevelDetailResponse>(
                `/api/levels/${encodeURIComponent(shareCode)}`
            );
            if (res.ok) {
                currentLevel.value = res.data.level;
                leaderboard.value = res.data.leaderboard || [];
                if (!switchMode && res.data.level?.category) {
                    const cat = res.data.level.category;
                    if (cat === 'campaign' || cat === 'daily' || cat === 'community') {
                        mode.value = cat;
                    }
                }
                resetBoardStateOnly();
                await startRun();
            } else {
                showToast(t('toasts.levelNotFound', { code: shareCode }), 'error');
            }
        } finally {
            loadingLevel.value = false;
        }
    }

    function resetBoardStateOnly(): void {
        paths.value = {};
        undoStack.value = [];
        movesCount.value = 0;
        usedHint.value = false;
        hintedColors.value = [];
        victoryResult.value = null;
        elapsedMs.value = 0;
    }

    async function startRun(): Promise<void> {
        if (!currentLevel.value) return;
        const code = currentLevel.value.share_code;
        const endpoint = `/api/levels/${code}/start`;
        const res = await apiFetch<StartRunResponse>(endpoint, { method: 'POST' });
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

    function pushUndoSnapshot(): void {
        undoStack.value.push(clonePaths(paths.value));
        if (undoStack.value.length > 40) {
            undoStack.value.shift();
        }
    }

    function applyPaths(nextPaths: PathMap, countMove = false): void {
        paths.value = nextPaths;
        if (countMove) {
            movesCount.value += 1;
        }
    }

    function undo(): void {
        if (replayState.value.active || victoryResult.value) return;
        const snapshot = undoStack.value.pop();
        if (!snapshot) return;
        paths.value = snapshot;
        audioEngine.playUndo();
    }

    async function resetBoard(): Promise<void> {
        stopReplay();
        resetBoardStateOnly();
        audioEngine.playUndo();
        if (isEndless.value) {
            startTimer();
            return;
        }
        await startRun();
    }

    async function startEndless(
        stage = 1,
        gridPref: number | null = endlessGridPref.value
    ): Promise<void> {
        stopReplay();
        mode.value = 'campaign';
        generatingEndless.value = true;
        loadingLevel.value = true;
        endlessGridPref.value = gridPref;

        const endpoint = '/api/endless/next';
        const reqBody: { stage: number; grid_size?: number } = {
            stage: Math.max(1, Number(stage) || 1),
            ...(gridPref ? { grid_size: gridPref } : {}),
        };

        try {
            const res = await apiFetch<EndlessNextResponse>(endpoint, {
                method: 'POST',
                body: JSON.stringify(reqBody),
            });

            recordInspectorLog({
                action: 'GENERATE_ENDLESS',
                method: 'POST',
                endpoint,
                status: res.status,
                ok: res.ok,
                summary: res.ok
                    ? `Stage #${res.data.level?.stage} · ${res.data.level?.grid_size}×${res.data.level?.grid_size} (${res.data.generation_ms}ms · 100% verified)`
                    : res.data?.message || t('toasts.endlessGenFailed'),
                request: reqBody,
                response: res.data,
            });

            if (res.ok && res.data?.level) {
                endlessStage.value = res.data.level.stage ?? reqBody.stage;
                currentLevel.value = res.data.level;
                leaderboard.value = [];
                endlessToken.value = res.data.endless_token ?? null;
                endlessHintToken.value = res.data.hint_token ?? null;
                endlessGenerationMs.value = res.data.generation_ms ?? null;
                runToken.value = res.data.endless_token ?? null;
                resetBoardStateOnly();
                startTimer();
            } else {
                showToast(t('toasts.endlessGenFailed'), 'error');
            }
        } finally {
            generatingEndless.value = false;
            loadingLevel.value = false;
        }
    }

    async function nextEndlessStage(): Promise<void> {
        await startEndless(endlessStage.value + 1, endlessGridPref.value);
    }

    async function rerollEndlessMap(gridPref: number | null = endlessGridPref.value): Promise<void> {
        await startEndless(endlessStage.value, gridPref);
        showToast(t('toasts.endlessRerolled', { stage: endlessStage.value }), 'info');
    }

    async function requestHint(): Promise<void> {
        if (!currentLevel.value || replayState.value.active || victoryResult.value) return;
        const exclude = [...new Set([...progress.value.connectedColors, ...hintedColors.value])];
        const endpoint = isEndless.value
            ? '/api/endless/hint'
            : `/api/levels/${currentLevel.value.share_code}/hint`;
        const reqBody = isEndless.value
            ? { hint_token: endlessHintToken.value, exclude_colors: exclude }
            : { exclude_colors: exclude };

        const res = await apiFetch<HintResponse>(endpoint, {
            method: 'POST',
            body: JSON.stringify(reqBody),
        });

        recordInspectorLog({
            action: 'REQUEST_HINT',
            method: 'POST',
            endpoint,
            status: res.status,
            ok: res.ok,
            summary: res.ok
                ? `Revealed 1 path: ${res.data.hint?.color}`
                : res.data?.message || t('toasts.hintFailed'),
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
            const bridges = new Set(
                (currentLevel.value.board_config.bridges || []).map(([r, c]) => `${r},${c}`)
            );
            const next = clonePaths(paths.value);
            for (const [otherColor, otherCoords] of Object.entries(next)) {
                if (otherColor === color) continue;
                const conflict = otherCoords.some(
                    ([r, c]) => hintSet.has(`${r},${c}`) && !bridges.has(`${r},${c}`)
                );
                if (conflict) {
                    delete next[otherColor];
                }
            }
            next[color] = path.map(([r, c]): GridPoint => [r, c]);
            paths.value = next;
            movesCount.value += 1;
            audioEngine.playHint();
            showToast(t('toasts.hintApplied', { color: color.toUpperCase() }), 'info');

            if (progress.value.allConnected) {
                await submitSolution();
            }
        }
    }

    async function submitSolution(): Promise<void> {
        if (
            !currentLevel.value ||
            isSubmitting.value ||
            victoryResult.value ||
            replayState.value.active
        ) {
            return;
        }
        isSubmitting.value = true;
        stopTimer();

        const durationMs = Math.max(250, elapsedMs.value || 1000);
        const code = currentLevel.value.share_code;
        const endlessMode = isEndless.value;
        const endpoint = endlessMode ? '/api/endless/submit' : `/api/levels/${code}/submit`;
        const payload = endlessMode
            ? {
                  endless_token: endlessToken.value || 'missing',
                  player_name: playerName.value,
                  duration_ms: durationMs,
                  moves_count: Math.max(
                      movesCount.value,
                      currentLevel.value.board_config.pairs.length
                  ),
                  used_hint: usedHint.value,
                  paths: paths.value,
              }
            : {
                  run_token: runToken.value || 'missing',
                  player_name: playerName.value,
                  duration_ms: durationMs,
                  moves_count: Math.max(
                      movesCount.value,
                      currentLevel.value.board_config.pairs.length
                  ),
                  used_hint: usedHint.value,
                  paths: paths.value,
              };

        try {
            const res = await apiFetch<RunResult>(endpoint, {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            lastVerification.value = {
                ok: res.ok,
                status: res.status,
                data: {
                    status: res.data.status,
                    message: res.data.message,
                    verified: res.data.verified,
                    checks: res.data.checks,
                    verification: res.data.verification,
                },
                endpoint,
            };

            recordInspectorLog({
                action: endlessMode ? 'VERIFY_ENDLESS' : 'VERIFY_SUBMIT',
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

            if (res.ok && res.data.verified && res.data.run) {
                victoryResult.value = {
                    ...res.data,
                    verified: true,
                    run: res.data.run,
                };
                if (endlessMode) {
                    endlessStreak.value += 1;
                    if (endlessStreak.value > bestEndlessStreak.value) {
                        bestEndlessStreak.value = endlessStreak.value;
                        saveStorage(STORAGE_KEYS.bestEndless, String(bestEndlessStreak.value));
                    }
                } else {
                    leaderboard.value = res.data.leaderboard || leaderboard.value;
                    if (res.data.level_stats && currentLevel.value) {
                        Object.assign(currentLevel.value, res.data.level_stats);
                    }
                    markCompleted(code);
                    updateCatalogStats(code, res.data.level_stats);
                }
                powerSurgeTick.value += 1;
                audioEngine.playVictory();
            } else {
                showToast(res.data?.message || t('toasts.verificationRejected'), 'error');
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
    async function simulateCheatSubmission(
        cheatType: CheatSimulationType = 'wall_diagonal'
    ): Promise<void> {
        if (!currentLevel.value) return;
        const endlessMode = isEndless.value;
        const code = currentLevel.value.share_code;
        const endpoint = endlessMode ? '/api/endless/submit' : `/api/levels/${code}/submit`;
        const pairs = currentLevel.value.board_config.pairs || [];

        const fakePaths: PathMap = {};
        for (const p of pairs) {
            // Deliberate illegal teleport straight from start to end (fails orthogonal_steps)
            fakePaths[p.color] = [p.start, p.end];
        }

        const tokenValue =
            cheatType === 'forged_token'
                ? `${(endlessMode ? endlessToken.value : runToken.value) || 'abc'}.FORGED_SIG`
                : (endlessMode ? endlessToken.value : runToken.value) || 'missing';

        const payload = {
            ...(endlessMode ? { endless_token: tokenValue } : { run_token: tokenValue }),
            player_name: 'CheatBot_99',
            duration_ms: 120,
            moves_count: 1,
            used_hint: false,
            paths: fakePaths,
        };

        const res = await apiFetch<RunResult>(endpoint, {
            method: 'POST',
            body: JSON.stringify(payload),
        });

        lastVerification.value = {
            ok: res.ok,
            status: res.status,
            data: {
                status: res.data.status,
                message: res.data.message,
                verified: res.data.verified,
                checks: res.data.checks,
                verification: res.data.verification,
            },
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
        showToast(
            t('toasts.antiCheatTriggered', {
                status: res.status,
                code: res.data?.status || 'REJECTED',
            }),
            'info'
        );
    }

    function updateCatalogStats(shareCode: string, stats?: LevelStats): void {
        if (!stats) return;
        for (const list of [campaignLevels.value, communityLevels.value]) {
            const found = list.find((l) => l.share_code === shareCode);
            if (found) {
                Object.assign(found, stats);
            }
        }
    }

    // Watch Replay logic
    async function startReplay(runId: number): Promise<void> {
        stopReplay();
        replayState.value.loading = true;
        leaderboardModalOpen.value = false;

        try {
            const endpoint = `/api/runs/${runId}/replay`;
            const res = await apiFetch<ReplayResponse>(endpoint);

            recordInspectorLog({
                action: 'LOAD_REPLAY',
                method: 'GET',
                endpoint,
                status: res.status,
                ok: res.ok,
                summary: res.ok
                    ? `Replay #${runId} · ${res.data.run?.player_name} (${res.data.run?.score} pts)`
                    : t('toasts.replayNotFound'),
                request: { run_id: runId },
                response: res.data,
            });

            if (!res.ok || !res.data.run) {
                showToast(t('toasts.replayLoadFailed'), 'error');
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
            const accumulator: PathMap = {};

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

    function playReplayLoop(): void {
        if (replayHandle) clearInterval(replayHandle);
        replayState.value.playing = true;
        replayHandle = setInterval(() => {
            if (!replayState.value.active || !replayState.value.playing) {
                return;
            }
            const nextIdx = replayState.value.stepIndex + 1;
            if (nextIdx >= replayFrames.length) {
                replayState.value.playing = false;
                if (replayHandle) {
                    clearInterval(replayHandle);
                    replayHandle = null;
                }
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

    function toggleReplayPause(): void {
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

    function stopReplay(): void {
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

    async function publishBuiltLevel(
        payload: PublishLevelPayload
    ): Promise<ApiFetchResult<PublishLevelResponse>> {
        const endpoint = '/api/levels';
        const res = await apiFetch<PublishLevelResponse>(endpoint, {
            method: 'POST',
            body: JSON.stringify(payload),
        });

        lastVerification.value = {
            ok: res.ok,
            status: res.status,
            data: {
                status: res.data.status,
                message: res.data.message,
                published: res.data.published,
                checks: res.data.checks,
                verification: res.data.verification,
            },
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
                : `${res.data.status || 'REJECTED'} · ${res.data.message || t('toasts.publishFailed')}`,
            request: payload,
            response: res.data,
        });

        if (res.ok) {
            await loadCommunityLevels();
        }

        return res;
    }

    async function executeAdminReset({
        password,
        scope = 'runs_only',
    }: {
        password: string;
        scope?: ResetScope;
    }): Promise<ApiFetchResult<AdminResetResponse>> {
        const endpoint = '/api/admin/reset';
        const res = await apiFetch<AdminResetResponse>(endpoint, {
            method: 'POST',
            body: JSON.stringify({ password, scope }),
        });

        recordInspectorLog({
            action: 'ADMIN_RESET',
            method: 'POST',
            endpoint,
            status: res.status,
            ok: res.ok,
            summary: res.ok
                ? `Reset (${scope}) · ${res.data.summary?.deleted_runs ?? 0} runs`
                : res.data?.message || t('toasts.resetRejected'),
            request: { scope, password: '***' },
            response: res.data,
        });

        if (res.ok && res.data?.reset) {
            stopReplay();
            completedCodes.value = [];
            endlessStreak.value = 0;
            bestEndlessStreak.value = 0;
            saveStorage(STORAGE_KEYS.completed, '[]');
            saveStorage(STORAGE_KEYS.bestEndless, '0');
            resetBoardStateOnly();
            await Promise.all([loadCampaignLevels(), loadCommunityLevels()]);
            if (campaignLevels.value.length > 0) {
                await selectLevel(campaignLevels.value[0].share_code, 'campaign');
            }
            showToast(res.data.message || t('toasts.resetSuccess'), 'success');
        }

        return res;
    }

    function selectNextCampaignLevel(): void {
        if (!currentLevel.value) return;
        if (isEndless.value) {
            void nextEndlessStage();
            return;
        }
        if (campaignLevels.value.length === 0) return;
        const currentCode = currentLevel.value.share_code;
        const idx = campaignLevels.value.findIndex((l) => l.share_code === currentCode);
        if (idx !== -1 && idx + 1 < campaignLevels.value.length) {
            void selectLevel(campaignLevels.value[idx + 1].share_code, 'campaign');
        } else if (idx === campaignLevels.value.length - 1) {
            // Level 12 completed -> advance directly into Level 13 Endless Protocol!
            void startEndless(1);
        }
    }

    async function init(initialShareCode: string | null = null): Promise<void> {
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
        resetModalOpen,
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
        endlessStage,
        endlessStreak,
        bestEndlessStreak,
        endlessGridPref,
        endlessGenerationMs,
        generatingEndless,
        isEndless,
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
        startEndless,
        nextEndlessStage,
        rerollEndlessMap,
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
        executeAdminReset,
    };
});
