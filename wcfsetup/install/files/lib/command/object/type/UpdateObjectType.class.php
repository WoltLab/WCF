<?php

namespace wcf\command\object\type;

use wcf\data\object\type\ObjectType;
use wcf\data\object\type\ObjectTypeBuilder;
use wcf\system\cache\eager\ObjectTypeRowCache;

/**
 * Updates an object type. The change becomes visible in `ObjectTypeCache` with
 * the next request, see `ObjectTypeCache::reload()`.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
final class UpdateObjectType
{
    public function __construct(
        private readonly ObjectTypeBuilder $builder,
    ) {}

    public function __invoke(): ObjectType
    {
        $objectType = $this->builder->update();

        new ObjectTypeRowCache()->rebuild();

        return $objectType;
    }
}
