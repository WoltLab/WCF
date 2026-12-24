<?php

namespace wcf\system\importer;

use wcf\command\page\WritePageTemplate;
use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\system\language\LanguageFactory;

/**
 * Imports cms pages.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       5.2
 */
class PageImporter extends AbstractImporter
{
    /**
     * @inheritDoc
     */
    protected $className = Page::class;

    #[\Override]
    public function import(mixed $oldID, array $data, array $additionalData = [])
    {
        $contents = [];
        foreach ($additionalData['contents'] as $languageCode => $contentData) {
            $languageID = 0;
            if (!empty($languageCode)) {
                if (($language = LanguageFactory::getInstance()->getLanguageByCode($languageCode)) !== null) {
                    $languageID = $language->languageID;
                } else {
                    continue;
                }
            }

            $contents[$languageID] = [
                'title' => (!empty($contentData['title']) ? $contentData['title'] : ''),
                'content' => (!empty($contentData['content']) ? $contentData['content'] : ''),
                'metaDescription' => (!empty($contentData['metaDescription']) ? $contentData['metaDescription'] : ''),
                'customURL' => (!empty($contentData['customURL']) ? $contentData['customURL'] : ''),
                'hasEmbeddedObjects' => (!empty($contentData['hasEmbeddedObjects']) ? $contentData['hasEmbeddedObjects'] : 0),
            ];
        }
        if ($contents === []) {
            return 0;
        }

        $builder = PageBuilder::forCreate()
            ->setName($data['name'])
            ->setPageType($data['pageType'])
            ->setPackageID((int)($data['packageID'] ?? 0) ?: 1)
            ->setApplicationPackageID((int)($data['applicationPackageID'] ?? 0) ?: 1);

        if (\count($contents) > 1) {
            $builder->setIsMultilingual(true);
        } elseif (isset($data['isMultilingual'])) {
            $builder->setIsMultilingual((bool)$data['isMultilingual']);
        }

        if (($data['identifier'] ?? '') === '') {
            $builder->setGenericIdentifier();
        } else {
            $builder->setIdentifier($data['identifier']);
        }

        // check old id
        if (\ctype_digit((string)$oldID)) {
            $page = new Page($oldID);
            if ($page->isNil()) {
                $builder->setID((int)$oldID);
            }
        }

        $handledColumns = [
            'pageID',
            'name',
            'pageType',
            'packageID',
            'applicationPackageID',
            'isMultilingual',
            'identifier',
        ];
        foreach ($data as $key => $value) {
            if (\in_array($key, $handledColumns, true)) {
                continue;
            }

            $builder->setCustomProperty($key, $value);
        }

        foreach ($contents as $languageID => $contentData) {
            $builder->getPageContentBuilder($languageID ?: null)
                ->setTitle($contentData['title'])
                ->setContent($contentData['content'])
                ->setMetaDescription($contentData['metaDescription'])
                ->setCustomURL($contentData['customURL'])
                ->setHasEmbeddedObjects((bool)$contentData['hasEmbeddedObjects']);
        }

        $page = $builder->create();

        if ($page->pageType === 'tpl') {
            foreach ($contents as $languageID => $contentData) {
                new WritePageTemplate($page, $languageID ?: null, $contentData['content'])();
            }
        }

        ImportHandler::getInstance()->saveNewID('com.woltlab.wcf.page', $oldID, $page->pageID);

        return $page->pageID;
    }
}
