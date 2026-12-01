<?php

namespace App\Console\Commands;

use App\Services\CldApiService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class CldExportCourseImagesBackfill extends Command
{
    protected $signature = 'cld:export-course-images-backfill
                            {--ids= : Comma-separated CLD lesson IDs (overrides --ids-file)}
                            {--ids-file= : File with one lesson ID per line (default: private/course-images-backfill-ids-dec-01-2026.txt)}
                            {--output= : Output JSON path (default: storage/app/cld-api/backfill-course-images.json)}';

    protected $description = 'Re-process CLD thumbnails to DO Spaces and export a courseImageUrl/courseImageThumbUrl backfill JSON for FeedMe';

    public function handle(CldApiService $cldApi): int
    {
        $ids = $this->resolveIds($cldApi);
        if ($ids === null) {
            return self::FAILURE;
        }
        if ($ids === []) {
            $this->error('No lesson IDs to process.');

            return self::FAILURE;
        }

        $outputPath = $this->option('output') ?: $cldApi->courseImagesBackfillExportPath();
        $this->info('Processing images for '.count($ids).' lessons...');

        $bar = $this->output->createProgressBar(count($ids));
        $result = $cldApi->writeCourseImagesBackfillExport($ids, $outputPath, function () use ($bar) {
            $bar->advance();
        });
        $bar->finish();
        $this->newLine();

        if ($result === null) {
            $this->error('Failed to build course images backfill (CLD auth or JSON write failed).');

            return self::FAILURE;
        }

        $this->info("Backfill rows exported: {$result['written']}");
        $this->info("Written to: {$outputPath}");

        if ($result['failures'] !== []) {
            $this->warn('Not included ('.count($result['failures']).'):');
            foreach ($result['failures'] as $f) {
                $this->line("  Lesson {$f['lesson_id']}: {$f['reason']}");
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, int>|null
     */
    private function resolveIds(CldApiService $cldApi): ?array
    {
        $raw = $this->option('ids');
        if ($raw === null || $raw === '') {
            $file = $this->option('ids-file') ?: $cldApi->courseImagesBackfillIdsPath();
            if (! File::exists($file)) {
                $this->error("IDs file not found: {$file}");

                return null;
            }
            $raw = File::get($file);
        }

        $ids = [];
        foreach (preg_split('/[\s,]+/', $raw) as $token) {
            if (ctype_digit($token)) {
                $ids[(int) $token] = (int) $token;
            }
        }

        return array_values($ids);
    }
}
