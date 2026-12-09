export type Locale = 'id' | 'en';

export type GameMode = 'campaign' | 'daily' | 'community' | 'builder';

export type LevelCategory = 'campaign' | 'daily' | 'community' | 'endless';

export type Difficulty = 'easy' | 'medium' | 'hard';

export type ThemeMode = 'light' | 'dark';

export type ToastType = 'info' | 'success' | 'error';

export type FlowColor =
    | 'cyan'
    | 'amber'
    | 'rose'
    | 'emerald'
    | 'violet'
    | 'orange'
    | 'sky'
    | 'pink';

export type GridPoint = [number, number];

export type PathSegment = GridPoint[];

export type PathMap = Record<string, PathSegment>;

export interface ColorMeta {
    name: string;
    symbol: string;
    hex: string;
    bright: string;
    core: string;
    glow: string;
    bgSoft: string;
    lightStroke: string;
}

export interface NodePair {
    color: FlowColor;
    start: GridPoint;
    end: GridPoint;
}

export interface BoardConfig {
    pairs: NodePair[];
    walls: GridPoint[];
    bridges: GridPoint[];
}

export interface LevelStats {
    attempts_count: number;
    clears_count: number;
    clear_rate: number;
    best_time_ms: number | null;
}

export interface LevelSummary extends LevelStats {
    id: number | null;
    share_code: string;
    title: string;
    author_name: string;
    category: LevelCategory;
    difficulty: Difficulty;
    sort_order: number;
    grid_size: number;
    pairs_count: number;
    walls_count: number;
    bridges_count: number;
    optimal_coverage: number;
    daily_date?: string | null;
    created_at?: string | null;
    stage?: number;
}

export interface Level extends LevelSummary {
    board_config: BoardConfig;
}

export interface LeaderboardEntry {
    id: number;
    rank: number;
    player_name: string;
    duration_ms: number;
    moves_count: number;
    coverage_pct: number;
    stars: number;
    score: number;
    verified_hash: string;
    created_at?: string | null;
}

export type VerifierCheckKey =
    | 'grid_bounds'
    | 'all_pairs_present'
    | 'endpoints_matched'
    | 'orthogonal_steps'
    | 'no_wall_violations'
    | 'no_collisions'
    | 'valid_bridges';

export type VerifierChecks = Record<VerifierCheckKey, boolean>;

export interface VerifierCheck {
    key: VerifierCheckKey;
    passed: boolean;
}

export interface VerificationMetrics {
    total_playable_cells: number;
    covered_cells: number;
    coverage_pct: number;
    pairs_connected: number;
    total_pairs: number;
    bridges_used: number;
    total_path_length: number;
}

export interface TokenVerification {
    valid: boolean;
    reason: string | null;
    issued_at_ms: number | null;
    server_elapsed_ms: number | null;
    nonce: string | null;
}

export interface VerificationDetails {
    checks: VerifierChecks;
    metrics: VerificationMetrics;
    verified_hash: string | null;
    token_valid?: boolean;
    token_nonce?: string | null;
    client_duration_ms?: number;
    server_elapsed_ms?: number;
    authoritative_duration_ms?: number;
    timing_clamped?: boolean;
}

export interface ScoreBreakdown {
    base_score: number;
    coverage_bonus: number;
    speed_bonus: number;
    efficiency_bonus: number;
    hint_multiplier: number;
    stage_streak_bonus?: number;
}

export interface RunSummary {
    id: number | null;
    rank: number | null;
    player_name: string;
    duration_ms: number;
    moves_count: number;
    coverage_pct: number;
    stars: number;
    score: number;
    verified_hash: string;
}

export interface RunResult {
    verified: boolean;
    status: string;
    message?: string;
    endless?: boolean;
    stage?: number;
    next_stage?: number;
    run?: RunSummary;
    score_breakdown?: ScoreBreakdown;
    verification?: VerificationDetails;
    level_stats?: LevelStats;
    leaderboard?: LeaderboardEntry[];
    errors?: string[];
    checks?: VerifierChecks;
    metrics?: VerificationMetrics;
    token_verification?: TokenVerification;
}

export interface VerifiedRunResult extends RunResult {
    verified: true;
    run: RunSummary;
}

export interface ReplayRun {
    id: number;
    player_name: string;
    duration_ms: number;
    moves_count: number;
    coverage_pct: number;
    stars: number;
    score: number;
    verified_hash: string;
    submitted_paths: PathMap;
    created_at?: string | null;
}

export interface ReplayState {
    active: boolean;
    loading: boolean;
    run: ReplayRun | null;
    playing: boolean;
    stepIndex: number;
    totalSteps: number;
    paths: PathMap;
}

export interface ReplayFrame {
    paths: PathMap;
    color: string;
    isConnect: boolean;
}

export interface BoardProgress {
    connectedCount: number;
    totalPairs: number;
    coveragePct: number;
    coveredCells: number;
    totalPlayable: number;
    allConnected: boolean;
    connectedColors: string[];
}

export interface InspectorLogEntry {
    id: string;
    timestamp: string;
    action: string;
    method: string;
    endpoint: string;
    status: number;
    ok: boolean;
    summary: string;
    request: unknown;
    response: unknown;
}

export type CheatSimulationType = 'wall_diagonal' | 'forged_token';

export interface VerificationResponseData {
    status?: string;
    message?: string;
    verified?: boolean;
    published?: boolean;
    checks?: VerifierChecks;
    verification?: VerificationDetails;
    [key: string]: unknown;
}

export interface LastVerificationState {
    ok: boolean;
    status: number;
    data: VerificationResponseData;
    endpoint: string;
    simulatedCheat?: CheatSimulationType;
}

export interface PacketFlowConfig {
    initialShareCode?: string | null;
    openResetModal?: boolean;
    portfolioUrl?: string;
    appUrl?: string;
    locale?: Locale;
}

export interface PublishLevelPayload {
    title: string;
    author_name: string;
    difficulty: Difficulty;
    grid_size: number;
    board_config: BoardConfig;
    solution_paths: PathMap;
}

export interface PublishLevelResponse {
    published?: boolean;
    status?: string;
    message?: string;
    level?: Level;
    share_url?: string;
    verification?: VerificationDetails;
    checks?: VerifierChecks;
    errors?: string[];
}

export type ResetScope = 'runs_only' | 'factory_reset';

export interface AdminResetResponse {
    reset?: boolean;
    scope?: ResetScope;
    message?: string;
    summary?: {
        deleted_runs: number;
        deleted_custom_levels: number;
        levels_count: number;
    };
}

export interface ApiFetchResult<T> {
    ok: boolean;
    status: number;
    data: T;
}

export interface DailyMeta {
    date: string | null;
    level: Level | null;
}

export type ExtendAction = 'step' | 'backtrack' | 'connect' | 'blocked' | 'noop';

export type BlockedReason =
    | 'out_of_bounds'
    | 'wall'
    | 'no_active_path'
    | 'self_overlap'
    | 'already_connected'
    | 'not_adjacent'
    | 'foreign_endpoint'
    | 'bridge_turn_forbidden';

export interface ExtendPathResult {
    changed: boolean;
    paths: PathMap;
    action: ExtendAction;
    reason?: BlockedReason;
}
