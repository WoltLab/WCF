<?php

namespace wcf\data\smiley;

use wcf\data\DatabaseObjectEditor;
use wcf\data\IEditableCachedObject;
use wcf\system\cache\builder\SmileyCacheBuilder;

/**
 * Provides functions to edit smilies.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @mixin       Smiley
 * @extends DatabaseObjectEditor<Smiley>
 * @implements IEditableCachedObject<Smiley>
 * @deprecated 6.3 use `SmileyBuilder` instead.
 */
class SmileyEditor extends DatabaseObjectEditor implements IEditableCachedObject
{
    /**
     * @inheritDoc
     */
    public static $baseClass = Smiley::class;

    #[\Override]
    public static function resetCache()
    {
        SmileyCacheBuilder::getInstance()->reset();
    }
}
