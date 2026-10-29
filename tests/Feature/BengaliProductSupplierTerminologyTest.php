<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BengaliProductSupplierTerminologyTest extends TestCase
{
    #[Test]
    public function bangla_translation_values_use_the_approved_supplier_and_product_terms(): void
    {
        $forbidden = '/(?:^|[^\p{L}\p{M}])(?:মহাজন|পণ্য|মাল|বেচা|ক্রয়)(?=$|[^\p{L}\p{M}])/u';
        $strings = [];
        $collect = function (mixed $value) use (&$collect, &$strings): void {
            if (is_array($value)) {
                foreach ($value as $child) $collect($child);
            } elseif (is_string($value)) {
                $strings[] = $value;
            }
        };

        foreach (glob(lang_path('bn/*.php')) as $file) {
            $collect(require $file);
        }

        foreach ($strings as $value) {
            $this->assertDoesNotMatchRegularExpression($forbidden, $value);
        }
        $this->assertSame('সাপ্লায়ার', __('navigation.supplier', [], 'bn'));
        $this->assertSame('প্রোডাক্ট', __('navigation.product', [], 'bn'));
        $this->assertSame('নতুন কেনা', __('navigation.new_purchase', [], 'bn'));
    }
}
