<div align="center">

<img src="public/assets/logo.svg" width="76" height="76" alt="Dosemark logo">

# Dosemark

**Which strip was recalled?**

*Mark each medicine packet with a simple hand-drawn symbol so you can match recalls to the exact purchase and printed batch.*

<p>
  <img src="https://img.shields.io/badge/PHP-8.4-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.4">
  <img src="https://img.shields.io/badge/MySQL-8.4-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL 8.4">
  <img src="https://img.shields.io/badge/Vanilla-ES_Modules-F7DF1E?style=for-the-badge&logo=javascript&logoColor=1B1D33" alt="Vanilla ES Modules">
  <img src="https://img.shields.io/badge/Installable-PWA-6046E9?style=for-the-badge" alt="Installable PWA">
  <img src="https://img.shields.io/badge/WCAG_2.1-AA-116B56?style=for-the-badge" alt="WCAG 2.1 AA">
  <img src="https://img.shields.io/badge/Trackers-Zero-202237?style=for-the-badge" alt="Zero Runtime Trackers">
</p>

<p>
  <a href="https://kartikpathak100.github.io/Dosemark/"><b>Open Live Demo</b></a> ·
  <a href="https://github.com/kartikpathak100/Dosemark/raw/refs/heads/main/Dosemark.zip">Download Offline ZIP</a> ·
  <a href="docs/SRS.md">SRS Report</a> ·
  <a href="public/assets/classroom-kit.pdf">Printable Paper Kit</a> ·
  <a href="docs/demo.md">Classroom Scenarios</a> ·
  <a href="docs/how-it-works.md">Architecture &amp; WT Syllabus</a> ·
  <a href="#maintainers">Maintainers</a>
</p>

</div>

---

> [!IMPORTANT]
> **Classroom Prototype — Fictional Data Only.** All medicines, pharmacies, receipts, and recall notices in Dosemark are fictional. Never enter real health, prescription, or contact details. This project has no live regulator feed, sends no external messages, and provides no medical advice.

<div align="center">
  <img src="docs/dashboard.webp" width="900" alt="Dosemark desktop dashboard highlighting a recall for the triangle-and-dot marked Novacil 500 mg packet (batch NV-2841) alongside six current medicines">
  <br>
  <sub>Desktop dashboard showing the active <b>NV-2841</b> recall hero linked to its triangle-and-dot envelope mark, plus six current medicine cards.</sub>
</div>

---

## Two Ways to Run Dosemark

