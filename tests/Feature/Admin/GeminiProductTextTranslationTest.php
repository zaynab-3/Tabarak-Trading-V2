<?php

namespace Tests\Feature\Admin;

use App\DTOs\ProductImageAnalysisResult;
use App\Services\Imports\GeminiProductTextTranslator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiProductTextTranslationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'imports.gemini.api_key' => 'fake-vision-key',
            'imports.gemini.translation_api_key' => 'fake-translation-key',
            'imports.gemini.translation_model' => 'test-model',
            'imports.gemini.base_url' => 'https://example.test/v1beta',
        ]);
        Http::preventStrayRequests();
    }

    public function test_english_text_does_not_consume_a_translation_request(): void
    {
        Http::fake();
        $result = new ProductImageAnalysisResult(name: 'Mango Ice Cream', metadata: [
            'detected_text' => 'Mango ice cream 75g',
            'requires_translation' => false,
        ]);

        $this->assertSame($result, app(GeminiProductTextTranslator::class)->translate($result));
        Http::assertNothingSent();
    }

    public function test_mixed_package_text_uses_dedicated_key_and_preserves_original_and_product_fields(): void
    {
        $result = new ProductImageAnalysisResult(
            name: 'Mango Ice Cream',
            brand: '福芒',
            category: 'Snacks',
            weight: '75g',
            metadata: [
                'detected_text' => '芒果口味冰淇淋 净含量: 75g',
                'sku' => 'M-001',
                'barcode' => '0123456789012',
                'pack_quantity' => '12',
                'requires_translation' => false,
            ],
            confidence: 0.9,
            providerMetadata: ['provider' => 'gemini', 'usage' => ['totalTokenCount' => 1545]],
        );
        $this->fakeTranslation(['name' => 'Mango Ice Cream', 'detected_text' => 'Mango-flavored ice cream. Net weight: 75 g.']);

        $translated = app(GeminiProductTextTranslator::class)->translate($result);

        $this->assertSame('Mango-flavored ice cream. Net weight: 75 g.', $translated->metadata['detected_text']);
        $this->assertSame('福芒', $translated->brand);
        $this->assertSame('Snacks', $translated->category);
        $this->assertSame('75g', $translated->weight);
        $this->assertSame('M-001', $translated->metadata['sku']);
        $this->assertSame('0123456789012', $translated->metadata['barcode']);
        $this->assertSame('12', $translated->metadata['pack_quantity']);
        $this->assertSame($result->metadata['detected_text'], $translated->providerMetadata['translation_original']['detected_text']);
        $this->assertSame('translated', $translated->providerMetadata['translation']['outcome']);
        $this->assertSame(1545, $translated->providerMetadata['usage']['totalTokenCount']);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $parts = $request['contents'][0]['parts'];
            return $request->hasHeader('x-goog-api-key', 'fake-translation-key')
                && count($parts) === 2
                && isset($parts[0]['text'], $parts[1]['text'])
                && ! isset($parts[0]['inline_data'], $parts[1]['inline_data']);
        });
    }

    public function test_flagged_latin_script_text_translates_using_primary_key_when_second_key_is_empty(): void
    {
        config(['imports.gemini.translation_api_key' => '']);
        $this->fakeTranslation(['name' => 'Mango Ice Cream', 'detected_text' => 'Mango ice cream']);
        $result = new ProductImageAnalysisResult(name: 'Mango Ice Cream', metadata: [
            'detected_text' => 'Helado de mango',
            'requires_translation' => true,
        ]);

        $translated = app(GeminiProductTextTranslator::class)->translate($result);
        $this->assertSame('Mango ice cream', $translated->metadata['detected_text']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'fake-vision-key'));
    }

    public function test_unavailable_translation_provider_keeps_successful_analysis(): void
    {
        Http::fake(['example.test/*' => Http::response(['error' => ['status' => 'UNAVAILABLE']], 503)]);
        $result = new ProductImageAnalysisResult(name: 'Mango Ice Cream', metadata: ['detected_text' => '芒果冰淇淋']);

        $translated = app(GeminiProductTextTranslator::class)->translate($result);
        $this->assertSame($result->name, $translated->name);
        $this->assertSame($result->metadata, $translated->metadata);
        $this->assertSame('review_required', $translated->providerMetadata['translation']['outcome']);
        $this->assertNotEmpty($translated->warnings);
        Http::assertSentCount(1);
    }

    public function test_translation_that_changes_weight_is_rejected(): void
    {
        $this->fakeTranslation(['name' => 'Mango Ice Cream', 'detected_text' => 'Net weight: 750 g']);
        $result = new ProductImageAnalysisResult(name: 'Mango Ice Cream', metadata: ['detected_text' => '净含量: 75g']);

        $translated = app(GeminiProductTextTranslator::class)->translate($result);
        $this->assertSame($result->metadata, $translated->metadata);
        $this->assertSame('review_required', $translated->providerMetadata['translation']['outcome']);
    }

    private function fakeTranslation(array $fields): void
    {
        Http::fake(['example.test/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($fields)]]]]],
            'usageMetadata' => ['totalTokenCount' => 150],
        ])]);
    }
}
