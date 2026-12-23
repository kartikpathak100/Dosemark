# How Dosemark works

Start with one action. A customer has three capsules from a cut strip. They save **Novacil 500 mg**, batch **NV-3012**, quantity **3**. A different packet of Novacil is already in the cupboard. How does the website tell them apart?

## Follow one click through the code

1. **The browser collects the details.** The Add medicine form in [views/dialogs.php](../views/dialogs.php) includes a medicine, batch, quantity, date and chosen mark. JavaScript can suggest text from a photo. The customer reviews the suggestion.
2. **The browser sends a POST.** A POST puts the form data in the request body. [public/index.php](../public/index.php) starts the session and routes the submission to `handlePost` in [app/http.php](../app/http.php). The session associates this browser with its practice workspace.
3. **PHP checks the request.** The server checks the form token, selected role, field types and lengths, dates, product and available mark. It takes a lock on this workspace while updating records. A second copy of the same form submission uses the same request key.
4. **MySQL stores a purchase.** `recordPacket` in [app/domain.php](../app/domain.php) inserts a new row for the three capsules. A different purchase keeps its own quantity, date, batch and mark. A unique constraint prevents two packets in one workspace from using the same mark.
5. **PHP checks the notices.** `reconcile` pairs purchases and notices for the same workspace and product. `matchKind` compares the batch text. Here `NV-3012` differs from the published notice for `NV-2841`. The first packet retains its warning. The second packet gets no warning from this notice.
6. **The browser loads the result.** The server responds with a 303 redirect to the saved packet. A GET reads the current data and renders HTML from [views/packet.php](../views/packet.php). Refreshing this GET does not repeat the original write.

The same matching function runs in the other direction when the reviewer publishes a new notice. That is why a short course can finish before the notice and still appear in the alert history.

## What each technology does

| Part | Purpose | Where to look |
| --- | --- | --- |
| PHP | Handles forms, validates input, decides matches and renders pages | [app/http.php](../app/http.php), [app/domain.php](../app/domain.php), [public/router.php](../public/router.php) |
| MySQL | Persists records, enforces relationships and commits operations together | [Initial tables](../database/001_initial.sql), [pharmacy consent](../database/002_pharmacy_consent.sql), [hardening indexes](../database/003_hardening_indexes.sql) |
| HTML and CSS | Provide page structure, forms, Easy Reading mode, gentle animations and marks | [views](../views), [style.css](../public/assets/style.css), [app/ui.php](../app/ui.php) |
| JavaScript & PWA | Opens dialogs, filters cards, compares codes, polls updates, and registers the offline shell | [app.js](../public/assets/app.js), [sw.js](../public/sw.js), [manifest.webmanifest](../public/manifest.webmanifest), [offline.html](../public/offline.html) |
| Local OCR | Optical character recognition reads candidate text from a cropped photo | [label.js](../public/assets/label.js) and the bundled English reader |
| Docker Compose | Starts a multi-worker PHP web server and MySQL with compatible settings | [compose.yaml](../compose.yaml) |
| Git and GitHub | Record changes, keep the feature branch separate and allow review in a pull request | [checks.yml](../.github/workflows/checks.yml) runs the automated pipeline |

## Link to the WT notes

Page numbers use the PDF viewer’s count including the advisory page. The course PDF itself stays outside the repository.

| Chapter | Starts on PDF page | Where to demonstrate it |
| --- | --- | --- |
| 1. PHP introduction and basic syntax | 2 | Variables, conditional branches and loops in [views/home.php](../views/home.php). Show the difference when there is no current recall. |
| 2. Arrays and user-defined functions | 30 | `groupPackets` groups purchases by product. `availableMarks` builds a list of unused drawings. `matchKind` returns the match type. |
| 3. Built-in functions | 38 | `trim` and `preg_match` check batch text. `array_filter` selects current purchases. `date` formats dates. `htmlspecialchars` escapes text before display. |
| 4. Sessions, cookies and form submission | 63 | `startSession` sets the session cookie. Open a packet by GET, then update its status by POST. The cookie carries a session identifier. |
| 5. Database operations using PHP | 76 | [app/database.php](../app/database.php) connects PHP to MySQL. Show SELECT for purchase history, INSERT for new packets, UPDATE for read status and DELETE for disconnecting a pharmacy. |

The notes use MySQLi examples. This project uses PHP’s PDO driver with prepared statements for the same database operations. Transactions, workspace isolation, OCR, browser polling, Docker and automated tests extend the core syllabus.

