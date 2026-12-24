<?php

namespace wcf\system\cache\builder;

use wcf\data\smiley\SmileyList;

/**
 * Caches the smilies.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class SmileyCacheBuilder extends AbstractCacheBuilder
{
    #[\Override]
    protected function rebuild(array $parameters)
    {
        $data = ['codes' => [], 'smilies' => []];

        $smileyList = new SmileyList();
        $smileyList->sqlOrderBy = 'showOrder';
        $smileyList->readObjects();
        $smilies = $smileyList->getObjects();

        // The smilies share one collection, loading the titles once stores
        // them in the cache instead of querying them on every request.
        if ($smilies !== []) {
            \reset($smilies)->getL10nValues('smileyTitle');
        }

        foreach ($smilies as $object) {
            $object->smileyCodes = $object->getAliases();
            $object->smileyCodes[] = $object->smileyCode;

            // this call will cause the image height to be added to the cache
            $object->getHeight();

            $data['smilies'][$object->categoryID ?? 0][$object->smileyID] = $object;

            foreach ($object->smileyCodes as $smileyCode) {
                $data['codes'][$smileyCode] = $object;
            }
        }

        return $data;
    }
}
