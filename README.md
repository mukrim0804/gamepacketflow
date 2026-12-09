# PacketFlow

[![CI](https://github.com/mukrim0804/gamepacketflow/actions/workflows/ci.yml/badge.svg)](https://github.com/mukrim0804/gamepacketflow/actions/workflows/ci.yml)

**Live Demo:** [flow.mukrim.my.id](https://flow.mukrim.my.id/?lang=en)

Circuit and data-packet routing puzzle game with a deterministic server-side anti-cheat engine, built with **Laravel 13**, **Vue 3 + Pinia (strict TypeScript)**, **Tailwind CSS v4**, **HTML5 Canvas (60fps)**, **Web Audio API**, and **PostgreSQL 16 / MySQL 8 / SQLite** support.

## Features

- **60fps HTML5 Canvas Circuit Board (`FlowBoard.vue`):** Pointer & mobile touch dragging (`touch-action: none`), streaming data packets, perpendicular over/under **Bridge** rendering, **Wall** obstacles, particle bursts, and a victory power-surge wave.
- **Server-Authoritative Anti-Cheat (`RunTokenService` + `FlowSolutionVerifier`):** Stateless HMAC-SHA256 run tokens, 7 deterministic geometric checks, server-clamped timing, SHA-256 `verified_hash` checksums, structured JSON rejection logging (`packetflow_json`), and a live **Verifier Inspector** drawer with HTTP `422` cheat simulations.
- **4 Play Modes:**
  - **Campaign:** 12 curated levels (`5×5` to `8×8`) verified by PHPUnit.
  - **Endless Protocol (Level 13+):** Server-generated procedural maps (`ProceduralLevelGenerator`) signed with stateless HMAC `endless_token` and encrypted single-path `hint_token`.
  - **Daily Challenge:** Deterministic daily rotating board + daily leaderboard without background cron daemons.
  - **Community Level Builder & Watch Replay:** Visual `5×5`–`8×8` editor requiring a server-verified test-solve before publishing `/play/{shareCode}` links, plus step-by-step replay of verified leaderboard runs.
- **Bilingual EN/ID Sync & Dual Theme:** Instant Indonesian/English toggle synced across subdomains (`mukrim_lang` cookie) with compile-time TypeScript key parity (`id.ts` ↔ `en.ts`), plus Studio Paper (light) and Carbon PCB (dark) themes.
- **Production Observability:** `GET /api/health` database connectivity + latency probe (`200`/`503`), Monolog JSON logging channel (`packetflow_json`), and `php artisan packetflow:db:explain` for live query plan inspection.

## Architecture & Trade-offs

PacketFlow separates 60fps client-side circuit interaction from server-authoritative verification. The Vue 3 + Pinia frontend (written in strict TypeScript) renders paths, animated data packets, and bridge crossings on HTML5 Canvas while synthesizing audio procedurally via the Web Audio API. Because any browser state can be manipulated, the client is treated as untrusted for scoring and leaderboard persistence.

Starting a run issues a stateless HMAC-SHA256 `run_token` (`RunTokenService`) binding the level `share_code`, issue timestamp, expiration, nonce, and hashed IP. Submitting a solution verifies the signature and runs `FlowSolutionVerifier`, a deterministic 7-check geometric engine (`grid_bounds`, `all_pairs_present`, `endpoints_matched`, `orthogonal_steps`, `no_wall_violations`, `no_collisions`, `valid_bridges`). Authoritative duration is clamped against server-elapsed time (with an 800 ms network grace window), and rejected runs are logged as structured JSON (`packetflow_json`) while returning HTTP `422` diagnostics to the Verifier Inspector.

**Key trade-offs:** Stateless HMAC tokens eliminate Redis/session lock overhead and keep shared-hosting deployments simple, at the cost of no per-token single-use revocation list (mitigated by rate limiting and timing bounds). Likewise, storing board configs and verified paths as JSON alongside a mixed-direction composite leaderboard index `(level_id, score DESC, duration_ms ASC, id ASC)` delivers single-query index scans on PostgreSQL 16 while preserving zero-friction portability across MySQL 8 and SQLite.

```mermaid
sequenceDiagram
    actor Player
    participant Client as Vue 3 + Canvas Client
    participant API as Laravel LevelController
    participant HMAC as RunTokenService (HMAC-SHA256)
    participant Verifier as FlowSolutionVerifier (7 Checks)
    participant DB as PostgreSQL 16 / MySQL 8
    participant Log as packetflow_json (Monolog)

    Player->>Client: Select level & begin routing
    Client->>API: POST /api/levels/{code}/start
    API->>HMAC: issue(share_code, ip)
    HMAC-->>API: base64url(payload).hmac_sha256
    API-->>Client: 200 { run_token, issued_at_ms }

    Player->>Client: Connect all color pairs on 60fps canvas
    Client->>API: POST /api/levels/{code}/submit { run_token, paths, duration_ms }
    API->>HMAC: verify(run_token, share_code)

    alt Forged or expired token
        HMAC-->>API: valid = false (TOKEN_REJECTED)
        API->>Log: warning(anticheat.token_rejected)
        API-->>Client: 422 TOKEN_REJECTED
    else Valid HMAC token
        HMAC-->>API: valid = true, server_elapsed_ms
        API->>Verifier: verify(grid_size, board_config, paths)
        Note over Verifier: 7 deterministic checks:<br/>1. grid_bounds  2. all_pairs_present<br/>3. endpoints_matched  4. orthogonal_steps<br/>5. no_wall_violations  6. no_collisions<br/>7. valid_bridges
        alt Any geometric check fails
            Verifier-->>API: valid = false (checks, errors)
            API->>Log: warning(anticheat.solution_rejected)
            API-->>Client: 422 SOLUTION_REJECTED
        else All 7 checks pass
            Verifier-->>API: valid = true, coverage_pct, verified_hash
            API->>API: Clamp duration >= server_elapsed_ms - 800ms & calculate score
            API->>DB: INSERT level_runs + UPDATE levels stats
            API-->>Client: 201 VERIFIED { run, verification, leaderboard }
        end
    end
```

## Quick Start (Docker — 1 Command)

Starts **Nginx (`:8080`) + non-root PHP 8.3-FPM (`UID 1000`) + PostgreSQL 16**, automatically running migrations and seeding verified levels:

```bash
docker compose up -d --build
```

Open [http://localhost:8080](http://localhost:8080) or check health at [http://localhost:8080/api/health](http://localhost:8080/api/health).

To use the optional MySQL 8.4 profile instead of PostgreSQL 16:

```bash
DB_CONNECTION=mysql DB_HOST=mysql DB_PORT=3306 docker compose --profile mysql up -d --build
```

## Local Development (Without Docker)

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan serve
```

## Verification, Typecheck & Query Analysis

```bash
# Backend PHPUnit test suite (22 tests, 419+ assertions)
php artisan test

# Strict TypeScript check (vue-tsc --noEmit) & production Vite build
npm run typecheck
npm run build

# Inspect live EXPLAIN (ANALYZE, BUFFERS) plans for leaderboard & campaign queries
php artisan packetflow:db:explain --share-code=PF-C001
```