## Read the database diagram

`workspace_id` keeps each visitor's fictional scenario separate. A product includes the name and strength, dosage form and manufacturer. One purchase represents one physical packet or cut strip.

```mermaid
flowchart LR
    W[Practice workspace] --> M[Products]
    W --> L[Pharmacy connections]
    M --> P[Purchases]
    M --> R[Receipts]
    M --> N[Notices]
    L --> S[Automatic confirmations]
    R --> S
    S --> P
    R -->|Customer claims receipt| P
    P --> A[Alert history]
    N --> A
```

The arrows show data flow. A disconnected pharmacy loses its active code. Already recorded purchases and confirmations remain in the workspace.

## Rules worth explaining in a viva

| Situation | Result |
| --- | --- |
| Different product, strength, form or maker | A batch number alone cannot trigger a match across product records. |
| Same product, exact batch | Recall match. Letter case, leading zeros and punctuation matter. |
| Same product, specific notice, unknown purchase batch | Possible match. The customer can enter a readable batch later. |
| Same product, explicitly all batches | Recall match even if the purchase lacks a batch. |
| Specific batch differs | No match to that notice. A prior possible match generates a correction. |
| A reviewer withdraws a notice | Affected records get a withdrawal update. Other active notices still apply. |
| The user marks a message read | Only its unread state changes. The warning still applies. |
| A packet is finished, returned or disposed | Its history remains eligible for later notices. |

The first 16 packet identifiers are pen drawings. Further identifiers use short codes like `M1` so a long history does not silently reuse a mark. The symbol is a memory aid within one workspace. It cannot authenticate a drug, recover a destroyed label or distinguish loose pills that someone has mixed.

## What the pipeline does

A pipeline is a sequence of checks GitHub runs automatically. For this project, it builds the app, starts a fresh database, applies migrations, checks PHP syntax, runs the database tests, runs the browser and photo-reader checks, then stops its test services. [The workflow file](../.github/workflows/checks.yml) shows each step. A failing test gives the reviewer a reason to investigate before merging.

To study one rule, open [tests/domain.php](../tests/domain.php), find “Leading zeros matter” and trace it back to `matchKind`. Then find the browser scenario for `VL-9253` in [tests/browser.cjs](../tests/browser.cjs). The first checks one rule. The second checks what the customer actually sees.

## Safeguards and limitations

- **Data entry.** Use fictional inputs only. The browser checks the format for convenience, and PHP validates requests again. The demo accepts a restricted batch format. A typo or a duplicated catalog entry can still cause a missed match. Identifying medicines in practice would require verified product identifiers and human review of uncertain records.
- **Photos.** The browser loads the OCR worker and English model from this website. No photo is posted to PHP. Recognised text is untrusted, multiple detected labels require a closer crop, and a user must review suggestions. Printed photos, especially foil, can be misread. A scanner can miss extra labels.
- **Account security.** Server-side sessions, a fresh session ID on login, password hashing, basic login throttling, CSRF form tokens, escaped output, prepared statements and security headers provide safeguards. Use `SECURE_COOKIES=1` behind HTTPS. The development server uses local session files and has no password recovery. Anyone in a practice workspace can play all roles.
- **Consistency.** Checkout and notice writes use a database transaction and a per-workspace lock. A failure rolls back the operation. One-use receipt codes stay out of URLs. An invoice retry cannot create another purchase. Pharmacy codes are limited to a demo shop and workspace. Treat them as private.
- **Alert delivery.** The inbox persists in MySQL. The visible customer page checks [updates.php](../public/updates.php) every 15 seconds for new event IDs and counts. The website can show a banner without destroying an unfinished form. The server does not send SMS, WhatsApp, email or phone push notifications. Preview choices are captured at the time of the event.
- **Real deployment.** A real service would need authenticated pharmacies, independent reviewers, validated regulatory sources, a correction and appeal process, contact verification, channel consent, delivery receipts and retry handling. It would also need a privacy and legal review, appropriate data minimisation and retention, access logs, backup restoration tests, abuse controls, monitoring, security review and a hardened HTTPS deployment. The demo opportunistically removes up to five anonymous guest workspaces inactive for 30 days whenever a new workspace starts, rather than running a dedicated external cleanup scheduler. Keep it private and synthetic.

A missing alert can mean that a notice is missing, the saved details are inaccurate or the batch has yet to be tested. Dosemark cannot certify safety or tell someone whether to start, change or stop a medicine.
