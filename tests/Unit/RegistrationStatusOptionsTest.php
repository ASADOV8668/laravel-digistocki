<?php

namespace Tests\Unit;

use App\Models\Attribute;
use App\Models\ModelAttribute;
use PHPUnit\Framework\TestCase;

class RegistrationStatusOptionsTest extends TestCase
{
    public function test_registration_options_come_from_the_catalog_without_added_values(): void
    {
        $options = ['رجیستر شده', 'رجیستر شرکتی', 'بدون رجیستر', 'مصوبه'];
        $attribute = new Attribute(['slug' => 'registration_status', 'type' => 'select', 'options' => $options]);

        $this->assertSame($options, $attribute->optionsForModel());

        $customOptions = ['بدون رجیستر', 'مصوبه'];
        $attribute->setRelation('modelAttributes', collect([
            new ModelAttribute(['phone_model_id' => 42, 'custom_options' => $customOptions]),
        ]));

        $this->assertSame($customOptions, $attribute->optionsForModel(42));
    }
}
