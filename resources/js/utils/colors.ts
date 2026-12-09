import type { ColorMeta, FlowColor } from '@/types/packetflow';

export const FLOW_COLORS: Record<FlowColor, ColorMeta> = {
    cyan: {
        name: 'Teal',
        symbol: 'A',
        hex: '#0d9488',
        bright: '#2dd4bf',
        core: '#ccfbf1',
        glow: 'rgba(20, 184, 166, 0.45)',
        bgSoft: 'rgba(13, 148, 136, 0.13)',
        lightStroke: '#0f766e',
    },
    amber: {
        name: 'Ochre',
        symbol: 'B',
        hex: '#d97706',
        bright: '#fbbf24',
        core: '#fef3c7',
        glow: 'rgba(245, 158, 11, 0.45)',
        bgSoft: 'rgba(217, 119, 6, 0.14)',
        lightStroke: '#b45309',
    },
    rose: {
        name: 'Crimson',
        symbol: 'C',
        hex: '#e11d48',
        bright: '#fb7185',
        core: '#ffe4e6',
        glow: 'rgba(225, 29, 72, 0.45)',
        bgSoft: 'rgba(225, 29, 72, 0.12)',
        lightStroke: '#be123c',
    },
    emerald: {
        name: 'Olive',
        symbol: 'D',
        hex: '#16a34a',
        bright: '#4ade80',
        core: '#dcfce7',
        glow: 'rgba(34, 197, 94, 0.45)',
        bgSoft: 'rgba(22, 163, 74, 0.13)',
        lightStroke: '#15803d',
    },
    violet: {
        name: 'Plum',
        symbol: 'E',
        hex: '#7c3aed',
        bright: '#a78bfa',
        core: '#ede9fe',
        glow: 'rgba(139, 92, 246, 0.45)',
        bgSoft: 'rgba(124, 58, 237, 0.12)',
        lightStroke: '#6d28d9',
    },
    orange: {
        name: 'Signal',
        symbol: 'F',
        hex: '#ea580c',
        bright: '#fb923c',
        core: '#ffedd5',
        glow: 'rgba(234, 88, 12, 0.48)',
        bgSoft: 'rgba(234, 88, 12, 0.14)',
        lightStroke: '#c2410c',
    },
    sky: {
        name: 'Cobalt',
        symbol: 'G',
        hex: '#2563eb',
        bright: '#60a5fa',
        core: '#dbeafe',
        glow: 'rgba(59, 130, 246, 0.45)',
        bgSoft: 'rgba(37, 99, 235, 0.12)',
        lightStroke: '#1d4ed8',
    },
    pink: {
        name: 'Coral',
        symbol: 'H',
        hex: '#db2777',
        bright: '#f472b6',
        core: '#fce7f3',
        glow: 'rgba(219, 39, 119, 0.45)',
        bgSoft: 'rgba(219, 39, 119, 0.12)',
        lightStroke: '#be185d',
    },
};

export const COLOR_ORDER: readonly FlowColor[] = [
    'cyan',
    'amber',
    'rose',
    'emerald',
    'violet',
    'orange',
    'sky',
    'pink',
];

function isFlowColor(key: string): key is FlowColor {
    return key in FLOW_COLORS;
}

export function getColorMeta(colorKey: string): ColorMeta {
    return isFlowColor(colorKey) ? FLOW_COLORS[colorKey] : FLOW_COLORS.cyan;
}
