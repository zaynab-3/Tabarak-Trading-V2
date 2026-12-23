<?php

namespace App\Services\Imports;

use App\DTOs\ProductImageAnalysisResult;

class ProductImageAnalysisDefinition
{
    public function __construct(private readonly AvailableImportCategories $categories) {}

    public function prompt(): string
    {
        $availableCategories = $this->categories->all()->pluck('name')->values()->all();

        return implode(' ', [
            'Analyze this single wholesale food product image.',
            'Read the visible package label carefully and identify the exact product, regardless of the source language.',
            'Return all descriptive product information in clear natural English, including the product name, flavor, packaging, description, useful detected label text, and warnings. Translate non-English labels directly into English within this same response; keep already-English text in English.',
            'Set metadata.requires_translation to true if any returned name, detected_text, description, flavor or packaging still contains untranslated non-English text, including languages written with Latin letters; otherwise false.',
            'Preserve brand names and trademarks rather than translating their meaning. Prefer the official Latin-script brand spelling when visible; otherwise retain the original brand identity. Do not invent an English brand name.',
            'Preserve SKU and barcode characters exactly, and preserve numerical quantities, net weights and units without conversion or guessing.',
            'Also extract brand, net weight, visible SKU/barcode text, flavor, packaging, pack quantity, and useful label text.',
            'Return weight as one explicit net weight or volume of the individual sellable package, for example 175 g or 330 ml or 12 fl oz. Do not confuse total case weight, gross weight, or a number of pieces with net weight. If the individual size is unclear, use null.',
            'Pack quantity means the number of sellable packages in the wholesale case, not the number of fingers, chocolates, wafers or pieces inside one retail package. Return only the integer count as a string when explicitly visible; otherwise null. Do not calculate or guess a case count.',
            'For brand, preserve the visible brand identity even when it is new to the catalogue; a new brand may be created only when the admin publishes the product.',
            'For category, choose exactly one value from this existing category list: '.json_encode($availableCategories, JSON_UNESCAPED_UNICODE).'.',
            'Never invent, rename, broaden, or create a category. Return category as null when no listed category is a confident match.',
            'Use null when a value is not visible or uncertain; do not invent details.',
            'Write metadata.description as a concise, customer-facing English product description using only visible facts, not a transcription of packaging or advertising slogans.',
            'Missing optional brand, weight, barcode, SKU or pack quantity should be left null without a warning solely for its absence. Reserve warnings for genuine ambiguity, conflicting information, uncertain identification or translation problems.',
            'The result is only an admin draft and will be reviewed by a human.',
        ]);
    }

    /** @return array<string, mixed> */
    public function schema(): array
    {
        $nullableString = ['type' => ['string', 'null']];

        return [
            'type' => 'object',
            'properties' => [
                'name' => $nullableString + ['description' => 'Accurate English product name translated from the visible package when needed.'],
                'brand' => $nullableString + ['description' => 'Brand visible on the package.'],
                'category' => $nullableString + ['description' => 'Exact category name from the supplied existing list, or null.'],
                'weight' => $nullableString + ['description' => 'One explicit net weight or volume per sellable package, including its unit, or null.'],
                'metadata' => [
                    'type' => 'object',
                    'properties' => [
                        'requires_translation' => ['type' => 'boolean', 'description' => 'True if any descriptive output still requires English translation, including Latin-script languages.'],
                        'detected_text' => $nullableString + ['description' => 'Useful visible label text in English, preserving identifiers and quantities.'],
                        'sku' => $nullableString,
                        'barcode' => $nullableString,
                        'flavor' => $nullableString + ['description' => 'Visible flavor in English.'],
                        'packaging' => $nullableString + ['description' => 'Visible packaging type in English.'],
                        'pack_quantity' => $nullableString + ['description' => 'Explicit number of sellable packages per wholesale case, as an integer string, or null.'],
                        'description' => $nullableString + ['description' => 'Accurate English description based only on visible product information.'],
                    ],
                    'required' => ['detected_text', 'sku', 'barcode', 'flavor', 'packaging', 'pack_quantity', 'description', 'requires_translation'],
                    'additionalProperties' => false,
                ],
                'confidence' => [
                    'type' => ['number', 'null'],
                    'minimum' => 0,
                    'maximum' => 1,
                    'description' => 'Overall confidence from zero to one.',
                ],
                'warnings' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                ],
            ],
            'required' => ['name', 'brand', 'category', 'weight', 'metadata', 'confidence', 'warnings'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @param  array<string, mixed>  $providerMetadata
     */
    public function result(array $analysis, array $providerMetadata): ProductImageAnalysisResult
    {
        $name = $this->nullableString($analysis['name'] ?? null);
        $matchedCategory = $this->categories->match($this->nullableString($analysis['category'] ?? null));
        $warnings = array_values(array_filter(
            is_array($analysis['warnings'] ?? null) ? $analysis['warnings'] : [],
            fn (mixed $warning) => is_string($warning) && trim($warning) !== '',
        ));

        if ($name && ! $matchedCategory) {
            $warnings[] = "Product '{$name}' could not be matched confidently to an existing category. Admin selection is required.";
        }

        return new ProductImageAnalysisResult(
            name: $name,
            brand: $this->nullableString($analysis['brand'] ?? null),
            category: $matchedCategory?->name,
            weight: $this->nullableString($analysis['weight'] ?? null),
            metadata: is_array($analysis['metadata'] ?? null) ? $analysis['metadata'] : [],
            confidence: is_numeric($analysis['confidence'] ?? null) ? (float) $analysis['confidence'] : null,
            warnings: array_values(array_unique($warnings)),
            providerMetadata: $providerMetadata,
        );
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }
}
