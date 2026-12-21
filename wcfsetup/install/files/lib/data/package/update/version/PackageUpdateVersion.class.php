<?php

namespace wcf\data\package\update\version;

use wcf\data\DatabaseObject;

/**
 * Represents a package update version.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @property-read   int     $packageUpdateVersionID unique id of the package update version
 * @property-read   int     $packageUpdateID        id of the package update the package update version belongs to
 * @property-read   string  $packageVersion         version number of the package update version
 * @property-read   int     $packageDate            date of the package update version
 * @property-read   string  $filename               location of the package update version file or empty if no file is given
 * @property-read   string  $license                name of the license of the package update version or empty if no license is given
 * @property-read   string  $licenseURL             link to the license of the package update version or empty if no license or license link is given
 * @property-read   0|1     $isAccessible           is `1` if the package update version is accessible and thus can be installed, otherwise `0`
 * @property-read   0|1     $isJqueryFree           is `1` if the Plugin-Store confirmed that the package update version does not use jQuery, otherwise `0`
 */
class PackageUpdateVersion extends DatabaseObject
{
    /**
     * @inheritDoc
     */
    protected static $databaseTableIndexName = 'packageUpdateVersionID';
}
