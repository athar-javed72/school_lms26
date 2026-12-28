<?php

declare(strict_types=1);

namespace Modules\Document\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\View;
use Modules\Document\Adapters\Pdf\GotenbergPdfRenderer;
use Modules\Document\Contracts\PdfRenderer;
use Modules\Document\Data\PdfOptions;
use Modules\Document\Data\SpikeSampleData;

final class SpikeRenderCommand extends Command
{
    protected $signature = 'document:spike-render
        {--type=both : Document type to render (challan, report-card, both)}
        {--count=1 : Number of documents to render per selected type}
        {--concurrency=4 : Concurrent render requests}
        {--out=storage/app/tmp/spike : Output directory}
        {--screenshots : Capture 150 DPI PNG screenshots via Gotenberg when count is 1}';

    protected $description = 'Render Urdu PDF spike fixtures via Gotenberg and report latency/merge timings (local/staging only).';

    public function handle(PdfRenderer $renderer): int
    {
        if (! app()->environment(['local', 'staging', 'testing'])) {
            $this->error('The document:spike-render command is allowed only in local and staging environments.');

            return self::FAILURE;
        }

        $type = strtolower((string) $this->option('type'));
        if (! in_array($type, ['challan', 'report-card', 'both'], true)) {
            $this->error("Invalid --type [{$type}]. Allowed values: challan, report-card, both.");

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));
        $concurrency = max(1, (int) $this->option('concurrency'));
        $outOption = (string) $this->option('out');
        $captureScreenshots = (bool) $this->option('screenshots');

        $outDir = $this->resolveOutputDirectory($outOption);
        if (! is_dir($outDir) && ! mkdir($outDir, 0755, true) && ! is_dir($outDir)) {
            $this->error("Failed to create output directory [{$outDir}].");

            return self::FAILURE;
        }

        $types = $type === 'both' ? ['challan', 'report-card'] : [$type];

        $overallStart = hrtime(true);
        /** @var list<float> $latenciesMs */
        $latenciesMs = [];
        $totalRenderNs = 0;
        $totalMergeNs = 0;
        $totalOutputBytes = 0;
        /** @var list<string> $outputFiles */
        $outputFiles = [];

        foreach ($types as $currentType) {
            $options = $currentType === 'challan'
                ? PdfOptions::a4Landscape()
                : PdfOptions::a4();

            if ($count === 1) {
                $html = $this->renderViewHtml($currentType, 0);
                $renderStart = hrtime(true);
                $pdf = $renderer->render($html, $options);
                $elapsedNs = hrtime(true) - $renderStart;

                $totalRenderNs += $elapsedNs;
                $latenciesMs[] = $elapsedNs / 1_000_000.0;

                $pdfPath = $outDir.DIRECTORY_SEPARATOR."{$currentType}.pdf";
                file_put_contents($pdfPath, $pdf);
                $totalOutputBytes += strlen($pdf);
                $outputFiles[] = $pdfPath;

                if ($captureScreenshots && $renderer instanceof GotenbergPdfRenderer) {
                    $png = $renderer->screenshot($html, $options, 150);
                    $pngPath = $outDir.DIRECTORY_SEPARATOR."{$currentType}.png";
                    file_put_contents($pngPath, $png);
                    $outputFiles[] = $pngPath;
                }

                continue;
            }

            $chunkSize = 100;
            $chunksDir = $outDir.DIRECTORY_SEPARATOR."{$currentType}-chunks";
            if (! is_dir($chunksDir) && ! mkdir($chunksDir, 0755, true) && ! is_dir($chunksDir)) {
                $this->error("Failed to create chunk directory [{$chunksDir}].");

                return self::FAILURE;
            }

            /** @var list<string> $chunkFiles */
            $chunkFiles = [];
            $chunkIndex = 0;

            for ($offset = 0; $offset < $count; $offset += $chunkSize) {
                $batchCount = min($chunkSize, $count - $offset);
                /** @var list<array{html: string, options: PdfOptions}> $items */
                $items = [];

                for ($i = 0; $i < $batchCount; $i++) {
                    $items[] = [
                        'html' => $this->renderViewHtml($currentType, $offset + $i),
                        'options' => $options,
                    ];
                }

                $renderBatchStart = hrtime(true);
                $renderedBatch = $this->renderBatch($renderer, $items, $concurrency);
                $totalRenderNs += hrtime(true) - $renderBatchStart;

                /** @var list<string> $chunkPdfs */
                $chunkPdfs = [];
                foreach ($renderedBatch as $result) {
                    $latenciesMs[] = $result['duration_ms'];
                    $chunkPdfs[] = $result['pdf'];
                }

                $mergeChunkStart = hrtime(true);
                $mergedChunk = $renderer->merge($chunkPdfs);
                $totalMergeNs += hrtime(true) - $mergeChunkStart;

                $chunkIndex++;
                $chunkPath = $chunksDir.DIRECTORY_SEPARATOR.sprintf('chunk_%04d.pdf', $chunkIndex);
                file_put_contents($chunkPath, $mergedChunk);
                $chunkFiles[] = $chunkPath;

                unset($items, $renderedBatch, $chunkPdfs, $mergedChunk);
            }

            $finalPath = $outDir.DIRECTORY_SEPARATOR."{$currentType}-merged.pdf";

            if (count($chunkFiles) === 1) {
                rename($chunkFiles[0], $finalPath);
            } else {
                /** @var list<string> $chunkPayloads */
                $chunkPayloads = [];
                foreach ($chunkFiles as $chunkPath) {
                    $bytes = file_get_contents($chunkPath);
                    if ($bytes !== false) {
                        $chunkPayloads[] = $bytes;
                    }
                }

                $finalMergeStart = hrtime(true);
                $finalPdf = $renderer->merge($chunkPayloads);
                $totalMergeNs += hrtime(true) - $finalMergeStart;

                file_put_contents($finalPath, $finalPdf);
                unset($chunkPayloads, $finalPdf);

                foreach ($chunkFiles as $chunkPath) {
                    if (is_file($chunkPath)) {
                        unlink($chunkPath);
                    }
                }
            }

            if (is_dir($chunksDir)) {
                @rmdir($chunksDir);
            }

            $size = filesize($finalPath);
            $totalOutputBytes += $size !== false ? $size : 0;
            $outputFiles[] = $finalPath;
        }

