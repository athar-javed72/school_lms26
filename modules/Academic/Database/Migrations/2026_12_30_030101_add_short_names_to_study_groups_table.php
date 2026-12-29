<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> */
    private const SHORT_NAMES = [
        'MSCI' => ['Science', 'سائنس'],
        'MCS' => ['Computer Science', 'کمپیوٹر سائنس'],
        'MART' => ['Arts', 'آرٹس'],
        'MHS' => ['Health Sciences', 'ہیلتھ سائنسز'],
        'MAG' => ['Agriculture', 'زراعت'],
        'MFD' => ['Fashion Design', 'فیشن ڈیزائن'],
        'FSPM' => ['Pre-Medical', 'پری میڈیکل'],
        'FSPE' => ['Pre-Engineering', 'پری انجینئرنگ'],
        'ICS' => ['ICS', 'آئی سی ایس'],
        'ICOM' => ['I.Com', 'آئی کام'],
        'FA' => ['FA', 'ایف اے'],
        'AL_PM' => ['Pre-Medical', 'پری میڈیکل'],
        'AL_PE' => ['Pre-Engineering', 'پری انجینئرنگ'],
        'AL_CS' => ['Computer Science', 'کمپیوٹر سائنس'],
        'AL_BUS' => ['Business', 'بزنس'],
        'AL_GEN' => ['General', 'جنرل'],
    ];

    public function up(): void
    {
        Schema::table('study_groups', function (Blueprint $table): void {
            $table->string('short_name', 60)->nullable()->after('name_ur');
            $table->string('short_name_ur', 60)->nullable()->after('short_name');
        });

        foreach (self::SHORT_NAMES as $code => [$shortName, $shortNameUr]) {
            DB::table('study_groups')
                ->where('code', $code)
                ->whereNull('short_name')
                ->update(['short_name' => $shortName]);

            DB::table('study_groups')
                ->where('code', $code)
                ->whereNull('short_name_ur')
                ->update(['short_name_ur' => $shortNameUr]);
        }
    }

    public function down(): void
    {
        Schema::table('study_groups', function (Blueprint $table): void {
            $table->dropColumn(['short_name', 'short_name_ur']);
        });
    }
};
