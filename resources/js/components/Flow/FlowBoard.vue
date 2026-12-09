<script setup lang="ts">
import { ref, onMounted, onBeforeUnmount, watch } from 'vue';
import { getColorMeta } from '@/utils/colors';
import { audioEngine } from '@/utils/audioEngine';
import { useI18n } from '@/i18n';
import {
    buildBoardLookup,
    cellKey,
    clonePaths,
    isPathConnected,
    sameCell,
    tryExtendPath,
} from '@/utils/flowRules';
import type {
    BlockedReason,
    BoardConfig,
    ColorMeta,
    GridPoint,
    PathMap,
    ThemeMode,
} from '@/types/packetflow';

interface Particle {
    x: number;
    y: number;
    vx: number;
    vy: number;
    life: number;
    decay: number;
    radius: number;
    color: string;
}

interface BlockedFlash {
    cell: GridPoint;
    at: number;
}

interface SurgeWave {
    startAt: number;
}

interface BridgeOverlaySegment {
    a: GridPoint;
    b: GridPoint;
    meta: ColorMeta;
    connected: boolean;
}

const props = withDefaults(
    defineProps<{
        gridSize: number;
        boardConfig: BoardConfig;
        paths: PathMap;
        theme?: ThemeMode;
        readonly?: boolean;
        powerSurgeTick?: number;
    }>(),
    {
        theme: 'dark',
        readonly: false,
        powerSurgeTick: 0,
    }
);

const emit = defineEmits<{
    (e: 'update:paths', value: PathMap): void;
    (e: 'before-drag'): void;
    (e: 'move-completed'): void;
    (e: 'all-connected'): void;
    (e: 'blocked', reason: BlockedReason): void;
}>();

const { t } = useI18n();

const containerRef = ref<HTMLDivElement | null>(null);
const canvasRef = ref<HTMLCanvasElement | null>(null);

const activeColor = ref<string | null>(null);
const hoveredCell = ref<GridPoint | null>(null);

let rafId: number | null = null;
let boardPx = 480;
let dpr = 1;
let didModifyInDrag = false;
let lastBlockedFlash: BlockedFlash | null = null;
let surgeWave: SurgeWave | null = null;
let particles: Particle[] = [];
let packetTime = 0;
let lastFrameTs = 0;

function spawnBurst(r: number, c: number, colorHex: string, count = 14, speedScale = 1): void {
    const cellSize = boardPx / props.gridSize;
    const cx = (c + 0.5) * cellSize;
    const cy = (r + 0.5) * cellSize;
    for (let i = 0; i < count; i++) {
        const angle = (Math.PI * 2 * i) / count + (Math.random() - 0.5) * 0.45;
        const speed = (55 + Math.random() * 115) * speedScale;
        particles.push({
            x: cx,
            y: cy,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed,
            life: 1,
            decay: 1.35 + Math.random() * 0.7,
            radius: 2 + Math.random() * 2.6,
            color: colorHex,
        });
    }
}

function triggerPowerSurge(): void {
    surgeWave = { startAt: performance.now() };
    const pairs = props.boardConfig?.pairs || [];
    for (const p of pairs) {
        const meta = getColorMeta(p.color);
        spawnBurst(p.start[0], p.start[1], meta.bright, 14, 1.3);
        spawnBurst(p.end[0], p.end[1], meta.bright, 14, 1.3);
    }
}

watch(
    () => props.powerSurgeTick,
    (val, prev) => {
        if (val > prev) {
            triggerPowerSurge();
        }
    }
);

function resizeCanvas(): void {
    if (!containerRef.value || !canvasRef.value) return;
    const rect = containerRef.value.getBoundingClientRect();
    const size = Math.max(260, Math.min(Math.floor(rect.width), 560));
    const nextDpr = Math.min(window.devicePixelRatio || 1, 2);
    const targetW = Math.round(size * nextDpr);
    const targetH = Math.round(size * nextDpr);

    boardPx = size;
    dpr = nextDpr;

    const canvas = canvasRef.value;
    if (canvas.width !== targetW || canvas.height !== targetH) {
        canvas.width = targetW;
        canvas.height = targetH;
    }
    canvas.style.width = `${size}px`;
    canvas.style.height = `${size}px`;
}

