<?php

/**
 * Enables the box header of recent activity boxes in the content area.
 *
 * Their template used to render a static section title regardless of the
 * box header setting. The title was removed in favor of the box title, so
 * boxes without a header would lose their visible title otherwise.
 *
 * @author    Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license   GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

use wcf\data\object\type\ObjectTypeCache;
use wcf\system\WCF;

$objectTypeID = ObjectTypeCache::getInstance()->getObjectTypeIDByName(
    'com.woltlab.wcf.boxController',
    'com.woltlab.wcf.recentActivityList'
);

if ($objectTypeID === null) {
    return;
}

$sql = "UPDATE  wcf1_box
        SET     showHeader = ?
        WHERE   objectTypeID = ?
            AND position IN (?, ?)
            AND showHeader = ?";
$statement = WCF::getDB()->prepare($sql);
$statement->execute([
    1,
    $objectTypeID,
    'contentTop',
    'contentBottom',
    0,
]);
