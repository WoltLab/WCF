<?php

namespace wcf\data\smiley;

use wcf\system\l10n\L10nStorage;

/**
 * List of smilies with localized title values.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
class L10nSmileyList extends SmileyList
{
    /**
     * @inheritDoc
     */
    public $className = Smiley::class;

    public function __construct()
    {
        parent::__construct();

        $storage = new L10nStorage(Smiley::getL10nDefinition());

        $this->sqlSelects .= ($this->sqlSelects !== '' ? ', ' : '')
            . $storage->getSubSelect('smileyTitle', $this->getDatabaseTableAlias())
            . ' AS smileyTitle';
    }
}
