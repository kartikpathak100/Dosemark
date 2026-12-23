# Software Requirements Specification (SRS) — Dosemark

**Standard:** Structured after IEEE Std 830-1998 / ISO/IEC/IEEE 29148:2018  
**Project:** Dosemark (`medicine-recall-repo`) — Packet-Level Medicine Recall Tracker  
**Authors / Maintainers:** Jeet Chaudhari (`@chaudharijeet`), Kartik Pathak (`@kartikpathak100`)  
**Version:** 2.1  
**Status:** Classroom Prototype (Hardened + Phone PWA + Accessibility Edition)  
**Technology Stack:** PHP 8.4 · MySQL 8.4 (InnoDB) · HTML5 / CSS3 / Vanilla ES Modules · Self-Hosted Tesseract.js WASM · Docker Compose · Playwright & `axe-core`

> **Safety & Scope Notice:** Dosemark is a college Web Technology prototype using fictional medicines, pharmacies, and recall notices. It does **not** connect to real regulatory feeds (CDSCO/FDA), transmit SMS/WhatsApp/email messages, or provide medical diagnosis or treatment advice. Never enter real patient or contact data.

---

## Abstract

Households routinely store multiple medicine packets that share the same brand name, strength, dosage form, and manufacturer while belonging to different manufacturing batches. Cut blister strips often lose their printed batch numbers, recalls are frequently announced after a medicine course has already been finished, older adults and low-vision users struggle with dense interfaces, and uploading photos of medicine labels to cloud servers raises patient privacy concerns.

**Dosemark** is a packet-level medicine recall and household medicine management system designed to bridge physical medicine storage with accurate digital tracking. Each physical box, bottle, tube, or cut strip is recorded separately alongside its batch code, quantity, purchase date, pharmacy, expiry month, and current status (in use, finished, returned, or disposed), and paired with a unique, color-independent hand-drawn envelope symbol so users can identify the exact packet at home without confusion. Whenever a medicine is added, a missing batch is later filled in, or a recall notice is published or withdrawn, Dosemark automatically evaluates exact batch matches, flags uncertain packets as possible matches, alerts users even for previously finished courses, and provides a quick batch comparator.

To reduce manual entry errors while protecting privacy, Dosemark reads printed medicine labels directly on the user's device without uploading photos, rejects unclear multi-label images, and requires user confirmation before saving. Beyond individual tracking, it supports pharmacy checkout safety by blocking recalled batches at the counter, linking purchases through one-time receipt codes or store-specific consent codes, and providing live alert updates with customizable SMS, WhatsApp, and Email notification previews. Designed for everyday use across phones and desktops, Dosemark includes instant search and symbol lookup, an Easy Reading (larger text) mode, home-screen installation with offline access, and a structured foundation for proactive medicine expiry, refill, and recall follow-up reminders. Operating currently as a fictional-data classroom prototype, it also outlines the clear roadmap required to connect live regulatory recall feeds, real-world reminder and messaging delivery, and verified pharmacy systems for production use.

**Keywords:** Medicine Recall Tracking · Packet-Level Traceability · Hand-Drawn Envelope Marks · Private Label Scanning · Pharmacy Checkout Safety · Medicine & Expiry Reminders · Accessible Mobile Experience

---

## 1. Introduction

### 1.1 Purpose
This Software Requirements Specification (SRS) defines the functional, non-functional, interface, security, accessibility, Progressive Web App (PWA), and data requirements for **Dosemark**, enabling developers, reviewers, and academic evaluators to verify implementation completeness against requirements.

### 1.2 Scope
Household medicine packets frequently share the same brand name, strength, dosage form, and manufacturer while originating from **different manufacturing batches**. Cut blister strips often lose their printed batch number. Dosemark solves physical-to-digital identification by:

1. Recording **each physical dispensing packet or cut strip** independently.
2. Assigning a **unique, workspace-scoped hand-drawn envelope symbol** (16 pen-friendly SVG marks plus `M1`, `M2`, … fallback).
3. Executing a **bidirectional, idempotent, event-sourced reconciliation engine** whenever a packet is registered, a missing batch is added, or a recall notice is published/withdrawn.
4. Providing **on-device, zero-upload OCR** to read one clearly printed label line with mandatory human verification.
5. Delivering an **accessible, senior-friendly, installable Phone PWA** with Easy Reading (larger text) mode, gentle reduced-motion-safe animations, and a static offline fallback.