| | GitHub Pages &amp; Offline Demo | Full PHP + MySQL Project |
| --- | --- | --- |
| **Live / Start** | [Open Live Demo](https://kartikpathak100.github.io/Dosemark/) *(upstream: [chaudharijeet.github.io/Dosemark](https://chaudharijeet.github.io/Dosemark/))* or unzip `Dosemark.zip` | Run `./bin/start` with Docker Desktop |
| **Runtime** | PHP 8.4.29 compiled to WebAssembly inside a Web Worker | PHP 8.4 CLI server (4 workers) + `router.php` |
| **Database** | SQLite in browser memory + IndexedDB snapshot | MySQL 8.4 (InnoDB) in a Docker volume |
| **Installable PWA** | Browser sandbox demo + **Save offline copy** HTML export | Full manifest, service worker &amp; `/offline.html` |
| **Best For** | Instant preview, phones/laptops with zero setup, offline presentation | Studying PHP requests, sessions, MySQL migrations, and CI |

> **Going offline?** Use **Save offline copy** in the demo footer, or download and unzip [`Dosemark.zip`](https://github.com/kartikpathak100/Dosemark/raw/refs/heads/main/Dosemark.zip) *(or grab the latest build artifact from the `Deploy GitHub Pages` workflow)*. Open `Dosemark.html` in a current browser — each downloaded copy starts with fresh fictional records.

---

## Why Dosemark?

Two purchases can share the same medicine name, strength, and manufacturer while belonging to completely different manufacturing batches. Dosemark bridges printed batch labels and everyday home storage without specialized hardware or cloud uploads.

| Real-World Problem | How Dosemark Helps |
| --- | --- |
| **Same medicine, different batches** | Assigns each purchase a distinct hand-drawn mark for its outer envelope or box so you inspect the right packet first. |
| **Cut blister strips with missing batches** | Lets you save a packet without a batch number, flags it as a **Possible match** if that product is recalled, and reconciles when the batch is added later. |
| **Recalls published after a pack is finished** | Retains `Finished`, `Returned`, and `Disposed` packets in history so late notices still generate alerts with the original envelope mark. |
| **Privacy concerns when scanning labels** | Runs OCR locally inside your browser using self-hosted Tesseract.js WASM — photos never leave your device, and every scan requires human verification. |

---

## Key Capabilities

| Area | Highlights |
| --- | --- |
| **Packet Marks** | 16 color-independent hand-drawn SVG shapes (`Triangle with a dot`, `Circle with a plus`, `Two lines`, and more) with automatic `M1`–`Mn` fallback labels for larger histories. |
| **Bidirectional Recall Reconciliation** | Tracks `Exact`, `Possible`, `Withdrawn`, and `Different` alert states across earlier purchases, newly added packets, delayed batch entries, and withdrawn notices. |
| **On-Device Label OCR** | Self-hosted Tesseract.js WASM reads printed English labels and invoices offline, rejects ambiguous multi-batch scans, and requires explicit confirmation before saving. |
| **Phone PWA &amp; Easy Reading Mode** | Installable web app manifest, standalone shortcuts, service worker shell caching, static offline fallback page, `Larger text` mode across screens, WCAG 2.1 AA contrast, and `>=44px` tap targets. |
| **Role Separation &amp; Checkout Guard** | Switch between **Customer**, **Cedar Pharmacy**, **Riverbend Chemists**, **Notice editor**, and **Reviewer** inside an isolated workspace. Published recalls block checkout; store-scoped consent codes link future sales automatically. |
| **Defense-in-Depth Backend** | `public/router.php` enforces MIME/cache headers and returns `404` without creating throwaway workspaces; strict CSP, rotating CSRF tokens, row-locked `FOR UPDATE` rate limiting, idempotent retries, and isolated per-visitor workspaces. |

---

## System Architecture

```mermaid
flowchart LR
    subgraph Client["Browser / Installable PWA"]
        UI["HTML5 + CSS3 + ES Modules"]
        SW["Service Worker (offline.html + static shell)"]
        OCR["Tesseract.js WASM (on-device OCR)"]
    end

    subgraph Server["PHP 8.4 Web Container (or PHP-WASM Worker)"]
        Router["public/router.php (headers + static guard)"]
        Entry["public/index.php + updates.php + health.php"]
        HTTP["app/http.php (CSRF, RBAC, throttle)"]
        Domain["app/domain.php (reconcile, checkout, marks)"]
        Views["app/ui.php + views/*.php"]
    end

    subgraph DB["MySQL 8.4 Container (or SQLite in browser)"]
        Core["workspaces, products, purchases"]
        Recall["notices, alerts, activity"]
        Shop["receipts, pharmacy_links, synced_sales"]
    end

    UI --> Router
    SW --> Router
    UI --> OCR
    Router --> Entry
    Entry --> HTTP
    HTTP --> Domain
    HTTP --> Views
    Domain --> Core
    Domain --> Recall
    Domain --> Shop
```

> **Note:** Each visitor gets an isolated practice workspace seeded with 11 fictional packets and 1 active recall (`DEMO-041`). Visible customer tabs poll `/updates.php` every 15 seconds without putting medicine names or receipt codes into URLs.

---

## Quick Start (Docker + MySQL)

Install [Docker Desktop](https://www.docker.com/products/docker-desktop/) (with Docker Compose v2 supporting health check start intervals) and start it. No separate PHP, MySQL, or Node installation is required.

```sh
git clone https://github.com/kartikpathak100/Dosemark.git
cd Dosemark
./bin/start
```

Open **[http://localhost:3000](http://localhost:3000)**. The first build downloads Docker images and requires internet access.

### Guided 2-Minute Tour

1. **Review alert** — Inspect the recall notice for **Novacil 500 mg**, batch `NV-2841`, marked with a triangle and dot.
2. **Compare batches** — Test `NV-3012` inside the comparator. It belongs to a different packet of the same medicine (note: a different batch does not guarantee safety in real life).
3. **Find &amp; scan** — Try **Purchases → Find by mark** or **Scan packet → Try sample**, then confirm the suggested fields before saving.
4. **Switch roles** — Open **Demo mode** to act as a pharmacy, notice editor, or reviewer, or download the two-page printable paper kit. All roles share your workspace's fictional records.

<details>
<summary><b>Daily Docker Commands</b></summary>

<br>

| Goal | Command |
| --- | --- |
| First run or rebuild after editing files | `./bin/start` |
| Restart the existing build | `docker compose up --wait` |
| Check whether both services are healthy | `docker compose ps` |
| Stop both services and keep saved data | `docker compose down` |
| View recent PHP logs | `docker compose logs --tail 40 web` |
| Use another port if `3000` is busy | `PORT=3010 ./bin/start` |

</details>

<details>
<summary><b>Storage, <code>.env</code> &amp; Troubleshooting</b></summary>

<br>

- `bin/setup` generates a random database password once into an ignored `.env` file and builds the `web` image.
- `./bin/start` waits for MySQL, applies sorted SQL migrations under a database lock (`GET_LOCK`), and confirms `/health.php` reports `{"ready":true}`.
- MySQL data persists in the named `mysql` volume. Keep `.env` private; deleting the volume erases saved practice accounts.
- Rebuilding the `web` container clears active PHP sessions — sign back in to reopen a saved practice account.
- If the site does not load, confirm Docker Desktop is running and inspect `docker compose ps`. Never post credentials, private data, or unredacted logs in GitHub issues.

</details>

---

## Verification &amp; CI

With the containers running, lint all PHP files, apply migrations, and execute the domain rule suite:

```sh
docker compose exec -T web sh bin/check
```

For the label-parser, browser/accessibility, and offline ZIP checks, install [Node.js LTS](https://nodejs.org/) and run:

```sh
npm ci --ignore-scripts
npx playwright install chromium
npm test
node tests/offline.cjs
```

- [`checks.yml`](.github/workflows/checks.yml) runs on pull requests and pushes to `main`: container build, MySQL startup, `bin/check` (PHP lint + migrations + 61 domain assertions), `tests/label.mjs`, `tests/browser.cjs` (`axe-core` WCAG 2.1 AA across 320–1360 px viewports), and `tests/offline.cjs`.
- [`pages.yml`](.github/workflows/pages.yml) automatically rebuilds the PHP 8.4.29 WASM demo via [`browser/build.py`](browser/build.py), verifies `testengine.mjs`, `domaincheck.mjs`, `testreader.mjs`, `testdom.mjs`, and `tests/offline.cjs`, uploads `Dosemark.zip`, and publishes `browser/dist` to `gh-pages`.

---

## Project Structure

```text
.
├── app/                   # Core PHP backend modules (database, demo, domain, http, ui)
├── bin/                   # Setup, start, check, and locked SQL migration CLI
├── browser/               # Portable PHP 8.4.29 WASM + SQLite builder for GitHub Pages
├── database/              # Ordered SQL migrations (001–003)
├── docs/                  # SRS (v2.1), classroom scenarios, WT walkthrough, screenshots, licenses
├── public/                # Web root (router.php, index.php, health.php, updates.php, PWA files)
│   └── assets/            # CSS, ES modules, fonts, PWA icons, OCR WASM, PDF kit
├── tests/                 # domain.php, label.mjs, Playwright/axe browser.cjs, offline.cjs
├── views/                 # Server-rendered PHP templates (13 screens & dialogs)
├── .github/workflows/     # checks.yml (CI) and pages.yml (GitHub Pages auto-deploy)
├── Dockerfile             # PHP 8.4 CLI image running as non-root www-data
└── compose.yaml           # PHP 8.4 (4 workers) + MySQL 8.4 stack
```

---

## Maintainers

Defined in [`.github/CODEOWNERS`](.github/CODEOWNERS):

| Maintainer | GitHub |
| --- | --- |
| Jeet Chaudhari | [@chaudharijeet](https://github.com/chaudharijeet) |
| Kartik Pathak | [@kartikpathak100](https://github.com/kartikpathak100) |

---

## Boundaries &amp; Credits

Use Dosemark locally, in an owner-only classroom preview, or via the fictional browser demo. The portable edition uses a [pinned pre-release WordPress Playground PHP-WASM build](browser/README.md) with SQLite in IndexedDB.

- See [safeguards and limitations](docs/how-it-works.md#safeguards-and-limitations) and [SRS Section 8](docs/SRS.md#8-real-world-relevance-gap-analysis--issue-resolution-roadmap) for what a real health service would additionally require.
- See [asset credits and licenses](docs/licenses/README.md) for fonts, icons, and Tesseract.js licensing.
