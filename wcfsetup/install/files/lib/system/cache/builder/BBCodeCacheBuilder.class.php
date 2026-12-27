<?php

namespace wcf\system\cache\builder;

use wcf\data\bbcode\BBCodeCache;
use wcf\system\cache\eager\BBCodeRowCache;

/**
 * Caches the bbcodes.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @deprecated 6.3 use `BBCodeCache` instead
 */
class BBCodeCacheBuilder extends AbstractLegacyCacheBuilder
{
    #[\Override]
    public function rebuild(array $parameters): array
    {
        return ['bbcodes' => BBCodeCache::getInstance()->getBBCodes()];
    }

    #[\Override]
    public function reset(array $parameters = [])
    {
        new BBCodeRowCache()->rebuild();
    }
}
