<?php

namespace wcf\command\package;

use wcf\data\option\OptionEditor;
use wcf\system\WCF;

/**
 * Updates the `JQUERY_PACKAGES` constant with the installed third-party packages
 * whose installed version the Plugin-Store has not confirmed to be jQuery-free.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 */
final class UpdateJqueryPackages
{
    public function __invoke(): void
    {
        $sql = "SELECT      p.package
                FROM        wcf1_package p
                WHERE       p.package NOT LIKE ?
                        AND NOT EXISTS (
                                SELECT      1
                                FROM        wcf1_package_update pu
                                INNER JOIN  wcf1_package_update_version puv
                                ON          puv.packageUpdateID = pu.packageUpdateID
                                WHERE       pu.package = p.package
                                        AND puv.packageVersion = p.packageVersion
                                        AND puv.isJqueryFree = ?
                            )
                ORDER BY    p.package";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([
            'com.woltlab.%',
            1,
        ]);
        $jqueryPackages = \implode(', ', $statement->fetchAll(\PDO::FETCH_COLUMN));

        $sql = "SELECT  optionValue
                FROM    wcf1_option
                WHERE   optionName = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute(['jquery_packages']);
        if ($statement->fetchSingleColumn() === $jqueryPackages) {
            return;
        }

        OptionEditor::import(['jquery_packages' => $jqueryPackages]);
    }
}
