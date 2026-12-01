# RISK-06 Spike Report: Urdu PDF Rendering with Gotenberg 8

**Verdict: FAIL**

> Gotenberg 8 (Chromium / Skia PDF `m156`) renders visually clean Urdu Nastaliq ligatures and meets both single-render (`< 2 s`) and 1,000-challan batch (`< 5 min`) performance budgets under 4 CPU / 8 GB limits. However, criterion **(b)** fails because Poppler `pdftotext` inserts Unicode directional markers (`U+202B` / `U+202C`) and synthetic ASCII spaces inside Nastaliq words (for example `عائ ش ہ خ ان` instead of `عائشہ خان`), so `pdftotext` does not contain the exact unspaced Urdu strings without post-processing. Per P00.4 spike rules and D13 13.5, D03 3.14 is not modified by the agent and this failure is escalated to the product owner before PH-01 starts.

---

## 1. Method

- **Engine:** `gotenberg/gotenberg:8` customized in [`deploy/docker/gotenberg/Dockerfile`](../../deploy/docker/gotenberg/Dockerfile) with Debian `fontconfig` and `fonts-noto-core` (`20201225-2`, SIL OFL — includes `Noto Sans`, `Noto Nastaliq Urdu`, `Noto Naskh Arabic`), `fc-cache -f -v`, running as non-root `USER gotenberg`.
- **Client & Adapter:** `gotenberg/gotenberg-php` `^2.0` (`v2.27.0`) wrapped by `Modules\Document\Adapters\Pdf\GotenbergPdfRenderer` behind `Modules\Document\Contracts\PdfRenderer`.
- **Security & Asset Inlining:** All CSS (`resources/css/pdf.css`) is inlined via `@pdfStyles` into HTML; `GotenbergPdfRenderer::prepareHtml()` rejects any remote `http://`, `https://`, or `//` references (`RemotePdfAssetForbidden`) and never uses Gotenberg's URL route. In `deploy/docker/compose.yaml`, `gotenberg` runs exclusively on an `internal: true` Docker bridge network (`darsora-internal`) with no outbound internet access.
- **Templates:**
  - `document::pdf.spike.challan`: A4 landscape (`841.92 x 595.92 pts`), 3 copies side by side (`Bank Copy / بینک کاپی`, `School Copy / سکول کاپی`, `Parent Copy / والدین کاپی`), dashed cut lines, `secondary` (`#283E5D`) header band, Urdu/English names, itemized fees, amount in words in English and Urdu, 1Link consumer number and text barcode, LTR-isolated tabular numbers.
  - `document::pdf.spike.report-card`: A4 portrait (`595.92 x 841.92 pts`), Urdu/English student identity, 8 subjects with marks and grades, totals/percentage/attendance, 3-line Urdu remarks paragraph (`"عائشہ نے اس سال بہت محنت کی۔ ریاضی اور سائنس میں اس کی کارکردگی نمایاں رہی۔ انگریزی تحریر میں مزید مشق کی ضرورت ہے۔"`).
