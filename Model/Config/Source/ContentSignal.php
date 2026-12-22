<?php

declare(strict_types=1);

namespace MageOS\Aeo\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * The values of one content signal (contentsignals.org): yes, no, or not stated.
 */
class ContentSignal implements OptionSourceInterface
{
    /**
     * Options for one content signal.
     *
     * @return array<int, array<string, string>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '',    'label' => (string) __('Not Stated')],
            ['value' => 'yes', 'label' => (string) __('Yes')],
            ['value' => 'no',  'label' => (string) __('No')],
        ];
    }
}
