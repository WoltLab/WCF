<?php

namespace wcf\data\template;

use wcf\data\DatabaseObjectEditor;
use wcf\data\template\group\TemplateGroup;
use wcf\system\Regex;
use wcf\system\template\TemplateEngine;
use wcf\system\WCF;
use wcf\util\DirectoryUtil;
use wcf\util\FileUtil;

/**
 * Provides functions to edit templates.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @deprecated 6.3 Use `TemplateBuilder` and commands instead.
 *
 * @mixin   Template
 * @extends DatabaseObjectEditor<Template>
 */
class TemplateEditor extends DatabaseObjectEditor
{
    /**
     * @inheritDoc
     */
    protected static $baseClass = Template::class;

    #[\Override]
    public static function create(array $parameters = [])
    {
        // obtain default values
        if (!isset($parameters['packageID'])) {
            $parameters['packageID'] = \PACKAGE_ID;
        }

        return parent::create($parameters);
    }

    /**
     * Saves the source of this template.
     *
     * @return void
     */
    public function setSource(string $source)
    {
        $path = $this->getCustomizedPath();
        // create dir
        $folder = \dirname($path);
        if (!\file_exists($folder)) {
            \mkdir($folder, 0777);
        }

        // set source
        \file_put_contents($path, $source);
        FileUtil::makeWritable($path);
    }

    /**
     * Renames the file of this template.
     *
     * @return void
     */
    public function rename(string $name, int $templateGroupID = 0)
    {
        // get current path
        $currentPath = $this->getCustomizedPath();

        // get new path
        if ($templateGroupID !== $this->templateGroupID) {
            $this->object->data['templateGroupFolderName'] = new TemplateGroup($templateGroupID)->templateGroupFolderName ?? '';
        }

        // delete compiled templates
        $this->deleteCompiledFiles();

        // rename
        $this->object->data['templateName'] = $name;
        $newPath = $this->getCustomizedPath();

        // move file
        @\rename($currentPath, $newPath);
    }

    /**
     * Deletes this template.
     *
     * @return void
     */
    #[\Override]
    public function delete()
    {
        $this->deleteFile();

        $sql = "DELETE FROM wcf1_template
                WHERE       templateID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$this->templateID]);
    }

    /**
     * Deletes the file of this template.
     *
     * @return void
     */
    public function deleteFile()
    {
        // delete source
        @\unlink($this->getCustomizedPath());

        // delete compiled templates
        $this->deleteCompiledFiles();
    }

    #[\Override]
    public static function deleteAll(array $objectIDs = [])
    {
        $list = new TemplateList();
        $list->setObjectIDs($objectIDs);
        $list->readObjects();

        // Fails before anything is deleted if one of them is a default template.
        foreach ($list as $template) {
            $template->getCustomizedPath();
        }

        foreach ($list as $template) {
            $editor = new self($template);
            $editor->deleteFile();
        }

        return parent::deleteAll($objectIDs);
    }

    /**
     * Deletes the compiled files of this template.
     *
     * @return void
     */
    public function deleteCompiledFiles()
    {
        DirectoryUtil::getInstance(\WCF_DIR . 'templates/compiled/')
            ->removePattern(
                new Regex(
                    $this->templateGroupID . '(-[a-zA-Z0-9.]+)?_' . $this->application . '_.*_' . \preg_quote($this->templateName) . '.php$'
                )
            );

        TemplateEngine::resetUpToDateTemplates();
    }
}