### 1.3 Definitions, Acronyms, and Abbreviations
| Term | Definition |
| --- | --- |
| **Workspace** | An isolated practice tenant (`workspace_id`) containing its own products, purchases, notices, alerts, receipts, and store links. |
| **Packet / Purchase** | A single physical medicine box, bottle, tube, or cut strip stored as one row in `purchases`. |
| **Envelope Mark** | A unique positive integer (`1..16` SVG pen drawings, `17+` rendered as `M1`, `M2`, …) drawn on the outer envelope to identify a packet. |
| **Batch / Lot** | Case-sensitive manufacturing identifier (`1–32` chars, binary collation `utf8mb4_bin`). `NULL` on a purchase means unknown; `NULL` on a notice means all batches. |
| **PRG** | Post/Redirect/Get HTTP pattern returning `303 See Other` after every `POST` mutation. |
| **OCR** | Optical Character Recognition executed locally inside a browser Web Worker using bundled Tesseract.js 6.0.1 WASM. |
| **PWA** | Progressive Web App supporting home-screen installation via `manifest.webmanifest` and shell caching via `sw.js`. |
| **CSRF** | Cross-Site Request Forgery mitigated using per-session 256-bit tokens verified with `hash_equals()`. |
| **RBAC** | Role-Based Access Control enforced server-side via `actionsFor($role)`. |
| **WCAG 2.1 AA** | Web Content Accessibility Guidelines version 2.1 Level AA compliance verified via `axe-core`. |

### 1.4 References
- [README.md](../README.md) — Setup, daily commands, testing instructions, and project boundaries.
- [docs/how-it-works.md](how-it-works.md) — Architecture trace, WT syllabus mapping, and viva rules.
- [docs/demo.md](demo.md) — Classroom demonstration scenarios (packets A–D, late recall, pharmacy paths).
- [docs/licenses/README.md](licenses/README.md) — Third-party asset credits and licenses.

---

## 2. Overall Description

### 2.1 Product Perspective
Dosemark operates as a self-contained two-container web application orchestrated via Docker Compose:
- **Web container (`web`)**: `php:8.4-cli-alpine` running as non-root `www-data` with `PHP_CLI_SERVER_WORKERS=4`, routing requests through `public/router.php` so `app/`, `views/`, `database/`, and `bin/` remain unexposed.
- **Database container (`db`)**: `mysql:8.4` (InnoDB, `utf8mb4`, UTC session timezone) persisted in a named Docker volume (`mysql`).
- **Browser client**: Zero external CDN dependencies. All fonts, SVG sprites, illustrations, PWA icons, service worker, and Tesseract.js LSTM OCR binaries load strictly from `'self'`.

```mermaid
flowchart LR
    Customer["Customer (Web / Phone PWA)"]
    Pharmacy["Demo Pharmacy Counter (Cedar / Riverbend)"]
    Editor["Notice Editor"]
    Reviewer["Recall Reviewer"]
    App["Dosemark Web Service (PHP 8.4 + router.php)"]
    OCR["On-Device OCR (Tesseract.js WASM in Browser)"]
    DB[("MySQL 8.4 InnoDB")]

    Customer -->|"HTTPS / HTTP + CSRF"| App
    Customer -->|"Local image (never uploaded)"| OCR
    Pharmacy -->|"POS Sale & Receipt Code"| App
    Editor -->|"Draft Recall Notice"| App
    Reviewer -->|"Publish / Withdraw Notice"| App
    App -->|"Native Prepared SQL + FOR UPDATE"| DB
```

### 2.2 User Classes and Characteristics
| Role Key | Display Name | Primary Goals | Key Design Needs |
| --- | --- | --- | --- |
| `customer` | Customer (including older adults / low-vision users) | Save packets, draw envelope marks, scan labels, link receipts, connect pharmacies, review recalls, compare batches. | Plain warm English (minimal jargon), large readable text toggle, generous touch targets (`36–46 px`, `>= 44 px` for primary buttons/nav/close/tabs/links), high WCAG 2.1 AA contrast, phone home-screen installability. |
| `cedar` / `river` | Cedar Pharmacy / Riverbend Chemists | Record medicine sales, block recalled batches, issue 12-char receipt codes, or auto-sync using a store-specific `DM-` code. | Immediate sale-block feedback, copyable one-time receipt codes, visible assigned envelope mark at checkout. |
| `editor` | Notice editor | Draft simulated batch-specific or all-batch recall notices. | Safe staging (`Draft` does not trigger alerts or block sales). |
| `reviewer` | Reviewer | Verify and publish draft notices or withdraw active notices; inspect audit history. | Explicit confirmation checkbox, immutable audit log of notice references. |

### 2.3 Operating Environment
- **Server / Host:** Docker Engine with Compose v2 (`start_interval` healthcheck support), macOS / Linux / Windows (WSL2).
- **Client Browsers:** Current Chromium, Firefox, Safari (iOS/macOS). Responsive from **320 px** narrow phones to **1360 px+** desktops.
- **Test Environment:** PHP 8.4 CLI, MySQL 8.4, Node.js 22+, Playwright 1.62.1, `axe-core` 4.14.1.

### 2.4 Design and Implementation Constraints
1. **Fixed Stack:** Must remain PHP 8.4, MySQL 8.4, vanilla HTML5/CSS3/ES Modules, self-hosted Tesseract.js, and Docker Compose (no runtime npm/Composer frameworks).
2. **Zero External Runtime Calls:** CSP (`default-src 'self'`) and Playwright network assertions prohibit external CDNs, analytics, or third-party fonts.
3. **No Real Medical / Messaging Claims:** All external messaging channels (`SMS`, `WhatsApp`, `Email`) are simulated plain-text previews.
4. **Role Switcher Boundary:** All 5 roles share one isolated practice workspace inside the demo so a single student or evaluator can demonstrate the end-to-end flow.

