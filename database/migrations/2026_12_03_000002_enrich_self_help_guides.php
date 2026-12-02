<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Support\SelfHelpGuideContent;

/**
 * Self-help guides: fixes quotes that were stored as literal backslash-u escapes (\u201C), and adds the guide
 * sections ("In 30 seconds", "Quick self-check", "Myth vs fact") to the three seeded articles. Text
 * is only added where the section is missing, so anything an Adviser wrote is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('self_help_resources')) {
            return;
        }
        foreach (DB::table('self_help_resources')->select(['id', 'title', 'content'])->get() as $resource) {
            $content = (string) $resource->content;
            $fixed = SelfHelpGuideContent::upgrade((string) $resource->title, $content);
            if ($fixed !== $content) {
                DB::table('self_help_resources')->where('id', $resource->id)->update(['content' => $fixed, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Content additions are kept; they are ordinary guide text.
    }
};
