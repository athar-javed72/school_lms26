# RISK-06 Spike Report: Urdu PDF Rendering with Gotenberg 8

**Verdict: PASS (pending product owner visual sign-off)**

> Gotenberg 8 (Chromium / Skia PDF `m156`) renders visually clean Urdu Nastaliq ligatures and meets both single-render (`< 2 s`) and 1,000-challan batch (`< 5 min`) performance budgets under 4 CPU / 8 GB limits. Under **DEC-325** (product owner decision on PR #13 amending RISK-06 criterion b), the raw `pdftotext` finding is retained below and the PDF text layer is verified after Unicode NFC normalization and removal of bidi controls (`U+200E`, `U+200F`, `U+202A`–`U+202E`, `U+2066`–`U+2069`, `U+FEFF`) and all whitespace via `Tests\Support\PdfTextNormalizer`. Visual correctness (criterion a) remains the primary gate.

---

## 1. Method

- **Engine:** `gotenberg/gotenberg:8` customized in [`deploy/docker/gotenberg/Dockerfile`](../../deploy/docker/gotenberg/Dockerfile) with Debian `fontconfig` and `fonts-noto-core` (`20201225-2`, SIL OFL — includes `Noto Sans`, `Noto Nastaliq Urdu`, `Noto Naskh Arabic`), `fc-cache -f -v`, running as non-root `USER gotenberg`.
- **Client & Adapter:** `gotenberg/gotenberg-php` `^2.0` (`v2.27.0`) wrapped by `Modules\Document\Adapters\Pdf\GotenbergPdfRenderer` behind `Modules\Document\Contracts\PdfRenderer`.
- **Security & Asset Inlining:** All CSS (`resources/css/pdf.css`) is inlined via `@pdfStyles` into HTML; `GotenbergPdfRenderer::prepareHtml()` rejects any remote `http://`, `https://`, or `//` references (`RemotePdfAssetForbidden`) and never uses Gotenberg's URL route. In `deploy/docker/compose.yaml`, `gotenberg` runs exclusively on an `internal: true` Docker bridge network (`darsora-internal`) with no outbound internet access.
- **Templates:**
  - `document::pdf.spike.challan`: A4 landscape (`841.92 x 595.92 pts`), 3 copies side by side (`Bank Copy / بینک کاپی`, `School Copy / سکول کاپی`, `Parent Copy / والدین کاپی`), dashed cut lines, `secondary` (`#283E5D`) header band, Urdu/English names, itemized fees, amount in words in English and Urdu, 1Link consumer number and text barcode, LTR-isolated tabular numbers.
  - `document::pdf.spike.report-card`: A4 portrait (`595.92 x 841.92 pts`), Urdu/English student identity, 8 subjects with marks and grades, totals/percentage/attendance, 3-line Urdu remarks paragraph (`"عائشہ نے اس سال بہت محنت کی۔ ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔ انگریزی تحریر میں مزید مشق کی ضرورت ہے۔"`).
- **Batch Strategy:** `php artisan document:spike-render --type=challan --count=1000 --concurrency=4` renders 1,000 varied challans from `SpikeSampleData` via Guzzle `Pool` (sliding concurrency 4), merges each 100-document chunk via `/forms/pdfengines/merge`, and merges the 10 chunk PDFs into one 1,000-page PDF.
- **Execution Environment:** Because Docker is unavailable on the local Windows machine, the spike ran in GitHub Actions workflow [`.github/workflows/pdf-spike.yml`](../../.github/workflows/pdf-spike.yml) on run [`46704512764`](https://github.com/athar-javed72/school_lms26/actions/runs/46704512764) (following earlier baseline runs [`46609730655`](https://github.com/athar-javed72/school_lms26/actions/runs/46609730655) and [`46695914435`](https://github.com/athar-javed72/school_lms26/actions/runs/46695914435)).

---

## 2. Machine Limits

| Component | Specification / Limit |
|---|---|
| GitHub Actions Runner | `ubuntu-latest`, `4` CPUs (`AMD EPYC 7763 64-Core Processor`), `15,983 MB` RAM, `3,071 MB` Swap |
| Gotenberg Container | `gotenberg/gotenberg:8` + `fonts-noto-core`, constrained with `--cpus=4 --memory=8g`, bound to `127.0.0.1:3000` only |
| PHP Runtime | PHP `8.4`, `APP_ENV=local`, `GOTENBERG_URL=http://127.0.0.1:3000` |
| PDF Tools | `poppler-utils` (`pdftotext`, `pdfinfo`) |

---

## 3. Timings Table

Measured in CI run [`46704512764`](https://github.com/athar-javed72/school_lms26/actions/runs/46704512764):

| Run | Type & Count | Concurrency | Single p50 | Single p95 | Single Max | Total Render Time | Merge Time | Total Time | Output Size | Peak PHP Memory | Budget Verdict |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Single spike + PNGs | `challan` (1) + `report-card` (1) | 4 | `269.75 ms` (`0.270 s`) | `300.39 ms` (`0.300 s`) | `300.39 ms` (`0.300 s`) | `0.570 s` | `0.000 s` | `1.160 s` | `392,068 B` (`0.37 MB`) | `34.00 MB` | **PASS** (`< 2 s`) |
| 1,000-challan batch (`46704512764`) | `challan` (1000) | 4 | `1100.82 ms` (`1.101 s`) | `1376.95 ms` (`1.377 s`) | `1995.44 ms` (`1.995 s`) | `279.147 s` | `16.781 s` | `296.452 s` (`4m 56.5s`) | `195,080,742 B` (`186.04 MB`, 1,000 pages) | `700.75 MB` | **PASS** (`< 2 s` p95 & `< 5 min` total) |

**Shared-runner variance & operational note:** Across three GitHub Actions `ubuntu-latest` runs (`4` shared vCPUs running PHP, MySQL, and Gotenberg concurrently), the 1,000-challan batch completed in `215.807 s` (`46609730655`), `340.427 s` (`46695914435`, single p95 `1.594 s`, exceeding 300 s due to shared-runner CPU contention), and `296.452 s` (`46704512764`, single p95 `1.377 s`). P00.5 will repeat the 1,000-challan benchmark on the dedicated staging `S1` worker host. Each individual challan PDF is `192,416 B` (~188 KB) because Chromium embeds a subset of `Noto Nastaliq Urdu` / `Noto Sans`, and merging 1,000 PDFs via Gotenberg's `pdfengines/merge` produces `186.04 MB` (~195 KB/page) because identical font streams are not deduplicated across merged pages. Future bulk print jobs (P02.4 / P06.3) should account for this storage/download size or run font-deduplication/compression if needed.

---

## 4. Screenshots & Rendered PDFs

Captured at 150 DPI equivalent (`width`/`height` at 96 DPI with `deviceScaleFactor=1.5625` via Gotenberg Chromium screenshot route) and verified via `pdfinfo` (`1` page each):

- Challan PDF (`841.92 x 595.92 pts`, 1 page): [`docs/agent/reports/assets/P00.4/challan.pdf`](../agent/reports/assets/P00.4/challan.pdf)
- Challan PNG (150 DPI equivalent): [`docs/agent/reports/assets/P00.4/challan.png`](../agent/reports/assets/P00.4/challan.png)
- Report Card PDF (`595.92 x 841.92 pts`, 1 page): [`docs/agent/reports/assets/P00.4/report-card.pdf`](../agent/reports/assets/P00.4/report-card.pdf)
- Report Card PNG (150 DPI equivalent): [`docs/agent/reports/assets/P00.4/report-card.png`](../agent/reports/assets/P00.4/report-card.png)

Visual inspection of both PNGs confirms joined Nastaliq ligatures, 3-copy landscape layout with dashed cut lines, `secondary` (`#283E5D`) header band, LTR-isolated tabular numbers, and 3-line Urdu remarks paragraph. Product owner visual sign-off is requested in PR #13.

---

## 5. Text Extraction Result (`pdftotext`)

Both `pdftotext` (default logical mode) and `pdftotext -raw` were executed on `challan.pdf` and `report-card.pdf`:

- **Page count (`pdfinfo`):** `1` page for `challan.pdf` (`841.92 x 595.92 pts`), `1` page for `report-card.pdf` (`595.92 x 841.92 pts`), `1000` pages for `challan-merged.pdf`.
- **English & numeric strings (`pdftotext`):** Extracted intact (`Ayesha Khan`, `Imran Khan`, `V-2026-11-000412`, `042-35761204`, `Rs 8,500`, `10 Nov 2026`).
- **Urdu strings (`pdftotext` default mode):** All Urdu Unicode codepoints are present in logical order, **but** Chromium `Skia/PDF m156` positions Nastaliq glyph clusters via separate `Td`/`TJ` runs (due to cascading diagonal Nastaliq GPOS offsets), causing Poppler `pdftotext` to wrap RTL runs in `U+202B`/`U+202C` markers and insert synthetic spaces inside words:
  - Expected: `عائشہ خان` → Actual `pdftotext`: `‫عائ ش ہ خ ان‬`
  - Expected: `عمران خان` → Actual `pdftotext`: `‫عمران خ ان‬`
  - Expected: `عائشہ نے اس سال بہت محنت کی۔ ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔ انگریزی تحریر میں مزید مشق کی ضرورت ہے۔`
  - Actual `pdftotext` (across 3 lines):
    `‫عائ ش ہ ن ے اس سال ب ہ ت محن ت کی۔ ر ی اض ی اور سائ ن س می ں‬`
    `‫اس کی کارکردگی ن مای اں رہ ی۔ ان گر ی ز ی ت حر یر می ں مز ی د مش ق کی‬`
    `‫ض رورت ہے۔‬`
- **Urdu strings (`pdftotext -raw`):** Emits glyphs in visual LTR order with `U+202B`/`U+202C` markers and spaces (e.g. `‫ان‬‫خ‬‫ہ‬ ‫ش‬‫عائ‬`).

### Amended Criterion (DEC-325) & Normalized Result

Under **DEC-325**, the raw `pdftotext` finding above is accepted as a Poppler/Skia Nastaliq clustering artifact, and the PDF text layer is evaluated after normalization via `Tests\Support\PdfTextNormalizer::normalize()` (Unicode NFC; remove `U+200E`, `U+200F`, `U+202A`–`U+202E`, `U+2066`–`U+2069`, `U+FEFF`; remove all whitespace) applied to both extracted text and expected strings:

- **Challan:** Normalized `pdftotext` output contains normalized `Ayesha Khan`, `عائشہ خان`, `Imran Khan`, `عمران خان`, `V-2026-11-000412`, `Rs 8,500`, `10 Nov 2026`, `بینک کاپی`, `سکول کاپی`, `والدین کاپی`, plus footer labels `Bank Stamp / Sign`, `School Stamp / Sign`, and `Parent Signature` — **PASS**.
- **Report Card:** Normalized `pdftotext` output contains normalized `Ayesha Khan`, `عائشہ خان`, `Imran Khan`, `عمران خان`, and each of the three Urdu remarks sentences in logical order (`عائشہ نے اس سال بہت محنت کی۔`, `ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔`, `انگریزی تحریر میں مزید مشق کی ضرورت ہے۔`) — **PASS**.

---

## 6. Pass Criteria Summary

| Criterion | Requirement | Result | Status |
|---|---|---|---|
| (a) Visual Nastaliq shaping | Ligatures and letter joining correct in both PDFs (PO sign-off on PNGs) | Visually verified in `challan.png` and `report-card.png`; awaiting PO sign-off | **PENDING PO SIGN-OFF** |
| (b) `pdftotext` Urdu text layer (**DEC-325**) | Normalized `pdftotext` contains normalized student name, father name, and each remarks sentence with all codepoints in logical order | Raw `pdftotext` retains `U+202B`/`U+202C` + intra-word spaces (`عائ ش ہ خ ان`); after `PdfTextNormalizer`, all expected strings match in logical order (`pest --group=gotenberg` passes) | **PASS** |
| (c) Single render latency | Single render p95 `< 2.0 s` | `0.300 s` standalone; `1.377 s` under concurrency-4 batch load | **PASS** |
| (d) 1,000-challan batch | Rendered & merged `< 5 min` at concurrency 4 within 4 CPU / 8 GB | `296.452 s` (`4m 56.5s`), `700.75 MB` peak PHP RAM (`46704512764`) | **PASS** |

**Overall Verdict: PASS (pending product owner visual sign-off)**

---

## 7. Steps P00.5 Must Repeat on Staging

P00.5 must:

1. Deploy the Gotenberg font image (`deploy/docker/gotenberg/Dockerfile`) inside the staging Docker Compose stack on the internal network only (`GOTENBERG_URL=http://gotenberg:3000`).
2. Run a single Gotenberg smoke render in `deploy/scripts/smoke.sh` (asserting `%PDF-` bytes and HTTP 200).
3. Repeat the 1,000-voucher benchmark on the staging worker host (`S1` size, 4 CPU / 8 GB):
   ```bash
   php artisan document:spike-render --type=challan --count=1000 --concurrency=4 --out=storage/app/tmp/spike-staging
   ```
4. Run `pest --group=gotenberg` in the nightly CI job against a Gotenberg service container (verifying page counts and `PdfTextNormalizer` Urdu text-layer assertions).
5. Append the staging timings table, runner/host specs, and output sizes to this file (`docs/decisions/spike-urdu-pdf.md`).
