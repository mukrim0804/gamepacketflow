import type {
    BoardConfig,
    BoardProgress,
    ExtendPathResult,
    FlowColor,
    GridPoint,
    NodePair,
    PathMap,
    PathSegment,
} from '@/types/packetflow';

export interface EndpointLookupEntry {
    color: FlowColor;
    role: 'start' | 'end';
}

export interface BoardLookup {
    walls: Set<string>;
    bridges: Set<string>;
    endpoints: Map<string, EndpointLookupEntry>;
    pairsByColor: Map<string, NodePair>;
}

export type BridgeAxis = 'H' | 'V' | 'INVALID' | null;

export interface ExtendPathParams {
    gridSize: number;
    boardConfig: BoardConfig;
    paths: PathMap;
    activeColor: string;
    targetCell: GridPoint;
}

export function cellKey(r: number, c: number): string {
    return `${r},${c}`;
}

export function sameCell(a: GridPoint | null | undefined, b: GridPoint | null | undefined): boolean {
    return Boolean(a && b && a[0] === b[0] && a[1] === b[1]);
}

export function isAdjacent(a: GridPoint | null | undefined, b: GridPoint | null | undefined): boolean {
    if (!a || !b) return false;
    return Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]) === 1;
}

export function buildBoardLookup(boardConfig: BoardConfig | null | undefined): BoardLookup {
    const walls = new Set<string>();
    const bridges = new Set<string>();
    const endpoints = new Map<string, EndpointLookupEntry>();
    const pairsByColor = new Map<string, NodePair>();

    if (!boardConfig) {
        return { walls, bridges, endpoints, pairsByColor };
    }

    for (const [r, c] of boardConfig.walls || []) {
        walls.add(cellKey(r, c));
    }
    for (const [r, c] of boardConfig.bridges || []) {
        bridges.add(cellKey(r, c));
    }
    for (const pair of boardConfig.pairs || []) {
        pairsByColor.set(pair.color, pair);
        endpoints.set(cellKey(pair.start[0], pair.start[1]), { color: pair.color, role: 'start' });
        endpoints.set(cellKey(pair.end[0], pair.end[1]), { color: pair.color, role: 'end' });
    }

    return { walls, bridges, endpoints, pairsByColor };
}

export function isPathConnected(
    color: string,
    path: PathSegment | null | undefined,
    pairsByColor: Map<string, NodePair>
): boolean {
    const pair = pairsByColor.get(color);
    if (!pair || !Array.isArray(path) || path.length < 2) {
        return false;
    }
    const first = path[0];
    const last = path[path.length - 1];
    return (
        (sameCell(first, pair.start) && sameCell(last, pair.end)) ||
        (sameCell(first, pair.end) && sameCell(last, pair.start))
    );
}

/**
 * Determine which axis ('H' | 'V' | 'INVALID' | null) a path uses when passing through a bridge cell at index idx.
 */
export function getBridgeAxisAt(path: PathSegment | null | undefined, idx: number): BridgeAxis {
    if (!path || idx <= 0) return null;
    const prev = path[idx - 1];
    const curr = path[idx];
    if (idx < path.length - 1) {
        const next = path[idx + 1];
        if (prev[0] === curr[0] && next[0] === curr[0]) return 'H';
        if (prev[1] === curr[1] && next[1] === curr[1]) return 'V';
        return 'INVALID';
    }
    // Path currently terminates on the bridge cell while dragging
    if (prev[0] === curr[0]) return 'H';
    if (prev[1] === curr[1]) return 'V';
    return null;
}

/**
 * Attempt to extend activeColor's path to targetCell [r, c].
 * Returns { changed, paths, action: 'step'|'backtrack'|'connect'|'blocked'|'noop', reason? }
 */
