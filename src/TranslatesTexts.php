<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
declare(strict_types=1);

namespace HappyPay\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Gives a class PrestaShop's trans(), so that all texts can be translated in International > Translations.
 */
trait TranslatesTexts
{
    private function trans(string $text, array $values, string $domain): string
    {
        return \Context::getContext()->getTranslator()->trans($text, $values, $domain);
    }
}