        $totalTimeNs = hrtime(true) - $overallStart;

        $p50Ms = $this->percentile($latenciesMs, 0.50);
        $p95Ms = $this->percentile($latenciesMs, 0.95);
        $maxMs = $latenciesMs !== [] ? max($latenciesMs) : 0.0;
        $renderSeconds = $totalRenderNs / 1_000_000_000.0;
        $mergeSeconds = $totalMergeNs / 1_000_000_000.0;
        $totalSeconds = $totalTimeNs / 1_000_000_000.0;
        $peakMemoryMb = memory_get_peak_usage(true) / (1024 * 1024);
        $outputMb = $totalOutputBytes / (1024 * 1024);

        $this->line(sprintf('Type: %s', $type));
        $this->line(sprintf('Count: %d (per type)', $count));
        $this->line(sprintf('Concurrency: %d', $concurrency));
        $this->line(sprintf('Single render p50: %.2f ms (%.3f s)', $p50Ms, $p50Ms / 1000.0));
        $this->line(sprintf('Single render p95: %.2f ms (%.3f s)', $p95Ms, $p95Ms / 1000.0));
        $this->line(sprintf('Single render max: %.2f ms (%.3f s)', $maxMs, $maxMs / 1000.0));
        $this->line(sprintf('Total render time: %.3f s', $renderSeconds));
        $this->line(sprintf('Merge time: %.3f s', $mergeSeconds));
        $this->line(sprintf('Total time: %.3f s', $totalSeconds));
        $this->line(sprintf('Output size: %d bytes (%.2f MB)', $totalOutputBytes, $outputMb));
        $this->line(sprintf('Peak memory: %.2f MB', $peakMemoryMb));

        foreach ($outputFiles as $file) {
            $this->line("Output file: {$file}");
        }

        return self::SUCCESS;
    }

    private function renderViewHtml(string $type, int $index): string
    {
        if ($type === 'challan') {
            return View::file(base_path('tests/Fixtures/pdf/challan.blade.php'), [
                'challan' => SpikeSampleData::challanForIndex($index),
            ])->render();
        }

        return View::file(base_path('tests/Fixtures/pdf/report-card.blade.php'), [
            'report' => SpikeSampleData::reportCardForDefault(),
        ])->render();
    }

    /**
     * @param  list<array{html: string, options: PdfOptions}>  $items
     * @return list<array{pdf: string, duration_ms: float}>
     */
    private function renderBatch(PdfRenderer $renderer, array $items, int $concurrency): array
    {
        if ($renderer instanceof GotenbergPdfRenderer) {
            return $renderer->renderManyConcurrent($items, $concurrency);
        }

        $results = [];
        foreach ($items as $item) {
            $start = hrtime(true);
            $pdf = $renderer->render($item['html'], $item['options']);
            $durationMs = (hrtime(true) - $start) / 1_000_000.0;
            $results[] = ['pdf' => $pdf, 'duration_ms' => $durationMs];
        }

        return $results;
    }

    /**
     * @param  list<float>  $values
     */
    private function percentile(array $values, float $quantile): float
    {
        if ($values === []) {
            return 0.0;
        }

        sort($values);
        $index = (int) ceil($quantile * count($values)) - 1;
        $index = max(0, min(count($values) - 1, $index));

        return $values[$index];
    }

    private function resolveOutputDirectory(string $outOption): string
    {
        if (str_starts_with($outOption, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $outOption) === 1) {
            return rtrim($outOption, '\\/');
        }

        return base_path(rtrim($outOption, '\\/'));
    }
}
