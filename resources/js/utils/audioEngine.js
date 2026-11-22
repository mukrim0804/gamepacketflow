/**
 * Zero-dependency Web Audio API harmonic synthesizer for PacketFlow.
 * Produces gentle, pleasant synth tones without external MP3 assets.
 */
class PacketAudioEngine {
    constructor() {
        this.ctx = null;
        this.enabled = true;
        // C-major pentatonic frequencies for smooth melodic stepping
        this.scale = [261.63, 293.66, 329.63, 392.0, 440.0, 523.25, 587.33, 659.25, 783.99, 880.0];
    }

    setEnabled(val) {
        this.enabled = Boolean(val);
    }

    ensureContext() {
        if (!this.enabled || typeof window === 'undefined') {
            return null;
        }
        if (!this.ctx) {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) {
                return null;
            }
            this.ctx = new AudioCtx();
        }
        if (this.ctx.state === 'suspended') {
            this.ctx.resume().catch(() => {});
        }
        return this.ctx;
    }

    playTone(freq, duration = 0.09, type = 'sine', peakGain = 0.06, delay = 0) {
        const ctx = this.ensureContext();
        if (!ctx) {
            return;
        }
        const now = ctx.currentTime + delay;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.type = type;
        osc.frequency.setValueAtTime(freq, now);

        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.exponentialRampToValueAtTime(peakGain, now + 0.012);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + duration);

        osc.connect(gain);
        gain.connect(ctx.destination);

        osc.start(now);
        osc.stop(now + duration + 0.02);
    }

    playStep(stepIndex = 0) {
        const freq = this.scale[stepIndex % this.scale.length];
        this.playTone(freq, 0.075, 'triangle', 0.045);
    }

    playBacktrack() {
        this.playTone(220, 0.055, 'sine', 0.03);
    }

    playConnect(pairIndex = 0) {
        const base = this.scale[(pairIndex % 5) + 2];
        this.playTone(base, 0.16, 'sine', 0.07, 0);
        this.playTone(base * 1.25, 0.18, 'triangle', 0.06, 0.055);
        this.playTone(base * 1.5, 0.24, 'sine', 0.055, 0.11);
    }

    playBlocked() {
        this.playTone(135, 0.09, 'sawtooth', 0.035);
    }

    playUndo() {
        this.playTone(330, 0.07, 'sine', 0.04, 0);
        this.playTone(261.63, 0.08, 'sine', 0.035, 0.045);
    }

    playHint() {
        this.playTone(523.25, 0.12, 'sine', 0.05, 0);
        this.playTone(659.25, 0.18, 'triangle', 0.05, 0.08);
    }

    playVictory() {
        const notes = [523.25, 659.25, 783.99, 1046.5, 1318.51];
        notes.forEach((freq, idx) => {
            this.playTone(freq, 0.34, idx % 2 === 0 ? 'triangle' : 'sine', 0.075, idx * 0.075);
        });
    }
}

export const audioEngine = new PacketAudioEngine();
