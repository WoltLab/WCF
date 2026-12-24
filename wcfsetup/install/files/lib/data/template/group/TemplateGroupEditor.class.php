<?php

namespace wcf\data\template\group;

use wcf\data\DatabaseObjectEditor;
use wcf\data\IEditableCachedObject;
use wcf\data\package\PackageCache;
use wcf\system\application\ApplicationHandler;
use wcf\system\cache\builder\TemplateGroupCacheBuilder;
use wcf\system\WCF;
use wcf\util\DirectoryUtil;

/**
 * Provides functions to edit template groups.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @mixin       TemplateGroup
 * @extends DatabaseObjectEditor<TemplateGroup>
 * @implements IEditableCachedObject<TemplateGroup>
 */
class TemplateGroupEditor extends DatabaseObjectEditor implements IEditableCachedObject
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = TemplateGroup::class;

    #[\Override]
    public function update(array $parameters = [])
    {
        $folderName = $parameters['templateGroupFolderName'] ?? $this->templateGroupFolderName;
        if ($folderName !== $this->templateGroupFolderName && !TemplateGroup::isCustomFolder($folderName)) {
            throw new \InvalidArgumentException("Invalid folder name '{$folderName}'.");
        }

        parent::update($parameters);

        if (
            $folderName !== $this->templateGroupFolderName
            && TemplateGroup::isCustomFolder($this->templateGroupFolderName)
        ) {
            @\rename(
                \WCF_DIR . 'templates/' . $this->templateGroupFolderName,
                \WCF_DIR . 'templates/' . $parameters['templateGroupFolderName']
            );

            // check template group folders in other applications
            $sql = "SELECT  DISTINCT application
                    FROM    wcf1_template
                    WHERE   templateGroupID = ?
                        AND application <> ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$this->templateGroupID, 'wcf']);
            while ($row = $statement->fetchArray()) {
                $application = ApplicationHandler::getInstance()->getApplication($row['application']);
                $package = PackageCache::getInstance()->getPackage($application->packageID);

                @\rename(
                    \WCF_DIR . $package->packageDir . 'templates/' . $this->templateGroupFolderName,
                    \WCF_DIR . $package->packageDir . 'templates/' . $parameters['templateGroupFolderName']
                );
            }
        }
    }

    #[\Override]
    public static function deleteAll(array $objectIDs = [])
    {
        $list = new TemplateGroupList();
        $list->setObjectIDs($objectIDs);
        $list->readObjects();
        foreach ($list as $object) {
            $editor = new self($object);
            $editor->deleteFolder();
        }

        return parent::deleteAll($objectIDs);
    }

    /**
     * Deletes the folder of this template group.
     *
     * @return void
     */
    public function deleteFolder()
    {
        // The folder of the default templates must never be deleted.
        if (!TemplateGroup::isCustomFolder($this->templateGroupFolderName)) {
            return;
        }

        if (\file_exists(\WCF_DIR . 'templates/' . $this->templateGroupFolderName)) {
            DirectoryUtil::getInstance(\WCF_DIR . 'templates/' . $this->templateGroupFolderName)->removeAll();
        }

        // check template group folders in other applications
        $sql = "SELECT  DISTINCT application
                FROM    wcf1_template
                WHERE   templateGroupID = ?
                    AND application <> ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->templateGroupID, 'wcf']);
        while ($row = $statement->fetchArray()) {
            $application = ApplicationHandler::getInstance()->getApplication($row['application']);
            $package = PackageCache::getInstance()->getPackage($application->packageID);

            if (\file_exists(\WCF_DIR . $package->packageDir . 'templates/' . $this->templateGroupFolderName)) {
                DirectoryUtil::getInstance(\WCF_DIR . $package->packageDir . 'templates/' . $this->templateGroupFolderName)->removeAll();
            }
        }
    }

    #[\Override]
    public static function resetCache()
    {
        TemplateGroupCacheBuilder::getInstance()->reset();
    }
}
