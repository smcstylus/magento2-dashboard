<?php
/**
 * SMCstylus_Dashboard – Registry of the dashboard cards.
 *
 * @author    Mihai Calin Simion <simion.mihai.calin@gmail.com> | https://smcstylus.com
 * @copyright Copyright (c) 2026 Mihai Calin Simion
 * @license   MIT, see the LICENSE file
 * @link      https://github.com/smcstylus/magento2-dashboard
 */
declare(strict_types=1);

namespace SMCstylus\Dashboard\Model\Card;

use Magento\Framework\AuthorizationInterface;
use SMCstylus\MainCore\Logger\LoggerManager;

class CardPool
{
    /** @var array<string, CardInterface> */
    private array $cards = [];

    /** @var AuthorizationInterface */
    private AuthorizationInterface $authorization;

    /**
     * Cards with an unknown code or a weaker ACL resource than their own are ignored and logged once.
     *
     * @param AuthorizationInterface $authorization
     * @param LoggerManager $loggerManager
     * @param CardInterface[] $cards code => card (di.xml)
     */
    public function __construct(AuthorizationInterface $authorization, LoggerManager $loggerManager, array $cards = [])
    {
        $this->authorization = $authorization;
        foreach ($cards as $code => $card) {
            $problem = null;
            if (!in_array($code, Codes::ALL, true) || !$card instanceof CardInterface || $card->code() !== $code) {
                $problem = "Card '$code' ignored: unknown code or code mismatch.";
            } elseif ($card->aclResource() !== 'SMCstylus_Dashboard::card_' . $code) {
                $problem = "Card '$code' ignored: ACL resource must be SMCstylus_Dashboard::card_$code.";
            }
            if ($problem !== null) {
                $loggerManager->getForModule('SMCstylus_Dashboard')->error($problem);
                continue;
            }
            $this->cards[$code] = $card;
        }
    }

    public function get(string $code): ?CardInterface
    {
        return $this->cards[$code] ?? null;
    }

    public function isAllowed(CardInterface $card): bool
    {
        // a card that depends on another module (Search Console on SeoLite) says when it can show at all
        return $this->authorization->isAllowed($card->aclResource()) && (!method_exists($card, 'isAvailable') || $card->isAvailable());
    }

    /**
     * The cards the current admin may see, in page order.
     *
     * @return CardInterface[]
     */
    public function allowed(): array
    {
        $out = [];
        foreach (Codes::ALL as $code) {
            if (isset($this->cards[$code]) && $this->isAllowed($this->cards[$code])) {
                $out[] = $this->cards[$code];
            }
        }
        return $out;
    }
}
