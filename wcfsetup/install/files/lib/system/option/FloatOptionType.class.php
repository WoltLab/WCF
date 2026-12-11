<?php

namespace wcf\system\option;

use wcf\data\option\Option;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Option type implementation for float values.
 *
 * @author  Tobias Friebel
 * @copyright   2001-2011 Tobias Friebel
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class FloatOptionType extends TextOptionType
{
    /**
     * @inheritDoc
     */
    protected $inputClass = 'short textRight';

    #[\Override]
    public function getFormElement(Option $option, mixed $value)
    {
        $value = \str_replace('.', WCF::getLanguage()->get('wcf.global.decimalPoint'), $value ?? '');

        return parent::getFormElement($option, $value);
    }

    #[\Override]
    public function getData(Option $option, mixed $newValue)
    {
        // @phpstan-ignore return.type
        return $this->toFloat($newValue);
    }

    #[\Override]
    public function compare(mixed $value1, mixed $value2)
    {
        // @phpstan-ignore equal.notAllowed (option values are untyped and can differ in type)
        if ($value1 == $value2) {
            return 0;
        }

        return ($value1 > $value2) ? 1 : -1;
    }

    #[\Override]
    public function getCondition(PreparedStatementConditionBuilder &$conditions, Option $option, mixed $value)
    {
        if (!isset($_POST['searchOptions'][$option->optionName])) {
            return false;
        }

        $value = StringUtil::trim($value ?: '0');
        $value = $this->toFloat($value);

        $conditions->add("option_value.userOption" . $option->optionID . " LIKE ?", [$value]);

        return true;
    }

    /**
     * Converts a localized string value into a float value.
     */
    protected function toFloat(string $value): float
    {
        $value = \str_replace(' ', '', $value);
        $value = \str_replace(WCF::getLanguage()->get('wcf.global.thousandsSeparator'), '', $value);
        $value = \str_replace(WCF::getLanguage()->get('wcf.global.decimalPoint'), '.', $value);

        return \floatval($value);
    }
}