### 2.5 Assumptions and Dependencies
- Sample records are dated relative to workspace creation time (`-$daysAgo days`).
- All database timestamps are stored in UTC (`SET time_zone = '+00:00'`) and formatted for display in `Asia/Kolkata` (`IST`).
- Browser `localStorage` and Service Workers may be unavailable in restricted contexts; the app degrades gracefully.

### 2.6 Development Methodology (SDLC)
Dosemark follows **Iterative & Incremental Development / Evolutionary Prototyping with Spiral-inspired risk-driven iterations**. Each iteration builds working, testable software while prioritizing the highest technical, safety, or usability risks discovered in the prior cycle. It is **not** a rigid Waterfall model and **not** a full formal Boehm Spiral (which adds commercial budget, contract, and procurement gates outside an academic project).

| Iteration | Primary Objective | Key Risks Addressed | Verification |
| --- | --- | --- | --- |
| **1 — Core Recall & Traceability Engine** (`database/001_initial.sql`) | Packet ledger, unique envelope marks, draft → publish → withdraw workflow, exact/possible reconciliation, and zero-upload on-device OCR. | Batch/product mismatch, silent alert loss, and cloud exposure of medicine photos. | Core rule checks in `tests/domain.php` and `tests/label.mjs`. |
| **2 — Pharmacy Consent & Checkout Guard** (`database/002_pharmacy_consent.sql`) | Recalled sale blocking, one-time receipt claim via `POST`/session, and store-scoped `DM-` auto-sync consent. | Secret leakage in URLs, cross-store code abuse, and duplicate invoice writes. | Consent and checkout isolation tests in `tests/domain.php` and `tests/browser.cjs`. |
| **3 — Security, Concurrency & Indexing Hardening** (`database/003_hardening_indexes.sql`) | Atomic `FOR UPDATE` fixed-window throttling checked before secret comparisons, router `404`/`HEAD` workspace protection, secondary query indexes, strict `request_key` payload idempotency, and opportunistic stale-guest pruning. | Race conditions, brute-force attempts, anonymous workspace bloat, and unindexed alert lookups. | 61 domain assertions, locked `bin/migrate.php`, and `bin/check`. |
| **4 — Phone PWA, Senior Accessibility & CI Hardening** | Installable manifest/icons, safe shell-only service worker + `/offline.html`, Easy Reading mode, reduced-motion-safe animations, 320 px layout fixes, `nav .count` selector fix, and co-ownership in `.github/CODEOWNERS`. | Mobile usability barriers, low-vision contrast/sizing failures, and automated CI regressions. | `tests/browser.cjs` + `axe-core` WCAG 2.1 AA audits across 320–1360 px viewports. |

---

## 3. Functional Requirements

