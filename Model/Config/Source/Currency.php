<?php
/**
 * SMCstylus_Dashboard – Display currencies.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Locale\Bundle\CurrencyBundle;
use Magento\Framework\Locale\ResolverInterface;

class Currency implements OptionSourceInterface
{
    /** @var ResolverInterface */
    private ResolverInterface $localeResolver;

    /**
     * @param ResolverInterface $localeResolver
     */
    public function __construct(ResolverInterface $localeResolver)
    {
        $this->localeResolver = $localeResolver;
    }

    /**
     * Empty value = the base currency of the default scope.
     *
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $names = (new CurrencyBundle())->get($this->localeResolver->getLocale())['Currencies'] ?? [];
        $options = [['value' => '', 'label' => __('Base currency')]];
        foreach ($names as $code => $data) {
            if (is_string($code) && strlen($code) === 3) {
                $options[] = ['value' => $code, 'label' => $code . ' - ' . ($data[1] ?? $code)];
            }
        }
        return $options;
    }
}
