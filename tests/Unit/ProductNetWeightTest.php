<?php

namespace Tests\Unit;

use App\Support\ProductCaseQuantity;
use App\Support\ProductNetWeight;
use PHPUnit\Framework\TestCase;

class ProductNetWeightTest extends TestCase
{
    public function test_only_explicit_measurements_are_parsed(): void
    {
        foreach ([
            '175g' => [175.0, 'g'],
            'Net weight: 200 grams' => [200.0, 'g'],
            '0,25 kg' => [0.25, 'kg'],
            '330 mL' => [330.0, 'ml'],
            '12 fl. oz.' => [12.0, 'fl oz'],
            '1.25 pounds' => [1.25, 'lb'],
            '12 ounces' => [12.0, 'oz'],
            '1 litre' => [1.0, 'l'],
        ] as $input => $expected) {
            $this->assertSame($expected, ProductNetWeight::parse($input));
        }

        foreach ([null, '', '12 x 50 g', '50 g / 75 g', '50-75g', '0g', '0.001g', '-5 g', '4 fingers', '500000000 g'] as $input) {
            $this->assertSame([null, null], ProductNetWeight::parse($input));
        }

        $this->assertSame('175 g', ProductNetWeight::label('175.00', 'g'));
        $this->assertSame('12.5 fl oz', ProductNetWeight::label('12.50', 'fl oz'));
        $this->assertNull(ProductNetWeight::label(175, null));
        $this->assertNull(ProductNetWeight::label(null, 'g'));
    }

    public function test_case_quantity_does_not_extract_retail_pieces_or_weight(): void
    {
        foreach ([12, '12', '12 count', 'case of 12', '12 packs per case'] as $input) {
            $this->assertSame(12, ProductCaseQuantity::parse($input));
        }

        foreach ([null, '12 x 50g', '4 fingers', '50 grams', '12-24', '12.5', 0, -1, 100001] as $input) {
            $this->assertNull(ProductCaseQuantity::parse($input));
        }
    }
}
