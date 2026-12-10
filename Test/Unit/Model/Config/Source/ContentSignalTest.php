<?php

declare(strict_types=1);

namespace MageOS\Aeo\Test\Unit\Model\Config\Source;

use MageOS\Aeo\Model\Config\Source\ContentSignal;
use PHPUnit\Framework\TestCase;

class ContentSignalTest extends TestCase
{
    public function testTheValuesAreNotStatedYesAndNo(): void
    {
        $options = (new ContentSignal())->toOptionArray();

        $this->assertSame(['', 'yes', 'no'], array_column($options, 'value'));
        foreach ($options as $option) {
            $this->assertIsString($option['label']);
            $this->assertNotSame('', $option['label']);
        }
    }
}
