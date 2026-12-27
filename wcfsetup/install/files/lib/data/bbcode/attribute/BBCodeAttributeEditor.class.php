<?php

namespace wcf\data\bbcode\attribute;

use wcf\data\DatabaseObjectEditor;
use wcf\data\IEditableCachedObject;
use wcf\system\cache\eager\BBCodeRowCache;

/**
 * Provides functions to edit bbcode attributes.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated  6.3 Use `BBCodeAttributeBuilder` instead.
 *
 * @mixin       BBCodeAttribute
 * @extends DatabaseObjectEditor<BBCodeAttribute>
 * @implements IEditableCachedObject<BBCodeAttribute>
 */
class BBCodeAttributeEditor extends DatabaseObjectEditor implements IEditableCachedObject
{
    /**
     * @inheritDoc
     */
    public static $baseClass = BBCodeAttribute::class;

    #[\Override]
    public static function resetCache()
    {
        new BBCodeRowCache()->rebuild();
    }
}