- **Batch Strategy:** `php artisan document:spike-render --type=challan --count=1000 --concurrency=4` renders 1,000 varied challans from `SpikeSampleData` via Guzzle `Pool` (sliding concurrency 4), merges each 100-document chunk via `/forms/pdfengines/merge`, and merges the 10 chunk PDFs into one 1,000-page PDF.
- **Execution Environment:** Because Docker is unavailable on the local Windows machine, the spike ran in GitHub Actions workflow [`.github/workflows/pdf-spike.yml`](../../.github/workflows/pdf-spike.yml) on run [`46609730655`](https://github.com/athar-javed72/school_lms26/actions/runs/46609730655).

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

Measured in CI run [`46609730655`](https://github.com/athar-javed72/school_lms26/actions/runs/46609730655):

| Run | Type & Count | Concurrency | Single p50 | Single p95 | Single Max | Total Render Time | Merge Time | Total Time | Output Size | Peak PHP Memory | Budget Verdict |
|---|---|---|---|---|---|---|---|---|---|---|---|
| Single spike + PNGs | `challan` (1) + `report-card` (1) | 4 | `224.92 ms` (`0.225 s`) | `240.94 ms` (`0.241 s`) | `240.94 ms` (`0.241 s`) | `0.466 s` | `0.000 s` | `0.971 s` | `391,970 B` (`0.37 MB`) | `34.00 MB` | **PASS** (`< 2 s`) |
| 1,000-challan batch | `challan` (1000) | 4 | `814.51 ms` (`0.815 s`) | `1032.68 ms` (`1.033 s`) | `1526.13 ms` (`1.526 s`) | `206.615 s` | `8.730 s` | `215.807 s` (`3m 35.8s`) | `195,017,725 B` (`185.98 MB`, 1,000 pages) | `764.60 MB` | **PASS** (`< 2 s` p95 & `< 5 min` total) |

**Operational observation (size):** Each individual challan PDF is `192,352 B` (~188 KB) because Chromium embeds a subset of `Noto Nastaliq Urdu` / `Noto Sans`, and merging 1,000 PDFs via Gotenberg's `pdfengines/merge` produces `185.98 MB` (~195 KB/page) because identical font streams are not deduplicated across merged pages. Future bulk print jobs (P02.4 / P06.3) should account for this storage/download size or run font-deduplication/compression if needed.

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

Because `SpikeRenderingTest` strictly asserts unspaced exact Urdu strings in `pdftotext` output (`toContain('عائشہ خان')`, etc.) without relaxing/stripping spaces, `pest --group=gotenberg` **failed**.

---

## 6. Pass Criteria Summary

| Criterion | Requirement | Result | Status |
|---|---|---|---|
| (a) Visual Nastaliq shaping | Ligatures and letter joining correct in both PDFs (PO sign-off on PNGs) | Visually verified in `challan.png` and `report-card.png`; awaiting PO sign-off | **PENDING PO SIGN-OFF** |
| (b) `pdftotext` exact Urdu text layer | `pdftotext` contains exact Urdu student name, father name, and remarks sentences | All Urdu codepoints present in logical order, but `pdftotext` injects `U+202B`/`U+202C` and intra-word spaces (`عائ ش ہ خ ان`) | **FAIL** |
| (c) Single render latency | Single render p95 `< 2.0 s` | `0.241 s` standalone; `1.033 s` under concurrency-4 batch load | **PASS** |
| (d) 1,000-challan batch | Rendered & merged `< 5 min` at concurrency 4 within 4 CPU / 8 GB | `215.807 s` (`3m 35.8s`), `764.60 MB` peak PHP RAM | **PASS** |

**Overall Verdict: FAIL** (on criterion **(b)** `pdftotext` exact unspaced string matching with Noto Nastaliq Urdu in Chromium/Skia PDF).

---

## 7. Steps P00.5 Must Repeat on Staging

Once the product owner decides how to resolve criterion **(b)** (for example: whether D03/P00.4 accepts PDF text-layer verification after collapsing synthetic Poppler inter-cluster spaces + bidi marks on Nastaliq, or switches PDF Urdu typography to `Noto Naskh Arabic` / another renderer), P00.5 must:

1. Deploy the Gotenberg font image (`deploy/docker/gotenberg/Dockerfile`) inside the staging Docker Compose stack on the internal network only (`GOTENBERG_URL=http://gotenberg:3000`).
2. Run a single Gotenberg smoke render in `deploy/scripts/smoke.sh` (asserting `%PDF-` bytes and HTTP 200).
3. Repeat the 1,000-voucher benchmark on the staging worker host (`S1` size, 4 CPU / 8 GB):
   ```bash
   php artisan document:spike-render --type=challan --count=1000 --concurrency=4 --out=storage/app/tmp/spike-staging
   ```
4. Run `pdftotext` and `pdfinfo` on the single challan and report card outputs in staging and verify the nightly `pest --group=gotenberg` job passes against the staging/CI Gotenberg container.
5. Append the staging timings table, runner/host specs, and output sizes to this file (`docs/decisions/spike-urdu-pdf.md`).