function getCellFromPointer(e: PointerEvent): GridPoint | null {
    if (!canvasRef.value) return null;
    const rect = canvasRef.value.getBoundingClientRect();
    const style = window.getComputedStyle(canvasRef.value);
    const borderLeft = parseFloat(style.borderLeftWidth) || 0;
    const borderTop = parseFloat(style.borderTopWidth) || 0;
    const innerWidth = canvasRef.value.clientWidth || rect.width;
    const innerHeight = canvasRef.value.clientHeight || rect.height;
    const x = e.clientX - rect.left - borderLeft;
    const y = e.clientY - rect.top - borderTop;
    if (x < 0 || y < 0 || x >= innerWidth || y >= innerHeight) return null;
    const cellSize = innerWidth / props.gridSize;
    const col = Math.floor(x / cellSize);
    const row = Math.floor(y / cellSize);
    if (row < 0 || row >= props.gridSize || col < 0 || col >= props.gridSize) return null;
    return [row, col];
}

function handlePointerDown(e: PointerEvent): void {
    if (props.readonly) return;
    const cell = getCellFromPointer(e);
    if (!cell) return;

    e.preventDefault();
    canvasRef.value?.setPointerCapture?.(e.pointerId);

    const { endpoints, bridges } = buildBoardLookup(props.boardConfig);
    const key = cellKey(cell[0], cell[1]);
    const ep = endpoints.get(key);

    if (ep) {
        // Starting from an endpoint resets that color's path to [cell]
        emit('before-drag');
        const next = clonePaths(props.paths);
        next[ep.color] = [cell];
        activeColor.value = ep.color;
        didModifyInDrag = true;
        emit('update:paths', next);
        audioEngine.playStep(0);
        return;
    }

    // Check if clicking on an existing drawn path to resume/truncate from that cell
    if (!bridges.has(key)) {
        for (const [color, coords] of Object.entries(props.paths || {})) {
            const idx = coords.findIndex((p) => sameCell(p, cell));
            if (idx !== -1) {
                emit('before-drag');
                const next = clonePaths(props.paths);
                next[color] = coords.slice(0, idx + 1);
                activeColor.value = color;
                didModifyInDrag = true;
                emit('update:paths', next);
                audioEngine.playStep(idx);
                return;
            }
        }
    }
}

function stepTowardCell(targetCell: GridPoint): void {
    if (!activeColor.value) return;
    const currentPath = props.paths[activeColor.value] || [];
    if (currentPath.length === 0) return;

    const head = currentPath[currentPath.length - 1];
    if (sameCell(head, targetCell)) return;

    // Build small orthogonal interpolation queue if pointer skipped a cell during fast drag
    const dr = targetCell[0] - head[0];
    const dc = targetCell[1] - head[1];
    const dist = Math.abs(dr) + Math.abs(dc);

    let stepsToTry: GridPoint[] = [targetCell];
    if (dist === 2) {
        if (dr === 0) {
            stepsToTry = [[head[0], head[1] + Math.sign(dc)], targetCell];
        } else if (dc === 0) {
            stepsToTry = [[head[0] + Math.sign(dr), head[1]], targetCell];
        } else {
            // Diagonal fast swipe: try horizontal first, else vertical
            stepsToTry = [[head[0], targetCell[1]], targetCell];
        }
    } else if (dist > 2) {
        return;
    }

    let workingPaths: PathMap = props.paths;
    let anyChanged = false;
    let connectedNow = false;
    let blockedReason: BlockedReason | null = null;

    for (const stepCell of stepsToTry) {
        const res = tryExtendPath({
            gridSize: props.gridSize,
            boardConfig: props.boardConfig,
            paths: workingPaths,
            activeColor: activeColor.value,
            targetCell: stepCell,
        });

        if (res.changed) {
            workingPaths = res.paths;
            anyChanged = true;
            didModifyInDrag = true;
            const len = workingPaths[activeColor.value]?.length || 1;
            if (res.action === 'connect') {
                connectedNow = true;
                const meta = getColorMeta(activeColor.value);
                spawnBurst(stepCell[0], stepCell[1], meta.bright, 18, 1.0);
                const pairIdx = (props.boardConfig.pairs || []).findIndex((p) => p.color === activeColor.value);
                audioEngine.playConnect(Math.max(0, pairIdx));
            } else if (res.action === 'backtrack') {
                audioEngine.playBacktrack();
            } else {
                audioEngine.playStep(len);
            }
        } else if (res.action === 'blocked' && res.reason && res.reason !== 'already_connected') {
            blockedReason = res.reason;
            break;
        }
    }

    if (anyChanged) {
        emit('update:paths', workingPaths);
        if (connectedNow) {
            // Check if all pairs are now connected
            const { pairsByColor } = buildBoardLookup(props.boardConfig);
            const allPairs = props.boardConfig.pairs || [];
            const allDone =
                allPairs.length > 0 &&
                allPairs.every((p) => isPathConnected(p.color, workingPaths[p.color], pairsByColor));
            if (allDone) {
                activeColor.value = null;
                emit('move-completed');
                emit('all-connected');
            }
        }
    } else if (blockedReason && ['wall', 'bridge_turn_forbidden', 'foreign_endpoint'].includes(blockedReason)) {
        const now = performance.now();
        if (!lastBlockedFlash || now - lastBlockedFlash.at > 260) {
            lastBlockedFlash = { cell: targetCell, at: now };
            audioEngine.playBlocked();
            emit('blocked', blockedReason);
        }
    }
}

