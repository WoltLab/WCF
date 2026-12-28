<?php

namespace wcf\data\object\type;

use wcf\data\DatabaseObjectEditor;
use wcf\data\IEditableCachedObject;
use wcf\system\cache\eager\ObjectTypeRowCache;

/**
 * Provides functions to edit object types.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `ObjectTypeBuilder` and the commands in `wcf\command\object\type` instead.
 *
 * @mixin       ObjectType
 * @extends DatabaseObjectEditor<ObjectType>
 * @implements IEditableCachedObject<ObjectType>
 */
class ObjectTypeEditor extends DatabaseObjectEditor implements IEditableCachedObject
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = ObjectType::class;

    #[\Override]
    public static function resetCache()
    {
        new ObjectTypeRowCache()->rebuild();
    }
}