export function tryExtendPath({
    gridSize,
    boardConfig,
    paths,
    activeColor,
    targetCell,
}: ExtendPathParams): ExtendPathResult {
    const [tr, tc] = targetCell;
    if (tr < 0 || tr >= gridSize || tc < 0 || tc >= gridSize) {
        return { changed: false, paths, action: 'blocked', reason: 'out_of_bounds' };
    }

    const { walls, bridges, endpoints, pairsByColor } = buildBoardLookup(boardConfig);
    const tKey = cellKey(tr, tc);

    if (walls.has(tKey)) {
        return { changed: false, paths, action: 'blocked', reason: 'wall' };
    }

    const currentPath: PathSegment = paths[activeColor]
        ? paths[activeColor].map((p): GridPoint => [p[0], p[1]])
        : [];
    if (currentPath.length === 0) {
        return { changed: false, paths, action: 'blocked', reason: 'no_active_path' };
    }

    const head = currentPath[currentPath.length - 1];
    if (sameCell(head, targetCell)) {
        return { changed: false, paths, action: 'noop' };
    }

    // Check backtracking onto own path
    const selfIndex = currentPath.findIndex((p) => sameCell(p, targetCell));
    if (selfIndex !== -1) {
        // Allow backtracking to any earlier point in own path if adjacent to head OR direct step back
        if (selfIndex === currentPath.length - 2) {
            const nextPaths = clonePaths(paths);
            nextPaths[activeColor] = currentPath.slice(0, selfIndex + 1);
            return { changed: true, paths: nextPaths, action: 'backtrack' };
        }
        return { changed: false, paths, action: 'blocked', reason: 'self_overlap' };
    }

    // If path already reached the other endpoint, stop extending forward
    if (isPathConnected(activeColor, currentPath, pairsByColor)) {
        return { changed: false, paths, action: 'blocked', reason: 'already_connected' };
    }

    if (!isAdjacent(head, targetCell)) {
        return { changed: false, paths, action: 'blocked', reason: 'not_adjacent' };
    }

    // Cannot step onto another color's endpoint
    const endpointHere = endpoints.get(tKey);
    if (endpointHere && endpointHere.color !== activeColor) {
        return { changed: false, paths, action: 'blocked', reason: 'foreign_endpoint' };
    }

    // If current head is ON a bridge cell, exiting it MUST continue in a straight line!
    const headKey = cellKey(head[0], head[1]);
    if (bridges.has(headKey) && currentPath.length >= 2) {
        const prev = currentPath[currentPath.length - 2];
        const enteringHorizontal = prev[0] === head[0];
        const exitingHorizontal = head[0] === tr;
        if (enteringHorizontal !== exitingHorizontal) {
            return { changed: false, paths, action: 'blocked', reason: 'bridge_turn_forbidden' };
        }
    }

    const nextPaths = clonePaths(paths);
    const incomingAxis: 'H' | 'V' = head[0] === tr ? 'H' : 'V';

    // Handle target cell occupancy by other colors
    if (bridges.has(tKey)) {
        // On a bridge, check if another color already uses the SAME axis
        for (const [otherColor, otherPath] of Object.entries(nextPaths)) {
            if (otherColor === activeColor || !Array.isArray(otherPath)) continue;
            const hitIdx = otherPath.findIndex((p) => sameCell(p, targetCell));
            if (hitIdx !== -1) {
                const otherAxis = getBridgeAxisAt(otherPath, hitIdx);
                if (otherAxis === incomingAxis) {
                    // Trim conflicting same-axis path cleanly
                    nextPaths[otherColor] = otherPath.slice(0, hitIdx);
                    if (nextPaths[otherColor].length < 2) {
                        delete nextPaths[otherColor];
                    }
                }
            }
        }
    } else {
        // Normal cell: trim any other color's path that occupies targetCell
        for (const [otherColor, otherPath] of Object.entries(nextPaths)) {
            if (otherColor === activeColor || !Array.isArray(otherPath)) continue;
            const hitIdx = otherPath.findIndex((p) => sameCell(p, targetCell));
            if (hitIdx !== -1) {
                nextPaths[otherColor] = otherPath.slice(0, hitIdx);
                if (nextPaths[otherColor].length < 2) {
                    delete nextPaths[otherColor];
                }
            }
        }
    }

    const updatedPath: PathSegment = [...currentPath, [tr, tc]];
    nextPaths[activeColor] = updatedPath;

    const nowConnected = isPathConnected(activeColor, updatedPath, pairsByColor);

    return {
        changed: true,
        paths: nextPaths,
        action: nowConnected ? 'connect' : 'step',
    };
}

export function computeBoardProgress(
    gridSize: number,
    boardConfig: BoardConfig | null | undefined,
    paths: PathMap
): BoardProgress {
    if (!boardConfig) {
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

    const { walls, pairsByColor } = buildBoardLookup(boardConfig);
    const totalPairs = (boardConfig.pairs || []).length;
    const totalPlayable = Math.max(1, gridSize * gridSize - walls.size);
    const covered = new Set<string>();
    const connectedColors: string[] = [];

    for (const pair of boardConfig.pairs || []) {
        const path = paths[pair.color];
        if (Array.isArray(path)) {
            for (const [r, c] of path) {
                covered.add(cellKey(r, c));
            }
            if (isPathConnected(pair.color, path, pairsByColor)) {
                connectedColors.push(pair.color);
            }
        }
    }

    return {
        connectedCount: connectedColors.length,
        totalPairs,
        coveragePct: Math.min(100, Math.round((covered.size / totalPlayable) * 100)),
        coveredCells: covered.size,
        totalPlayable,
        allConnected: totalPairs > 0 && connectedColors.length === totalPairs,
        connectedColors,
    };
}

export function clonePaths(paths: PathMap | null | undefined): PathMap {
    const copy: PathMap = {};
    for (const [color, coords] of Object.entries(paths || {})) {
        if (Array.isArray(coords) && coords.length > 0) {
            copy[color] = coords.map((p): GridPoint => [p[0], p[1]]);
        }
    }
    return copy;
}

export function formatDuration(ms: number | null | undefined): string {
    if (ms === null || ms === undefined || Number.isNaN(Number(ms))) {
        return '--:--';
    }
    const totalSec = Math.max(0, ms) / 1000;
    const mins = Math.floor(totalSec / 60);
    const secs = Math.floor(totalSec % 60);
    const tenths = Math.floor((totalSec - Math.floor(totalSec)) * 10);
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}.${tenths}`;
}