### 3.1 Workspace Isolation & Account Management
- **FR-01 (Auto-Provisioned Guest Workspace):** On a first cookieless `GET /`, the system shall create an isolated workspace seeded with 9 fictional products, 11 packet records (7 current, 4 finished, 1 unknown batch), and 1 published recall (`DEMO-041` for `NV-2841`). `HEAD` requests and unknown routes (`404`) shall not create database workspaces (`HEAD /` exits before provisioning).
- **FR-02 (Save Practice Account):** A guest customer may convert their workspace into a saved account using a unique username (`[a-z0-9_-]{3,30}`) and password (`12–72` UTF-8 bytes matching bcrypt's 72-byte limit, no NUL bytes), hashed with `PASSWORD_DEFAULT`. Duplicate concurrent signups shall fail cleanly with a validation error (never HTTP 500).
- **FR-03 (Sign In / Sign Out):** Saved accounts shall support login with timing-safe verification (dummy bcrypt fallback) and logout that deletes anonymous guest workspaces and provisions a fresh guest workspace with a regenerated session ID.
- **FR-04 (Stale Guest Pruning):** On workspace creation, the system shall opportunistically prune expired anonymous workspaces (`username IS NULL`, inactive > 30 days) in bounded batches.
- **FR-05 (Role Switching):** Users may switch among `customer`, `cedar`, `river`, `editor`, and `reviewer`. Switching roles shall clear transient receipt/sync session pointers and rotate the CSRF token.

### 3.2 Packet Registration & Envelope Marks
- **FR-06 (Manual Registration):** Customers may register a packet using an existing or newly created product (`name`, `maker`, `form`), quantity (`1–999`), purchase date (`1900-01-01` to today), optional expiry month (`>= purchase month`), optional pharmacy, optional batch (`1–32` safe chars) or explicit `"unknown"`, and an unused envelope mark.
- **FR-07 (Strict Payload Idempotency):** Submitting the same 32-hex `request_key` with identical packet fields shall return the existing record without duplication; reusing the same `request_key` with *different* fields shall be rejected with a `DomainException` before inserting new products. Client forms shall generate a fresh `request_key` on reset and browser bfcache restore.
- **FR-08 (Unique Envelope Marks):** Each packet in a workspace shall hold a unique positive integer mark (`1..16` SVG pen paths, `17+` rendered as `M1`, `M2`, …). The chooser suggests the lowest 6 unused marks; server validation accepts any unused positive integer within `INT UNSIGNED`.
- **FR-09 (Packet Lifecycle Status):** Customers may update a packet's status between `Current`, `Finished`, `Returned`, and `Disposed`. Non-current packets shall remain eligible for future recall matching.
- **FR-10 (One-Time Missing Batch Fill):** A packet saved with `batch = NULL` may have its batch supplied exactly once; once stored, subsequent attempts to overwrite it shall be rejected. Filling a batch triggers immediate reconciliation.
- **FR-11 (Find by Mark & Search/Filter):** Customers may locate any packet via its visual symbol grid (`#finder`) and filter/search medicines and purchases instantaneously by status tab, name, company, shop, mark name, or batch number, with a one-click reset button on empty results (`Clear search and show current` on Home; `Show all purchases` on Purchases).

### 3.3 On-Device Photo Reading (OCR)
- **FR-12 (Local OCR Execution):** Uploading a JPEG/PNG/WebP photo (`<= 10 MB`) or clicking **Try sample** shall decode, resize (`<= 1900 px`), and run Tesseract.js LSTM locally inside a Web Worker with a visible progress indicator. No image bytes shall leave the device.
- **FR-13 (Ambiguity & Collision Rejection):** `readLabel()` shall reject photos containing multiple batch labels or multiple *independent* product names (`Several labels detected`), reject over-length (`> 32` chars) or invalid batch characters, and resolve substring name overlaps (e.g., `"Velora 10"` inside `"Velora 10 mg"`) via span containment.
- **FR-14 (Human-in-the-Loop Verification):** OCR suggestions shall prefill `#packet-form` with `scanned=1` and require ticking the mandatory verification checkbox (enforced via HTML5 `required` and server-side validation) before saving.

### 3.4 Recall Notices, Matching & Reconciliation
- **FR-15 (Draft Staging):** The `editor` may draft notices with a workspace-unique reference, product, reason, and either a specific batch or explicit all-batches (`NULL`). Drafts shall generate zero alerts and shall not block pharmacy sales.
- **FR-16 (Publish & Withdraw Transitions):** The `reviewer` may transition `Draft → Published` or `Published → Withdrawn` after ticking confirmation. Invalid or repeated transitions shall be rejected.
- **FR-17 (Exact Batch Matching Rules):** Matching requires identical `(workspace_id, product_id)` and enforces binary equality (`utf8mb4_bin` + PHP `===`), keeping case (`A1 ≠ a1`), leading zeros (`00001 ≠ 1`), and `0` vs `O` strictly distinct.
- **FR-18 (Scoped Bidirectional Reconciliation):** `reconcile($workspaceId, $productId, ?$purchaseId, ?$noticeId)` shall run on packet add, missing-batch fill, notice publish, and notice withdrawal, producing idempotent state transitions (`Exact`, `Possible`, `Withdrawn`, `Different`) scoped to the affected record when specified.
- **FR-19 (Append-Only Alert History & Independent Read State):** Prior alerts shall never be deleted or overwritten. New transitions append a row and mark older rows for the same `(purchase_id, notice_id)` as read. Marking an alert read (`read` / `read_all`) shall verify workspace ownership and shall **not** clear recall status.
- **FR-20 (Batch Comparison Tool):** On an active batch-specific alert detail view, customers may compare a printed or OCR-scanned batch directly against the notice target, receiving color + text semantic feedback without claiming safety on mismatch.

### 3.5 Pharmacy Checkout, Receipts & Consent
- **FR-21 (Recall Sale Blocking):** Issuing a receipt at `Cedar Pharmacy` or `Riverbend Chemists` shall fail with `"Sale blocked"` if a `Published` notice matches the `(product_id, batch)` (or all batches).
- **FR-22 (Idempotent Invoice Issuance):** Re-submitting the same `(store, invoice)` with identical payload returns the original 12-hex receipt code; differing payloads or linking modes shall be rejected.
- **FR-23 (One-Time Receipt Claim via POST/Session):** Customers submit receipt codes via `POST` (`action=lookup`); codes stay inside `$_SESSION['pending_receipt']` (never in URLs). Claiming re-checks active recalls at claim time, requires consent, and stamps `claimed_at`.
- **FR-24 (Store-Scoped Auto-Registration Consent):** Customers may independently connect/disconnect `Cedar Pharmacy` and `Riverbend Chemists`, generating a store-specific `DM-XXXXXXXX` code verified with `hash_equals()`. Disconnecting requires matching the exact code (protecting newer reconnections) and retains all historical purchases. Auto-sync snapshots `workspaces.channels` into `synced_sales`.

### 3.6 Live Updates, Previews & Audit Trail
- **FR-25 (Channel Preview Snapshots):** Users may toggle `SMS`, `WhatsApp`, and `Email` previews. Each alert and auto-synced purchase snapshots preferences at creation time so later changes never rewrite history.
- **FR-26 (Non-Destructive Cross-Session Polling):** Visible customer tabs shall poll `GET /updates.php` every 15 seconds (and on `visibilitychange`, `online`, and bfcache `pageshow`) with header `X-Dosemark-View`. New alerts or purchases trigger a sticky banner (`#updates`) without resetting open forms. Unauthenticated polls without a cookie shall return `{"changedSession":true}` without creating session files.
- **FR-27 (Audit Activity Log):** State-changing actions (`add`, `batch`, `state`, `connect`, `disconnect`, `sale`, `draft`, `publish`, `withdraw`) shall append bounded (`<= 30` actor, `<= 160` description chars) entries to `activity`, logging notice references (`DEMO-...`) instead of raw notice IDs.

### 3.7 Phone PWA & Senior-Friendly UX
- **FR-28 (Installable Phone PWA):** The application shall expose `/manifest.webmanifest` (`application/manifest+json`, `orientation: "any"`), PNG icons (`192×192`, `512×512`, maskable `512×512`, `180×180` Apple touch icon), shortcuts (`My medicines`, `Purchases`, `Alerts`), and `beforeinstallprompt` install buttons hidden until supported, plus iPhone Safari instructions.
- **FR-29 (Safe Service Worker & Offline Fallback):** `/sw.js` (`Service-Worker-Allowed: /`) shall precache only small static shell assets (excluding `/assets/reader/` multi-MB OCR files), use stale-while-revalidate for mutable CSS/JS/manifest files, pass `/updates.php`, `/health.php`, and non-`GET` requests untouched, never cache dynamic PHP HTML, and serve `/offline.html` strictly on navigation network failure.
- **FR-30 (Easy Reading Mode & Copy Preservation):** Users shall be able to toggle **Larger text** mode (`18 px` body with explicit overrides across nav, cards, forms, dialogs, hero, and mobile pairs; `>= 50 px` controls; relaxed tracking) persisted in `localStorage` (`dosemark-text-size`), with `aria-live="polite"` announcements and clipboard copy buttons that preserve their SVG icon.

---

## 4. External Interface Requirements

### 4.1 User Interface Requirements
- Server-rendered HTML5 using native `<dialog>`, `<details>`, `<dl>`, `<progress>`, skip-to-content link, and semantic landmarks.
- Responsive across **320 px, 360 px, 375 px, 390 px, 440 px, 640 px, 768 px, 970 px, 1100 px, and 1360 px** with zero horizontal overflow and zero `.toolbar`/`.page-title`/`.card-status` crowding.
- Gentle entry animations (`fade-in`, `fade-up`, `dialog-in`, `pop-in`, chevron rotation, card hover lift) disabled completely under `@media (prefers-reduced-motion: reduce)`.
- Generous touch targets (`>= 44 px` on primary/small buttons, nav links, tabs, modal close/dismiss, checkboxes' `.tick` rows, footer actions, and links; `36 px` symbol links on desktop / `34 px` at `<= 780 px`; 3×2 grid for `.choices` below `420 px`).

### 4.2 HTTP / Server Endpoints
| Route | Method(s) | Response / Purpose |
| --- | --- | --- |
| `/` (`/?page=...`) | `GET`, `HEAD`, `POST` | Front controller for customer & role pages; `POST` returns `303 See Other` (PRG). `PUT`/others return `405`. |
| `/health.php` | `GET` | JSON `{"ready":true}` (200) if migrations applied and DB reachable, else `503 {"ready":false}`. |
| `/updates.php` | `GET` | JSON `{latestAlert, unread, latestPurchase}` or `{"changedSession":true}` (no session created without cookie). |
| `/manifest.webmanifest` | `GET`, `HEAD` | Web App Manifest (`application/manifest+json`, `Cache-Control: no-cache`). `405` on others. |
| `/sw.js` | `GET`, `HEAD` | Service worker (`application/javascript`, `Service-Worker-Allowed: /`, `Cache-Control: no-cache`). `405` on others. |
| `/offline.html` | `GET`, `HEAD` | CSP-safe offline fallback page (`text/html`, zero inline scripts/styles). `405` on others. |
| `/assets/*` | `GET` | Realpath-guarded static assets (CSS, JS, fonts, SVG sprite, images, PDF kit, PNG icons, local Tesseract OCR). |
| Any unknown path | Any | HTTP `404` plain text via `public/router.php` without touching MySQL. |

### 4.3 Security Header Interface
Every HTML response from `index.php` emits (and `/offline.html` emits the static subset without `script-src`/`worker-src`/`connect-src`/`form-action` since it contains no scripts or forms):
- `Content-Security-Policy: default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; font-src 'self'; manifest-src 'self'; img-src 'self' data: blob:; worker-src 'self' blob:; connect-src 'self' blob:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'`
- `Cache-Control: private, no-store` (`no-cache` on static `/offline.html`)
- `X-Content-Type-Options: nosniff`
- `Referrer-Policy: no-referrer`
- `X-Frame-Options: DENY`
- `Permissions-Policy: camera=(self), microphone=(), geolocation=()`

---

## 5. Non-Functional Requirements

| ID | Category | Requirement |
| --- | --- | --- |
| **NFR-01** | Security — SQLi | All SQL uses native PDO prepared statements (`ATTR_EMULATE_PREPARES=false`, `MYSQL_ATTR_MULTI_STATEMENTS=false`). |
| **NFR-02** | Security — XSS | All dynamic output escaped with `htmlspecialchars(..., ENT_QUOTES \| ENT_SUBSTITUTE, 'UTF-8')` plus strict CSP. |
| **NFR-03** | Security — CSRF & RBAC | 256-bit CSRF token verified via `hash_equals()`; role actions enforced via `actionsFor($role)`. |
| **NFR-04** | Security — Sessions | `use_strict_mode=1`, `use_only_cookies=1`, `httponly`, `samesite=Lax`, accurate HTTPS detection (`!== 'off'`), `session_regenerate_id(true)` on workspace/auth transitions. |
| **NFR-05** | Security — Abuse Control | Atomic `FOR UPDATE` fixed-window throttling checked *before* secret comparisons across separate scopes (`login`, `signup`, `lookup`, `store_code`) with expired-row pruning; dummy bcrypt timing mitigation. |
| **NFR-06** | Security — Secrets & Containers | Random 192-bit `DB_PASSWORD` generated once with `umask 077`; web container runs as non-root `www-data` with root-owned app files (`COPY . .`). |
| **NFR-07** | Multi-Tenancy | Every child table enforces composite foreign keys `(workspace_id, <fk_id>)` inside InnoDB. |
| **NFR-08** | Concurrency & Atomicity | Mutations lock `workspaces.id FOR UPDATE` inside nest-safe `atomic()`. Migrations serialize via `GET_LOCK('dosemark_migrate', 30)`. |
| **NFR-09** | Performance | `PHP_CLI_SERVER_WORKERS=4`; `session_write_close()` before polling SQL; secondary indexes on `alerts(workspace_id, purchase_id, notice_id, id)`, `alerts(workspace_id, id)`, `login_attempts(started)`, and `workspaces(username, touched_at)`; `O(1)` ID-set stale checks in `alerts.php`. |
| **NFR-10** | Accessibility | Zero WCAG 2.1 Level A/AA violations verified by `axe-core` across all key views, including Easy Reading mode; text contrast `>= 4.5:1`, interactive border contrast `>= 3:1` (SC 1.4.11), and unrestricted orientation (SC 1.3.4). |
| **NFR-11** | Privacy | Zero external network requests; OCR images never uploaded; receipt/customer codes omitted from URLs; opaque server error logging. |
| **NFR-12** | Readability & Plain Language | Clear variable naming and plain-English UI strings avoiding developer jargon (e.g., `"12–72 characters"` for bcrypt-bounded passwords). |
| **NFR-13** | Reliability | PDO `ATTR_TIMEOUT=5`; healthcheck verifies JSON `{"ready":true}` with 3 s timeout; SQL migration splitter handles single/double quotes, backticks, `#`/`--`/`/* */` comments, and safe `RELEASE_LOCK`. |
| **NFR-14** | Offline Resilience | PWA installs on supported phones, revalidates mutable shell files, and serves `/offline.html` when unreachable without swallowing HTTP errors. |
| **NFR-15** | Testability | Automated 3-layer CI pipeline (`bin/check` → `tests/label.mjs` → `tests/browser.cjs`) run via GitHub Actions with `npm ci --ignore-scripts`. |
| **NFR-16** | Portability | Single-command startup (`./bin/start`) with LF-enforced shell scripts and zero BuildKit-only Docker syntax. |
| **NFR-17** | Compatibility | All existing public signatures in `app/domain.php` and `app/http.php` remain backward-compatible. |
| **NFR-18** | Licensing | All self-hosted fonts, icons, and OCR libraries include license texts under `docs/licenses/`. |

---

## 6. Data Architecture & State Model

### 6.1 Database Tables (Migrations `001`–`003`)
| Table | Primary Key | Key Constraints / Indexes | Purpose |
| --- | --- | --- | --- |
| `workspaces` | `id` | `UNIQUE(username)`, `INDEX guest_cleanup(username, touched_at)` | Isolated tenant root + preview channel `SET` |
| `products` | `id` | `UNIQUE(workspace_id, id)`, `UNIQUE(workspace_id, name, maker, form)` | Per-workspace medicine catalog |
| `purchases` | `id` | `batch utf8mb4_bin`, `CHECK qty 1..999`, `UNIQUE(workspace_id, mark)`, `UNIQUE(workspace_id, request_key)`, `INDEX packet_lookup` | Physical packet / cut strip ledger |
| `receipts` | `id` | `batch utf8mb4_bin`, `CHECK qty 1..999`, `UNIQUE(workspace_id, store, invoice)`, `UNIQUE(workspace_id, code)` | Pharmacy sales & one-time claim codes |
| `notices` | `id` | `batch utf8mb4_bin`, `UNIQUE(workspace_id, reference)`, `INDEX notice_lookup` | Draft / Published / Withdrawn recalls |
| `alerts` | `id` | `UNIQUE(workspace_id, purchase_id, notice_id, kind)`, `INDEX unread`, `INDEX alert_pair_latest`, `INDEX alert_workspace_latest` | Append-only recall event log |
| `activity` | `id` | `INDEX(workspace_id, id)` | Bounded audit trail |
| `login_attempts` | `bucket` | `INDEX started_at(started)` | Scoped fixed-window rate limiter |
| `pharmacy_links` | `id` | `UNIQUE(workspace_id, store)`, `UNIQUE(workspace_id, customer_code)` | Per-store customer auto-sync consent |
| `synced_sales` | `(workspace_id, receipt_code)` | `UNIQUE(workspace_id, purchase_id)` | Auto-synced receipt ↔ purchase link + channel snapshot |
| `migrations` | `file` | Created by `bin/migrate.php` | Applied SQL migration tracker |

### 6.2 Acyclic Alert State Machine (DAG)
```mermaid
stateDiagram-v2
    [*] --> Exact : "Published notice matches batch or NULL (all batches)"
    [*] --> Possible : "Published specific notice + purchase batch IS NULL"
    Possible --> Exact : "addBatch() supplies matching batch"
    Possible --> Different : "addBatch() supplies non-matching batch"
    Possible --> Withdrawn : "Reviewer withdraws notice"
    Exact --> Withdrawn : "Reviewer withdraws notice"
    Different --> [*]
    Withdrawn --> [*]
```

---

## 7. Requirements Traceability Matrix

| Req ID(s) | Primary Implementation Files | Verification |
| --- | --- | --- |
| FR-01–FR-05 | `app/demo.php`, `app/http.php`, `public/index.php`, `public/router.php` | `tests/domain.php`, `tests/browser.cjs` |
| FR-06–FR-11 | `app/domain.php`, `app/ui.php`, `views/home.php`, `views/purchases.php`, `views/packet.php`, `views/dialogs.php`, `public/assets/app.js` | `tests/domain.php`, `tests/browser.cjs` |
| FR-12–FR-14 | `public/assets/label.js`, `public/assets/app.js`, `views/dialogs.php`, `app/http.php` | `tests/label.mjs`, `tests/browser.cjs` |
| FR-15–FR-20 | `app/domain.php`, `views/review.php`, `views/alerts.php`, `views/alert.php`, `public/assets/app.js` | `tests/domain.php`, `tests/browser.cjs` |
| FR-21–FR-24 | `app/domain.php`, `views/pharmacy.php`, `views/claim.php`, `views/account.php`, `database/002_pharmacy_consent.sql` | `tests/domain.php`, `tests/browser.cjs` |
| FR-25–FR-27 | `app/domain.php`, `app/http.php`, `public/updates.php`, `public/assets/app.js` | `tests/domain.php`, `tests/browser.cjs` |
| FR-28–FR-30 | `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, `public/assets/icons/*`, `public/router.php`, `views/layout.php`, `views/account.php`, `public/assets/style.css`, `public/assets/app.js` | `tests/browser.cjs` (manifest/SW/icons/Easy Reading/copy icon); manual phone test for `beforeinstallprompt` & offline banner |
| NFR-01–NFR-09 | `app/database.php`, `app/http.php`, `bin/migrate.php`, `database/003_hardening_indexes.sql`, `Dockerfile`, `compose.yaml` | `bin/check`, `tests/domain.php`, `tests/browser.cjs` |
| NFR-10–NFR-18 | `public/assets/style.css`, `views/*.php`, `.github/workflows/checks.yml`, `docs/licenses/` | `tests/browser.cjs` (`axe-core` + widths) + static contrast/license/CI review |

---

## 8. Real-World Relevance, Gap Analysis & Issue Resolution Roadmap

### 8.1 Real-World Problems Solved by the Prototype
The recall-matching problem Dosemark addresses is genuine in everyday household medicine safety:

- **Same medicine, different manufacturing batches:** Physical-to-digital envelope marks (`1..16` color-independent SVG shapes plus `M1`–`Mn` fallback) help people pick up the right packet before comparing printed batch codes.
- **Cut blister strips with missing batches:** Saving a packet with `batch = NULL` flags it as **Possible match** against specific recalls and transitions cleanly to **Recall match** or **Different batch** once the printed code is recovered.
- **Late recalls on finished courses:** `Finished`, `Returned`, and `Disposed` records remain eligible for reconciliation so delayed notices still surface with their original envelope mark and purchase context.
- **Label-scanning privacy:** On-device Tesseract.js WebAssembly OCR keeps images inside the browser Web Worker, rejects ambiguous multi-label photos, and requires human verification before saving.
- **Senior and low-vision accessibility:** Installable Phone PWA support, Easy Reading mode, generous touch targets, WCAG 2.1 AA contrast, and zero external runtime trackers reduce friction on mobile devices.

### 8.2 Prototype Engineering, Accessibility & CI Issues Resolved
| Defect / Issue Found | Resolution Implemented |
| --- | --- |
| Throwaway workspaces created on `404` or `HEAD /` | `public/router.php` returns `404` and exits `HEAD` without provisioning MySQL workspaces. |
| Rate-limiter reset/order flaw in `throttle()` | Atomic `INSERT IGNORE` + `FOR UPDATE` fixed window checked *before* secret comparisons across `login`, `signup`, `lookup`, and `store_code`. |
| Modal closing accidentally on padding clicks | Added `getBoundingClientRect()` backdrop guard with `event.detail !== 0` check in `public/assets/app.js`. |
| `.symbol` border contrast below WCAG 2.1 SC 1.4.11 (`2.82:1`) | Darkened border to `#82879e` (`3.33:1` against white). |
| `nav .count` returning `NaN` in `tests/browser.cjs` (`unread` sr text nested inside `.count`) | Moved `<span class="sr unread-sr"> unread</span>` outside `<span class="count">` in `views/layout.php` and synchronized it in `public/assets/app.js` (avoiding `aria-prohibited-attr` on plain spans). |
| Narrow-phone (`320`–`395 px`) Easy Reading hero and control overflow | Hidden `.hero-art` and widened `.hero-copy` at `<= 610 px`, and added narrow-phone Easy Reading font clamps for `nav a`, `.demo-switch`, `.actions .btn`, and `.tabs button` at `<= 395 px` in `public/assets/style.css`. |
| Portability & test flakiness | Added `aria-label` on `#scan-progress` (`views/dialogs.php`), `(int)` cast on `GET_LOCK` (`bin/migrate.php`), `mb_substr` fallback (`app/domain.php`), `(int)` clamp assertions (`tests/domain.php`), and a deterministic `serviceWorker.ready` race check (`tests/browser.cjs`). |
| Governance & stale documentation | Updated `.github/CODEOWNERS` to `@chaudharijeet @kartikpathak100`, redesigned `README.md`, and aligned the guest cleanup note in `docs/how-it-works.md` with `app/demo.php`. |

### 8.3 Remaining Production Gaps & Resolution Roadmap
Because Dosemark is an academic prototype using fictional data, the following items are required before serving real patients or pharmacies:

| Issue / Production Gap | Current Prototype Scope | Required Real-World Resolution |
| --- | --- | --- |
| **Authoritative Regulatory Recall Feed** | Fictional manual notices (`DEMO-041`) | Authenticated ingestion from CDSCO / FDA / EMA feeds with schema validation, cryptographic provenance, and dual-reviewer sign-off. |
| **External Alert Delivery** | Simulated SMS / WhatsApp / Email text previews only | Verified contact ownership, explicit channel consent, DLT/SMS, WhatsApp Business & Web Push gateways, delivery receipts, retry queues, and escalation. |
| **Pharmacy POS & Packaging Identification** | Simulated Cedar/Riverbend checkout & line OCR | GS1 DataMatrix 2D barcode/QR decoding and signed pharmacy POS API webhooks. |
| **Multi-Organization Auth & RBAC** | Shared workspace demo role switcher | Isolated identity domains per user, pharmacy, and regulator with MFA, scoped RBAC, and password recovery. |
| **Auditable Batch Correction & Appeals** | One-time batch fill on `NULL`; stored batches locked | Pharmacist-verified correction and notice-appeal workflow preserving immutable audit lineage. |
| **Production Infrastructure & Transport** | PHP built-in CLI server over local HTTP | Nginx/Caddy + PHP-FPM behind HTTPS/TLS 1.3, `SECURE_COOKIES=1`, HSTS, shared session store, monitoring, and tested encrypted backups. |
| **Scheduled Retention & Data Lifecycle** | Opportunistic 5-row guest cleanup on new visits | Scheduled retention jobs, strict data minimization, and user export/erasure endpoints. |
| **Legal, Privacy & Clinical Validation** | Fictional academic dataset | DPDP Act / healthcare data-protection legal review, clear non-diagnostic boundaries, and usability trials with older adults and pharmacists. |

---

## 9. Final Statement (Conclusion)

Dosemark demonstrates that a lightweight, zero-framework web stack—PHP 8.4, MySQL 8.4 (InnoDB), vanilla HTML5/CSS3/ES Modules, self-hosted Tesseract.js WebAssembly, and Docker Compose—can solve the core engineering challenges of packet-level medicine recall tracking without external trackers or cloud photo uploads. By combining hand-drawn physical envelope marks, case- and leading-zero-sensitive batch matching, idempotent event-sourced reconciliation, defense-in-depth server hardening, and a senior-friendly WCAG 2.1 AA installable Phone PWA, the project turns an abstract safety issue into a concrete, verifiable software system.

All audited prototype defects across security throttling, workspace routing, accessibility contrast, narrow-phone Easy Reading layout, numeric unread polling selectors, documentation consistency, and repository co-ownership have been resolved on the feature branch and checked against available automated tests. While Dosemark remains a classroom prototype operating strictly on fictional data today, Section 8 provides a transparent, complete engineering and regulatory roadmap for evolving this architecture into a production healthcare service.