function handlePointerMove(e: PointerEvent): void {
    const cell = getCellFromPointer(e);
    hoveredCell.value = cell;
    if (props.readonly || !activeColor.value || !cell) return;
    e.preventDefault();
    stepTowardCell(cell);
}

function handlePointerUp(): void {
    if (activeColor.value) {
        // Clean up 1-cell dangling starts
        const current = props.paths[activeColor.value];
        if (current && current.length < 2) {
            const next = clonePaths(props.paths);
            delete next[activeColor.value];
            emit('update:paths', next);
        } else if (didModifyInDrag) {
            emit('move-completed');
        }
    }
    activeColor.value = null;
    didModifyInDrag = false;
}

// ============================================================
// 60FPS HTML5 CANVAS RENDERER
// ============================================================
function renderFrame(ts: number): void {
    rafId = requestAnimationFrame(renderFrame);
    const canvas = canvasRef.value;
    if (!canvas || !props.boardConfig) return;

    // Keep backing buffer synced if browser zoom / DPI changed
    const currentDpr = Math.min(window.devicePixelRatio || 1, 2);
    if (currentDpr !== dpr) {
        resizeCanvas();
    }

    const dt = lastFrameTs ? Math.min(0.05, Math.max(0, (ts - lastFrameTs) / 1000)) : 0.016;
    lastFrameTs = ts;
    packetTime += dt;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    // Always reset transform deterministically to prevent cumulative scaling
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.save();

    const n = props.gridSize;
    const cellSize = boardPx / n;
    const isDark = props.theme === 'dark';
    const { bridges, pairsByColor } = buildBoardLookup(props.boardConfig);

    // 1. Background surface (Warm Tactile Studio Paper vs Matte Carbon PCB)
    ctx.fillStyle = isDark ? '#181512' : '#efeae0';
    ctx.fillRect(0, 0, boardPx, boardPx);

    // Subtle warm radial studio vignette
    if (isDark) {
        const grad = ctx.createRadialGradient(
            boardPx * 0.5,
            boardPx * 0.5,
            cellSize * 0.5,
            boardPx * 0.5,
            boardPx * 0.5,
            boardPx * 0.78
        );
        grad.addColorStop(0, 'rgba(234, 88, 12, 0.06)');
        grad.addColorStop(1, 'rgba(20, 18, 16, 0)');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, boardPx, boardPx);
    }

    // 2. Subtle cell fill for occupied paths (soft colored tint)
    for (const [color, coords] of Object.entries(props.paths || {})) {
        if (!Array.isArray(coords) || coords.length < 2) continue;
        const meta = getColorMeta(color);
        const connected = isPathConnected(color, coords, pairsByColor);
        ctx.fillStyle = isDark
            ? connected
                ? meta.bgSoft
                : 'rgba(168, 162, 158, 0.06)'
            : connected
              ? meta.bgSoft
              : 'rgba(28, 25, 23, 0.04)';
        for (const [r, c] of coords) {
            if (bridges.has(cellKey(r, c))) continue;
            ctx.fillRect(c * cellSize + 1.5, r * cellSize + 1.5, cellSize - 3, cellSize - 3);
        }
    }

    // 3. Grid lines & tactile intersection pins
    ctx.strokeStyle = isDark ? 'rgba(120, 113, 108, 0.3)' : 'rgba(168, 162, 158, 0.55)';
    ctx.lineWidth = 1;
    for (let i = 0; i <= n; i++) {
        const pos = Math.round(i * cellSize) + 0.5;
        ctx.beginPath();
        ctx.moveTo(pos, 0);
        ctx.lineTo(pos, boardPx);
        ctx.stroke();

        ctx.beginPath();
        ctx.moveTo(0, pos);
        ctx.lineTo(boardPx, pos);
        ctx.stroke();
    }

    // Hover highlight
    if (hoveredCell.value && !props.readonly) {
        const [hr, hc] = hoveredCell.value;
        ctx.fillStyle = isDark ? 'rgba(245, 240, 232, 0.06)' : 'rgba(28, 25, 23, 0.05)';
        ctx.fillRect(hc * cellSize + 1, hr * cellSize + 1, cellSize - 2, cellSize - 2);
    }

    // 4. Walls (Armored Firewall Blocks)
    for (const [r, c] of props.boardConfig.walls || []) {
        drawWallTile(ctx, r, c, cellSize, isDark);
    }

    // 5. Bridge Base Underlay (Perpendicular Overpass)
    for (const [r, c] of props.boardConfig.bridges || []) {
        drawBridgeUnderlay(ctx, r, c, cellSize, isDark);
    }

    // 6. Draw Paths with Bridge Over/Under Layering!
    // Pass A: vertical segments crossing bridges + all non-bridge segments
    // Pass B: horizontal bridge overpass segments (drawn ABOVE vertical crossing!)
    const bridgeHorizontalOverlay: BridgeOverlaySegment[] = [];

    for (const [color, coords] of Object.entries(props.paths || {})) {
        if (!Array.isArray(coords) || coords.length < 2) continue;
        const meta = getColorMeta(color);
        const connected = isPathConnected(color, coords, pairsByColor);

        for (let i = 0; i < coords.length - 1; i++) {
            const a = coords[i];
            const b = coords[i + 1];
            const aIsBridge = bridges.has(cellKey(a[0], a[1]));
            const bIsBridge = bridges.has(cellKey(b[0], b[1]));
            const isHoriz = a[0] === b[0];

            if ((aIsBridge || bIsBridge) && isHoriz) {
                bridgeHorizontalOverlay.push({ a, b, meta, connected });
            } else {
                drawCableSegment(ctx, a, b, cellSize, meta, isDark, connected);
            }
        }
    }

    // Draw bridge overpass rails before horizontal top layer so vertical cables visibly pass UNDER!
    for (const [r, c] of props.boardConfig.bridges || []) {
        drawBridgeRails(ctx, r, c, cellSize, isDark);
    }

    // Pass B: horizontal cables passing OVER bridges
    for (const seg of bridgeHorizontalOverlay) {
        drawCableSegment(ctx, seg.a, seg.b, cellSize, seg.meta, isDark, seg.connected);
    }

    // 7. Live 60fps Glowing Data Packets streaming along connected cables!
    for (const [color, coords] of Object.entries(props.paths || {})) {
        if (!Array.isArray(coords) || coords.length < 2) continue;
        if (!isPathConnected(color, coords, pairsByColor)) continue;
        const meta = getColorMeta(color);
        drawFlowingPackets(ctx, coords, cellSize, meta, isDark, packetTime);
    }

    // 8. Endpoint Nodes (Source / Target sockets)
    for (const pair of props.boardConfig.pairs || []) {
        const meta = getColorMeta(pair.color);
        const connected = isPathConnected(pair.color, props.paths[pair.color], pairsByColor);
        const isActive = activeColor.value === pair.color;
        drawEndpointNode(ctx, pair.start[0], pair.start[1], cellSize, meta, isDark, connected, isActive, packetTime);
        drawEndpointNode(ctx, pair.end[0], pair.end[1], cellSize, meta, isDark, connected, isActive, packetTime);
    }

    // 9. Blocked cell feedback ring
    if (lastBlockedFlash) {
        const age = Math.max(0, (ts - lastBlockedFlash.at) / 340);
        if (age < 1) {
            const [br, bc] = lastBlockedFlash.cell;
            const cx = (bc + 0.5) * cellSize;
            const cy = (br + 0.5) * cellSize;
            const ringRadius = Math.max(1, cellSize * (0.26 + age * 0.2));
            ctx.save();
            ctx.strokeStyle = `rgba(244, 63, 94, ${1 - age})`;
            ctx.lineWidth = 3;
            ctx.beginPath();
            ctx.arc(cx, cy, ringRadius, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        } else {
            lastBlockedFlash = null;
        }
    }

    // 10. Power Surge Shockwave on Victory (Warm Signal Orange / Copper pulse)
    if (surgeWave) {
        const age = Math.max(0, (ts - surgeWave.startAt) / 950);
        if (age < 1) {
            const radius = Math.max(1, boardPx * 0.85 * age);
            ctx.save();
            ctx.strokeStyle = isDark
                ? `rgba(251, 146, 60, ${(1 - age) * 0.85})`
                : `rgba(224, 79, 22, ${(1 - age) * 0.72})`;
            ctx.lineWidth = Math.max(1, 6 * (1 - age) + 1);
            ctx.beginPath();
            ctx.arc(boardPx * 0.5, boardPx * 0.5, radius, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        } else {
            surgeWave = null;
        }
    }

    // 11. Particles
    if (particles.length > 0) {
        const nextParticles: Particle[] = [];
        for (const p of particles) {
            p.x += p.vx * dt;
            p.y += p.vy * dt;
            p.vx *= 0.94;
            p.vy *= 0.94;
            p.life -= p.decay * dt;
            if (p.life > 0) {
                const particleRadius = Math.max(0.5, p.radius * p.life);
                ctx.save();
                ctx.globalAlpha = Math.max(0, p.life);
                ctx.fillStyle = p.color;
                ctx.shadowColor = p.color;
                ctx.shadowBlur = isDark ? 8 : 3;
                ctx.beginPath();
                ctx.arc(p.x, p.y, particleRadius, 0, Math.PI * 2);
                ctx.fill();
                ctx.restore();
                nextParticles.push(p);
            }
        }
        particles = nextParticles;
    }

    ctx.restore();
    ctx.setTransform(1, 0, 0, 1, 0, 0);
}

function drawWallTile(
    ctx: CanvasRenderingContext2D,
    r: number,
    c: number,
    cellSize: number,
    isDark: boolean
): void {
    const pad = Math.max(3, cellSize * 0.08);
    const x = c * cellSize + pad;
    const y = r * cellSize + pad;
    const w = cellSize - pad * 2;
    const radius = Math.max(4, cellSize * 0.12);

    ctx.save();
    roundRect(ctx, x, y, w, w, radius);
    ctx.fillStyle = isDark ? '#2b2622' : '#d6cfc2';
    ctx.fill();
    ctx.strokeStyle = isDark ? '#57534e' : '#a8a29e';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    // Diagonal brushed-metal firewall stripes
    ctx.clip();
    ctx.strokeStyle = isDark ? 'rgba(214, 211, 209, 0.12)' : 'rgba(68, 64, 60, 0.14)';
    ctx.lineWidth = 2;
    for (let offset = -w; offset < w * 2; offset += 9) {
        ctx.beginPath();
        ctx.moveTo(x + offset, y);
        ctx.lineTo(x + offset - w, y + w);
        ctx.stroke();
    }

    // Center X lock mark
    const cx = c * cellSize + cellSize / 2;
    const cy = r * cellSize + cellSize / 2;
    const s = cellSize * 0.12;
    ctx.strokeStyle = isDark ? 'rgba(214, 211, 209, 0.45)' : 'rgba(68, 64, 60, 0.55)';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(cx - s, cy - s);
    ctx.lineTo(cx + s, cy + s);
    ctx.moveTo(cx + s, cy - s);
    ctx.lineTo(cx - s, cy + s);
    ctx.stroke();
    ctx.restore();
}

function drawBridgeUnderlay(
    ctx: CanvasRenderingContext2D,
    r: number,
    c: number,
    cellSize: number,
    isDark: boolean
): void {
    const pad = Math.max(3, cellSize * 0.07);
    const x = c * cellSize + pad;
    const y = r * cellSize + pad;
    const w = cellSize - pad * 2;
    const radius = Math.max(4, cellSize * 0.12);

    ctx.save();
    roundRect(ctx, x, y, w, w, radius);
    ctx.fillStyle = isDark ? 'rgba(41, 37, 36, 0.8)' : 'rgba(229, 222, 210, 0.9)';
    ctx.fill();
    ctx.strokeStyle = isDark ? 'rgba(251, 146, 60, 0.45)' : 'rgba(180, 83, 9, 0.42)';
    ctx.lineWidth = 1.25;
    ctx.setLineDash([4, 3]);
    ctx.stroke();
    ctx.restore();
}

function drawBridgeRails(
    ctx: CanvasRenderingContext2D,
    r: number,
    c: number,
    cellSize: number,
    isDark: boolean
): void {
    const x = c * cellSize;
    const y = r * cellSize;
    const bandHalf = cellSize * 0.24;
    const cy = y + cellSize / 2;

    // Tactile overpass deck plate masking vertical wire right in the middle
    ctx.save();
    ctx.fillStyle = isDark ? 'rgba(24, 21, 18, 0.92)' : 'rgba(239, 234, 224, 0.94)';
    ctx.fillRect(x + cellSize * 0.12, cy - bandHalf, cellSize * 0.76, bandHalf * 2);

    // Warm machined rails (top and bottom edge of horizontal overpass)
    ctx.strokeStyle = isDark ? 'rgba(168, 162, 158, 0.65)' : 'rgba(87, 83, 78, 0.65)';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(x + cellSize * 0.1, cy - bandHalf);
    ctx.lineTo(x + cellSize * 0.9, cy - bandHalf);
    ctx.moveTo(x + cellSize * 0.1, cy + bandHalf);
    ctx.lineTo(x + cellSize * 0.9, cy + bandHalf);
    ctx.stroke();
    ctx.restore();
}

function drawCableSegment(
    ctx: CanvasRenderingContext2D,
    a: GridPoint,
    b: GridPoint,
    cellSize: number,
    meta: ColorMeta,
    isDark: boolean,
    connected: boolean
): void {
    const x1 = (a[1] + 0.5) * cellSize;
    const y1 = (a[0] + 0.5) * cellSize;
    const x2 = (b[1] + 0.5) * cellSize;
    const y2 = (b[0] + 0.5) * cellSize;
    const thickness = Math.max(8, cellSize * 0.25);

    ctx.save();
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';

    // Outer glow when connected or in dark mode
    if (isDark || connected) {
        ctx.shadowColor = meta.glow;
        ctx.shadowBlur = connected ? (isDark ? 16 : 8) : 6;
    }

    ctx.strokeStyle = isDark ? meta.hex : meta.lightStroke;
    ctx.lineWidth = thickness;
    ctx.beginPath();
    ctx.moveTo(x1, y1);
    ctx.lineTo(x2, y2);
    ctx.stroke();

    // Inner bright fiber core
    ctx.shadowBlur = 0;
    ctx.strokeStyle = connected ? meta.core : meta.bright;
    ctx.globalAlpha = connected ? 0.85 : 0.45;
    ctx.lineWidth = Math.max(2.5, thickness * 0.3);
    ctx.beginPath();
    ctx.moveTo(x1, y1);
    ctx.lineTo(x2, y2);
    ctx.stroke();
    ctx.restore();
}

function drawFlowingPackets(
    ctx: CanvasRenderingContext2D,
    coords: GridPoint[],
    cellSize: number,
    meta: ColorMeta,
    isDark: boolean,
    timeSec: number
): void {
    const totalSegments = coords.length - 1;
    if (totalSegments <= 0) return;

    const packetCount = Math.max(2, Math.min(5, Math.ceil(totalSegments / 2.2)));
    const speed = 2.6; // cells per second

    ctx.save();
    for (let p = 0; p < packetCount; p++) {
        const offset = (timeSec * speed + (p * totalSegments) / packetCount) % totalSegments;
        const segIdx = Math.floor(offset);
        const frac = offset - segIdx;
        const a = coords[segIdx];
        const b = coords[Math.min(segIdx + 1, coords.length - 1)];

        const px = ((a[1] + (b[1] - a[1]) * frac) + 0.5) * cellSize;
        const py = ((a[0] + (b[0] - a[0]) * frac) + 0.5) * cellSize;

        ctx.shadowColor = meta.bright;
        ctx.shadowBlur = isDark ? 14 : 6;
        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.arc(px, py, Math.max(3, cellSize * 0.085), 0, Math.PI * 2);
        ctx.fill();
    }
    ctx.restore();
}

function drawEndpointNode(
    ctx: CanvasRenderingContext2D,
    r: number,
    c: number,
    cellSize: number,
    meta: ColorMeta,
    isDark: boolean,
    connected: boolean,
    isActive: boolean,
    timeSec: number
): void {
    const cx = (c + 0.5) * cellSize;
    const cy = (r + 0.5) * cellSize;
    const baseRadius = cellSize * (isActive ? 0.34 : 0.31);

    ctx.save();

    // Pulsing outer ring when connected
    if (connected) {
        const pulse = 0.5 + 0.5 * Math.sin(timeSec * 4.2);
        ctx.strokeStyle = meta.bright;
        ctx.globalAlpha = 0.25 + pulse * 0.35;
        ctx.lineWidth = 2.2;
        ctx.beginPath();
        ctx.arc(cx, cy, baseRadius + 3 + pulse * 3, 0, Math.PI * 2);
        ctx.stroke();
        ctx.globalAlpha = 1;
    }

    // Main socket disc
    ctx.shadowColor = meta.glow;
    ctx.shadowBlur = isDark ? (connected ? 18 : 10) : 5;
    ctx.fillStyle = isDark ? meta.hex : meta.lightStroke;
    ctx.beginPath();
    ctx.arc(cx, cy, baseRadius, 0, Math.PI * 2);
    ctx.fill();

    // Rim highlight
    ctx.shadowBlur = 0;
    ctx.strokeStyle = meta.core;
    ctx.lineWidth = 2;
    ctx.stroke();

    // Crisp accessibility symbol inside node
    ctx.fillStyle = '#ffffff';
    ctx.font = `700 ${Math.max(10, Math.round(cellSize * 0.25))}px "JetBrains Mono", monospace`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(meta.symbol, cx, cy + 0.5);

    ctx.restore();
}

function roundRect(
    ctx: CanvasRenderingContext2D,
    x: number,
    y: number,
    w: number,
    h: number,
    r: number
): void {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
}

let resizeObserver: ResizeObserver | null = null;

onMounted(() => {
    resizeCanvas();
    if (typeof ResizeObserver !== 'undefined' && containerRef.value) {
        resizeObserver = new ResizeObserver(() => resizeCanvas());
        resizeObserver.observe(containerRef.value);
    }
    window.addEventListener('resize', resizeCanvas);
    rafId = requestAnimationFrame(renderFrame);
});

onBeforeUnmount(() => {
    if (rafId) cancelAnimationFrame(rafId);
    if (resizeObserver) resizeObserver.disconnect();
    window.removeEventListener('resize', resizeCanvas);
});
</script>

<template>
    <div ref="containerRef" class="relative mx-auto flex w-full max-w-140 items-center justify-center">
        <canvas
            ref="canvasRef"
            :aria-label="t('board.canvasAriaLabel')"
            class="block rounded-2xl border-2 shadow-lg transition-colors"
            :class="[
                theme === 'dark'
                    ? 'border-stone-700/90 shadow-black/50'
                    : 'border-paper-border shadow-stone-300/60',
                readonly ? 'cursor-default' : 'cursor-pointer',
            ]"
            style="touch-action: none; user-select: none; -webkit-user-select: none;"
            @pointerdown="handlePointerDown"
            @pointermove="handlePointerMove"
            @pointerup="handlePointerUp"
            @pointercancel="handlePointerUp"
            @pointerleave="hoveredCell = null"
        />
    </div>
</template>
