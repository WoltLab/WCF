<?php

namespace wcf\system\form\builder\field;

/**
 * Implementation of a form field for integer values.
 *
 * If a non-required integer field is left empty, its value is `0`.
 *
 * @author  Matthias Schmidt
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since   5.2
 *
 * @method ?int getSaveValue()
 */
class IntegerFormField extends AbstractNumericFormField
{
    /**
     * @inheritDoc
     */
    protected $integerValues = true;

    /**
     * @return string[]
     * @since       5.4
     */
    #[\Override]
    protected function getValidAutoCompleteTokens(): array
    {
        return [
            'cc-exp-month',
            'cc-exp-year',
            'bday-day',
            'bday-month',
            'bday-year',
        ];
    }
}
