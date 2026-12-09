/// <reference types="vite/client" />

import type { Locale, PacketFlowConfig } from '@/types/packetflow';

declare global {
    interface Window {
        __PACKETFLOW_LOCALE__?: Locale;
        __PACKETFLOW_CONFIG__?: PacketFlowConfig;
        webkitAudioContext?: typeof AudioContext;
    }
}

export {};
