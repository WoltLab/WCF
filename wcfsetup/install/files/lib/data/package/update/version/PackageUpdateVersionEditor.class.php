<?php

namespace wcf\data\package\update\version;

use wcf\data\DatabaseObjectEditor;

/**
 * Provides functions to edit package update versions.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `PackageUpdateVersionBuilder` instead.
 *
 * @mixin       PackageUpdateVersion
 * @extends DatabaseObjectEditor<PackageUpdateVersion>
 */
class PackageUpdateVersionEditor extends DatabaseObjectEditor
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = PackageUpdateVersion::class;
}
