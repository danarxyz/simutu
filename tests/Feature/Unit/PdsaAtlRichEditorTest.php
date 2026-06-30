<?php

namespace Tests\Feature\Unit;

use App\Enums\RecordStatus;
use App\Models\AtlRecord;
use App\Models\Book;
use App\Models\BookIndicator;
use App\Models\Indicator;
use App\Models\IndicatorUnitMapping;
use App\Models\PdsaRecord;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdsaAtlRichEditorTest extends TestCase
{
    use RefreshDatabase;

    private function createMapping(): IndicatorUnitMapping
    {
        $book = Book::factory()->active()->create();
        $indicator = Indicator::factory()->create();
        $unit = Unit::factory()->create();

        $bi = BookIndicator::create([
            'book_id' => $book->id,
            'indicator_id' => $indicator->id,
            'snapshot_data' => $indicator->toArray(),
        ]);

        return IndicatorUnitMapping::create([
            'book_indicator_id' => $bi->id,
            'unit_id' => $unit->id,
        ]);
    }

    public function test_pdsa_record_strips_disallowed_html_tags(): void
    {
        $mapping = $this->createMapping();

        $record = PdsaRecord::create([
            'mapping_id' => $mapping->id,
            'trigger_quarter' => 1,
            'trigger_year_start' => 2026,
            'plan' => '<p><strong>Plan</strong></p><script>alert(1)</script>',
            'do_description' => '<em>Do</em><iframe src="x"/>',
            'study' => '<ul><li>Evaluasi</li></ul><img onerror="bad()">',
            'action_taken' => '<ol><li>Act</li></ol>',
            'status' => RecordStatus::Pending,
        ]);

        $this->assertStringNotContainsString('<script>', $record->plan);
        $this->assertStringNotContainsString('<iframe', $record->do_description);
        $this->assertStringNotContainsString('<img', $record->study);
        $this->assertStringContainsString('<strong>', $record->plan);
        $this->assertStringContainsString('<em>', $record->do_description);
        $this->assertStringContainsString('<ul>', $record->study);
        $this->assertStringContainsString('<ol>', $record->action_taken);
    }

    public function test_pdsa_record_preserves_allowed_html_tags(): void
    {
        $mapping = $this->createMapping();

        $content = '<p>Paragraf</p><strong>Tebal</strong><em>Miring</em><ul><li>Item</li></ul><ol><li>Nomor</li></ol>';

        $record = PdsaRecord::create([
            'mapping_id' => $mapping->id,
            'trigger_quarter' => 2,
            'trigger_year_start' => 2026,
            'plan' => $content,
            'status' => RecordStatus::Pending,
        ]);

        $this->assertStringContainsString('<p>', $record->plan);
        $this->assertStringContainsString('<strong>', $record->plan);
        $this->assertStringContainsString('<em>', $record->plan);
        $this->assertStringContainsString('<ul>', $record->plan);
        $this->assertStringContainsString('<ol>', $record->plan);
        $this->assertStringContainsString('<li>', $record->plan);
    }

    public function test_atl_record_strips_disallowed_html_tags(): void
    {
        $mapping = $this->createMapping();

        $record = AtlRecord::create([
            'mapping_id' => $mapping->id,
            'period_month' => 5,
            'period_year' => 2026,
            'root_cause' => '<p>Penyebab</p><script>evil()</script>',
            'action_plan' => '<ul><li>Perbaikan</li></ul><object data="x"/>',
            'status' => RecordStatus::Pending,
        ]);

        $this->assertStringNotContainsString('<script>', $record->root_cause);
        $this->assertStringNotContainsString('<object', $record->action_plan);
        $this->assertStringContainsString('<p>', $record->root_cause);
        $this->assertStringContainsString('<ul>', $record->action_plan);
        $this->assertStringContainsString('<li>', $record->action_plan);
    }

    public function test_atl_record_preserves_allowed_html_tags(): void
    {
        $mapping = $this->createMapping();

        $record = AtlRecord::create([
            'mapping_id' => $mapping->id,
            'period_month' => 6,
            'period_year' => 2026,
            'root_cause' => '<p><strong>Root cause</strong></p>',
            'action_plan' => '<ol><li>Langkah satu</li><li>Langkah dua</li></ol>',
            'status' => RecordStatus::Pending,
        ]);

        $this->assertStringContainsString('<strong>', $record->root_cause);
        $this->assertStringContainsString('<ol>', $record->action_plan);
        $this->assertStringContainsString('<li>', $record->action_plan);
    }
}
