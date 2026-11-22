# PacketFlow (`flow.mukrim.my.id`)

Fullstack circuit/packet routing puzzle game built with **Laravel 13 + Vue 3 (Composition API) + Pinia + Tailwind CSS v4 + Vite + HTML5 Canvas 60fps + Web Audio API**.

## Key Highlights

- **60fps Interactive Circuit Board (`FlowBoard.vue`):** Smooth mouse & mobile touch dragging (`touch-action: none`), animated glowing data packets streaming across connected routes, perpendicular over/under **Bridge** rendering, armored **Wall** blocks, particle bursts, and a **Power Surge** victory wave.
- **Tactile Dual Theme:** Default **Studio Paper** (warm alabaster & industrial signal orange) + toggleable **Carbon PCB** (warm matte graphite & copper) — zero generic dark-blue styling.
- **Web Audio API Synthesizer:** Procedural pentatonic tones and harmonic connect/victory chords with mute toggle and zero external audio files.
- **Server-Authoritative Anti-Cheat (`FlowSolutionVerifier` + `RunTokenService`):**
  - Stateless HMAC-SHA256 `run_token` issued on level start.
  - Deterministic 7-check geometric verifier on Laravel (`grid_bounds`, `all_pairs_present`, `endpoints_matched`, `orthogonal_steps`, `no_wall_violations`, `no_collisions`, `valid_bridges`).
  - Authoritative server-calculated coverage %, stars (1–3), score, and SHA-256 `verified_hash`.
  - Built-in **Verifier Inspector** drawer with live cheat-simulation buttons (Teleport Path & Forged HMAC -> HTTP `422`).
- **3 Game Modes + Level Builder:**
  - **Campaign:** 12 curated levels (`5×5` Easy to `8×8` Hard with Walls & Bridges), all covered by PHPUnit.
  - **Daily Challenge:** Deterministic daily rotating puzzle + daily leaderboard (no cron daemon required).
  - **Community & Level Builder:** Visual `5×5`–`8×8` editor where creators must test-solve their level and pass `FlowSolutionVerifier` before publishing with a short share link (`/play/{shareCode}`).
  - **Watch Replay:** Replay any verified leaderboard champion's solution step-by-step directly on the board.
- **cPanel Shared Hosting Friendly:** PHP 8.3 compatible, MySQL `utf8mb4_unicode_ci` migrations, zero WebSocket daemon, zero `fileinfo` dependency, zero `mb_strimwidth`/`Str::limit`.

## Local Development

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan serve
```

## Running Tests

```bash
php artisan test
```
