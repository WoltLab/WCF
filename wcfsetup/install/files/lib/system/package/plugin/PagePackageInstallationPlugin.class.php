<?php

namespace wcf\system\package\plugin;

use wcf\command\page\DeletePage;
use wcf\command\page\WritePageTemplate;
use wcf\data\language\Language;
use wcf\data\package\PackageCache;
use wcf\data\page\content\PageContentBuilder;
use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\data\page\PageList;
use wcf\data\page\PageNode;
use wcf\data\page\PageNodeTree;
use wcf\page\IPage;
use wcf\system\devtools\pip\IDevtoolsPipEntryList;
use wcf\system\devtools\pip\IGuiPackageInstallationPlugin;
use wcf\system\devtools\pip\TXmlGuiPackageInstallationPlugin;
use wcf\system\exception\SystemException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\container\TabFormContainer;
use wcf\system\form\builder\container\TabMenuFormContainer;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\ClassNameFormField;
use wcf\system\form\builder\field\dependency\ValueFormFieldDependency;
use wcf\system\form\builder\field\FilterableSelectFormField;
use wcf\system\form\builder\field\ItemListFormField;
use wcf\system\form\builder\field\MultilineTextFormField;
use wcf\system\form\builder\field\option\OptionFormField;
use wcf\system\form\builder\field\RadioButtonFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\TitleFormField;
use wcf\system\form\builder\field\user\group\option\UserGroupOptionFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\field\validation\FormFieldValidatorUtil;
use wcf\system\form\builder\IFormDocument;
use wcf\system\language\LanguageFactory;
use wcf\system\page\handler\IMenuPageHandler;
use wcf\system\request\RouteHandler;
use wcf\system\search\SearchIndexManager;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Installs, updates and deletes CMS pages.
 *
 * @author  Alexander Ebert, Matthias Schmidt
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class PagePackageInstallationPlugin extends AbstractXMLPackageInstallationPlugin implements
    IGuiPackageInstallationPlugin,
    IUniqueNameXMLPackageInstallationPlugin
{
    use TXmlGuiPackageInstallationPlugin {
        saveObject as private traitSaveObject;
    }

    /**
     * @inheritDoc
     */
    public $tableName = 'page';

    /**
     * page content
     * @var mixed[]
     */
    protected $content = [];

    /**
     * pages objects
     * @var Page[]
     */
    protected $pages = [];

    /**
     * @inheritDoc
     */
    public $tagName = 'page';

    #[\Override]
    protected function handleDelete(array $items)
    {
        foreach ($items as $item) {
            $page = Page::getPageByIdentifier($item['attributes']['identifier']);
            if ($page !== null && $page->pageID !== 0 && $page->packageID === $this->installation->getPackageID()) {
                new DeletePage($page)();
            }
        }
    }

    #[\Override]
    protected function getElement(\DOMXPath $xpath, array &$elements, \DOMElement $element)
    {
        $nodeValue = $element->nodeValue;

        // read content
        if ($element->tagName === 'content') {
            if (!isset($elements['content'])) {
                $elements['content'] = [];
            }

            $children = [];
            /** @var \DOMElement $child */
            foreach ($xpath->query('child::*', $element) as $child) {
                $children[$child->tagName] = $child->nodeValue;
            }

            $elements[$element->tagName][$element->getAttribute('language')] = $children;
        } elseif ($element->tagName === 'name') {
            // <name> can occur multiple times using the `language` attribute
            if (!isset($elements['name'])) {
                $elements['name'] = [];
            }

            $elements['name'][$element->getAttribute('language')] = $element->nodeValue;
        } else {
            $elements[$element->tagName] = $nodeValue;
        }
    }

    /**
     * @throws  SystemException
     */
    #[\Override]
    protected function prepareImport(array $data)
    {
        $pageType = $data['elements']['pageType'];

        if (!empty($data['elements']['content'])) {
            $content = [];
            foreach ($data['elements']['content'] as $language => $contentData) {
                if ($pageType !== 'system' && !RouteHandler::isValidCustomUrl($contentData['customURL'])) {
                    throw new SystemException("Invalid custom url for page content '" . $language . "', page identifier '" . $data['attributes']['identifier'] . "'");
                }

                $content[$language] = [
                    'content' => (!empty($contentData['content'])) ? StringUtil::trim($contentData['content']) : '',
                    'customURL' => (!empty($contentData['customURL'])) ? StringUtil::trim($contentData['customURL']) : '',
                    'metaDescription' => (!empty($contentData['metaDescription'])) ? StringUtil::trim($contentData['metaDescription']) : '',
                    'title' => (!empty($contentData['title'])) ? StringUtil::trim($contentData['title']) : '',
                ];
            }

            $data['elements']['content'] = $content;
        }

        // pick the display name by choosing the default language, or 'en' or '' (empty string)
        $defaultLanguageCode = LanguageFactory::getInstance()->getDefaultLanguage()->getFixedLanguageCode();
        if (isset($data['elements']['name'][$defaultLanguageCode])) {
            // use the default language
            $name = $data['elements']['name'][$defaultLanguageCode];
        } elseif (isset($data['elements']['name']['en'])) {
            // use the value for English
            $name = $data['elements']['name']['en'];
        } elseif (isset($data['elements']['name'][''])) {
            // fallback to the display name without/empty language attribute
            $name = $data['elements']['name'][''];
        } else {
            // use whichever value is present, regardless of the language
            $name = \reset($data['elements']['name']);
        }

        $parentPageID = null;
        if (!empty($data['elements']['parent'])) {
            $sql = "SELECT  pageID
                    FROM    wcf1_" . $this->tableName . "
                    WHERE   identifier = ?";
            $statement = WCF::getDB()->prepare($sql, 1);
            $statement->execute([$data['elements']['parent']]);
            $row = $statement->fetchSingleRow();
            if ($row === false) {
                throw new SystemException("Unknown parent page '" . $data['elements']['parent'] . "' for page identifier '" . $data['attributes']['identifier'] . "'");
            }

            $parentPageID = $row['pageID'];
        }

        // validate page type
        $controller = '';
        $handler = '';
        $controllerCustomURL = '';
        $identifier = $data['attributes']['identifier'];
        $isMultilingual = 0;
        switch ($pageType) {
            case 'system':
                if (empty($data['elements']['controller'])) {
                    throw new SystemException("Missing required element 'controller' for 'system'-type page '{$identifier}'");
                }
                $controller = $data['elements']['controller'];

                if (!empty($data['elements']['handler'])) {
                    $handler = $data['elements']['handler'];
                }

                // @deprecated
                if (!empty($data['elements']['controllerCustomURL'])) {
                    $controllerCustomURL = $data['elements']['controllerCustomURL'];
                    if (!RouteHandler::isValidCustomUrl($controllerCustomURL)) {
                        throw new SystemException("Invalid custom url for page identifier '" . $data['attributes']['identifier'] . "'");
                    }
                }

                break;

            case 'html':
            case 'text':
            case 'tpl':
                if (empty($data['elements']['content'])) {
                    throw new SystemException("Missing required 'content' element(s) for page '{$identifier}'");
                }

                if (\count($data['elements']['content']) === 1) {
                    if (!isset($data['elements']['content'][''])) {
                        throw new SystemException("Expected one 'content' element without a 'language' attribute for page '{$identifier}'");
                    }
                } else {
                    $isMultilingual = 1;
                    if (isset($data['elements']['content'][''])) {
                        throw new SystemException("Cannot mix 'content' elements with and without 'language' attribute for page '{$identifier}'");
                    }
                }

                break;

            default:
                throw new SystemException("Unknown type '{$pageType}' for page '{$identifier}");
        }

        // get application package id
        $applicationPackageID = 1;
        if ($this->installation->getPackage()->isApplication !== 0) {
            $applicationPackageID = $this->installation->getPackageID();
        }
        if (!empty($data['elements']['application'])) {
            $application = PackageCache::getInstance()->getPackageByIdentifier($data['elements']['application']);
            if ($application === null || $application->isApplication === 0) {
                throw new SystemException("Unknown application '" . $data['elements']['application'] . "' for page '{$identifier}");
            }
            $applicationPackageID = $application->packageID;
        }

        return [
            'pageType' => $pageType,
            'content' => (!empty($data['elements']['content'])) ? $data['elements']['content'] : [],
            'controller' => $controller,
            'handler' => $handler,
            'controllerCustomURL' => $controllerCustomURL,
            'identifier' => $identifier,
            'isMultilingual' => $isMultilingual,
            'lastUpdateTime' => \TIME_NOW,
            'name' => $name,
            'originIsSystem' => 1,
            'parentPageID' => $parentPageID,
            'applicationPackageID' => $applicationPackageID,
            'requireObjectID' => (!empty($data['elements']['requireObjectID'])) ? 1 : 0,
            'options' => $data['elements']['options'] ?? '',
            'permissions' => $data['elements']['permissions'] ?? '',
            'hasFixedParent' => ($pageType === 'system' && !empty($data['elements']['hasFixedParent'])) ? 1 : 0,
            'cssClassName' => $data['elements']['cssClassName'] ?? '',
            'availableDuringOfflineMode' => (!empty($data['elements']['availableDuringOfflineMode'])) ? 1 : 0,
            'allowSpidersToIndex' => (!empty($data['elements']['allowSpidersToIndex'])) ? 1 : 0,
            'excludeFromLandingPage' => (!empty($data['elements']['excludeFromLandingPage'])) ? 1 : 0,
        ];
    }

    #[\Override]
    public function getNameByData(array $data): string
    {
        return $data['identifier'];
    }

    /**
     * @return mixed[]
     */
    #[\Override]
    protected function findExistingItem(array $data)
    {
        $sql = "SELECT  *
                FROM    wcf1_" . $this->tableName . "
                WHERE   identifier = ?
                    AND packageID = ?";
        $parameters = [
            $data['identifier'],
            $this->installation->getPackageID(),
        ];

        return [
            'sql' => $sql,
            'parameters' => $parameters,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $data
     */
    #[\Override]
    protected function import(array $row, array $data): Page
    {
        // extract content
        $content = $data['content'];
        unset($data['content']);

        if ($row !== []) {
            $page = $this->updatePage(new Page(null, $row), $data);
        } else {
            $page = $this->createPage($data);
        }

        // store content for later import
        $this->pages[$page->pageID] = $page;
        $this->content[$page->pageID] = $content;

        return $page;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createPage(array $data): Page
    {
        $this->prepareCreate($data);

        // Some values are not provided when the page is added through the
        // developer tools.
        $builder = PageBuilder::forCreate()
            ->setIdentifier($data['identifier'])
            ->setName($data['name'])
            ->setPageType($data['pageType'])
            ->setPackageID($data['packageID'])
            ->setParentPageID($data['parentPageID'] ?? null)
            ->setController($data['controller'] ?? '')
            ->setHandler($data['handler'] ?? '')
            ->setControllerCustomURL($data['controllerCustomURL'] ?? '')
            ->setOriginIsSystem(true)
            ->setIsMultilingual((bool)($data['isMultilingual'] ?? false))
            ->setLastUpdateTime($data['lastUpdateTime'] ?? \TIME_NOW)
            ->setRequireObjectID((bool)$data['requireObjectID'])
            ->setHasFixedParent((bool)$data['hasFixedParent'])
            ->setOptions($data['options'])
            ->setPermissions($data['permissions'])
            ->setCssClassName($data['cssClassName'])
            ->setAvailableDuringOfflineMode((bool)$data['availableDuringOfflineMode'])
            ->setAllowSpidersToIndex((bool)$data['allowSpidersToIndex'])
            ->setExcludeFromLandingPage((bool)$data['excludeFromLandingPage']);

        if (isset($data['applicationPackageID'])) {
            $builder->setApplicationPackageID($data['applicationPackageID']);
        }

        return $builder->create();
    }

    /**
     * Updates only those values that cannot be modified by the user, prevents
     * user modifications from being overwritten.
     *
     * @param array<string, mixed> $data
     */
    private function updatePage(Page $page, array $data): Page
    {
        if (($data['controller'] ?? '') === '') {
            return $page;
        }

        $builder = PageBuilder::forUpdate($page)
            ->setController($data['controller'])
            ->setHandler($data['handler'] ?? '')
            ->setOptions($data['options'] ?? '')
            ->setPermissions($data['permissions'] ?? '')
            ->setExcludeFromLandingPage((bool)($data['excludeFromLandingPage'] ?? false))
            ->setRequireObjectID((bool)$data['requireObjectID']);

        // The value `2` resolves to be true-ish, eventually resulting in the same behavior
        // when setting it to `1`. This value is special to the 3.0 -> 3.1 upgrade, because
        // it force-enables the visibility, while also being some sort of indicator for non-
        // user-modified values. The page edit form will set it to either `1` or `0`, there-
        // fore `2` means that we can safely update the value w/o breaking the user's choice.
        // @phpstan-ignore identical.alwaysFalse
        if ($page->allowSpidersToIndex === 2) {
            $builder->setAllowSpidersToIndex((bool)$data['allowSpidersToIndex']);
        }

        return $builder->update();
    }

    #[\Override]
    protected function postImport()
    {
        if ($this->content !== []) {
            $sql = "SELECT  COUNT(*) AS count
                    FROM    wcf1_page_content
                    WHERE   pageID = ?
                        AND languageID IS NULL";
            $statement = WCF::getDB()->prepare($sql);

            WCF::getDB()->beginTransaction();
            foreach ($this->content as $pageID => $contentData) {
                $page = $this->pages[$pageID];

                foreach ($contentData as $languageCode => $content) {
                    $languageID = null;
                    if ($languageCode !== '') {
                        $language = LanguageFactory::getInstance()->getLanguageByCode($languageCode);
                        if ($language === null) {
                            continue;
                        }

                        $languageID = $language->languageID;
                    }

                    if ($languageID === null) {
                        $statement->execute([$pageID]);
                        if ($statement->fetchColumn()) {
                            continue;
                        }
                    }

                    $pageContent = PageContentBuilder::forCreate()
                        ->setPage($page)
                        ->setLanguageID($languageID)
                        ->setTitle($content['title'])
                        ->setContent($content['content'])
                        ->setMetaDescription($content['metaDescription'])
                        ->setCustomURL($content['customURL'])
                        ->createOrIgnore();

                    // generate template if page's type is 'tpl'
                    if ($pageContent !== null && $page->pageType === 'tpl') {
                        new WritePageTemplate($page, $languageID, $content['content'])();
                    }
                }
            }
            WCF::getDB()->commitTransaction();

            // create search index tables
            SearchIndexManager::getInstance()->createSearchIndices();

            // update search index
            foreach ($this->pages as $page) {
                if ($page->pageType === 'text' || $page->pageType === 'html') {
                    foreach ($page->getPageContents() as $languageID => $pageContent) {
                        SearchIndexManager::getInstance()->set(
                            'com.woltlab.wcf.page',
                            $pageContent->pageContentID,
                            $pageContent->content,
                            $pageContent->title,
                            0,
                            null,
                            '',
                            $languageID ?: null
                        );
                    }
                }
            }
        }
    }

    #[\Override]
    public static function getSyncDependencies()
    {
        return ['language'];
    }

    /**
     * @return void
     * @since   5.2
     */
    #[\Override]
    protected function addFormFields(IFormDocument $form)
    {
        $tabContainer = TabMenuFormContainer::create('tabMenu');
        $form->appendChild($tabContainer);

        $dataTab = TabFormContainer::create('dataTab')
            ->label('wcf.global.form.data');
        $tabContainer->appendChild($dataTab);
        $dataContainer = FormContainer::create('dataTabData');
        $dataTab->appendChild($dataContainer);

        $contentTab = TabFormContainer::create('contentTab')
            ->label('wcf.acp.pip.page.content');
        $tabContainer->appendChild($contentTab);
        $contentContainer = FormContainer::create('contentTabContent');
        $contentTab->appendChild($contentContainer);

        $dataContainer->appendChildren([
            TextFormField::create('identifier')
                ->label('wcf.acp.pip.page.identifier')
                ->description('wcf.acp.pip.page.identifier.description')
                ->required()
                ->addValidator(FormFieldValidatorUtil::getDotSeparatedStringValidator(
                    'wcf.acp.pip.page.identifier',
                    4
                ))
                ->addValidator(new FormFieldValidator('uniqueness', function (TextFormField $formField) {
                    if (
                        $formField->getDocument()->getFormMode() === IFormDocument::FORM_MODE_CREATE
                        || $this->editedEntry->getAttribute('identifier') !== $formField->getValue()
                    ) {
                        $pageList = new PageList();
                        $pageList->getConditionBuilder()->add('identifier = ?', [$formField->getValue()]);

                        if ($pageList->countObjects() > 0) {
                            $formField->addValidationError(
                                new FormFieldValidationError(
                                    'notUnique',
                                    'wcf.acp.pip.page.identifier.error.notUnique'
                                )
                            );
                        }
                    }
                })),

            RadioButtonFormField::create('pageType')
                ->label('wcf.acp.pip.page.pageType')
                ->addClass('floated')
                ->description('wcf.acp.pip.page.pageType.description')
                ->choices(\array_combine(Page::$availablePageTypes, Page::$availablePageTypes))
                ->required(),

            TextFormField::create('name')
                ->label('wcf.acp.pip.page.name')
                ->description('wcf.acp.pip.page.name.description')
                ->required()
                ->i18n()
                ->i18nRequired()
                ->languageItemPattern('__NONE__'),

            ClassNameFormField::create('controller')
                ->label('wcf.acp.pip.page.controller')
                ->implementedInterface(IPage::class)
                ->required(),

            ClassNameFormField::create('handler')
                ->label('wcf.acp.pip.page.handler')
                ->implementedInterface(IMenuPageHandler::class),

            BooleanFormField::create('requireObjectID')
                ->label('wcf.acp.pip.page.requireObjectID')
                ->description('wcf.acp.pip.page.requireObjectID.description'),

            FilterableSelectFormField::create('parent')
                ->label('wcf.acp.pip.page.parent')
                ->choices(function () {
                    $pageNodeList = new PageNodeTree()->getNodeList();

                    $nestedOptions = [];

                    $packageIDs = \array_merge(
                        [$this->installation->getPackage()->packageID],
                        \array_keys($this->installation->getPackage()->getAllRequiredPackages())
                    );

                    /** @var PageNode $pageNode */
                    foreach ($pageNodeList as $pageNode) {
                        if (\in_array($pageNode->packageID, $packageIDs, true)) {
                            $nestedOptions[] = [
                                'depth' => $pageNode->getDepth() - 1,
                                'label' => $pageNode->name,
                                'value' => $pageNode->identifier,
                            ];
                        }
                    }

                    return $nestedOptions;
                }, true)
                ->addValidator(new FormFieldValidator(
                    'selfParent',
                    static function (FilterableSelectFormField $formField) {
                        $identifier = $formField->getDocument()->getFormField('identifier');
                        if ($identifier->getSaveValue() === $formField->getValue()) {
                            $formField->addValidationError(
                                new FormFieldValidationError(
                                    'selfParent',
                                    'wcf.acp.pip.page.parent.error.selfParent'
                                )
                            );
                        }
                    }
                )),

            BooleanFormField::create('hasFixedParent')
                ->label('wcf.acp.pip.page.hasFixedParent')
                ->description('wcf.acp.pip.page.hasFixedParent.description'),

            OptionFormField::create()
                ->description('wcf.acp.pip.page.options.description')
                ->packageIDs(\array_merge(
                    [$this->installation->getPackage()->packageID],
                    \array_keys($this->installation->getPackage()->getAllRequiredPackages())
                )),

            UserGroupOptionFormField::create()
                ->description('wcf.acp.pip.page.permissions.description')
                ->packageIDs(\array_merge(
                    [$this->installation->getPackage()->packageID],
                    \array_keys($this->installation->getPackage()->getAllRequiredPackages())
                )),

            ItemListFormField::create('cssClassName')
                ->label('wcf.acp.pip.page.cssClassName')
                ->description('wcf.acp.pip.page.cssClassName.description'),

            BooleanFormField::create('allowSpidersToIndex')
                ->label('wcf.acp.pip.page.allowSpidersToIndex'),

            BooleanFormField::create('excludeFromLandingPage')
                ->label('wcf.acp.pip.page.excludeFromLandingPage'),

            BooleanFormField::create('availableDuringOfflineMode')
                ->label('wcf.acp.pip.page.availableDuringOfflineMode'),
        ]);

        $contentContainer->appendChildren([
            TitleFormField::create('contentTitle')
                ->objectProperty('title')
                ->label('wcf.acp.pip.page.contentTitle')
                ->i18n()
                ->i18nRequired()
                ->languageItemPattern('__NONE__'),

            MultilineTextFormField::create('contentContent')
                ->objectProperty('content')
                ->label('wcf.acp.pip.page.contentContent')
                ->i18n()
                ->i18nRequired()
                ->languageItemPattern('__NONE__'),

            TextFormField::create('contentCustomURL')
                ->objectProperty('customURL')
                ->label('wcf.acp.pip.page.contentCustomURL')
                ->i18n()
                ->i18nRequired()
                ->languageItemPattern('__NONE__'),

            TextFormField::create('contentMetaDescription')
                ->objectProperty('metaDescription')
                ->label('wcf.acp.pip.page.contentMetaDescription')
                ->i18n()
                ->i18nRequired()
                ->languageItemPattern('__NONE__'),
        ]);

        // dependencies
        $pageType = $form->getFormField('pageType');
        foreach (['controller', 'handler', 'requireObjectID'] as $systemElement) {
            $form->getNodeById($systemElement)->addDependency(
                ValueFormFieldDependency::create('pageType')
                    ->field($pageType)
                    ->values(['system'])
            );
        }

        foreach (['contentContent', 'contentCustomURL', 'contentMetaDescription'] as $nonSystemElement) {
            $form->getNodeById($nonSystemElement)->addDependency(
                ValueFormFieldDependency::create('pageType')
                    ->field($pageType)
                    ->values(['system'])
                    ->negate()
            );
        }
    }

    /**
     * @return array<string, mixed>
     * @since   5.2
     */
    #[\Override]
    protected function fetchElementData(\DOMElement $element, bool $saveData)
    {
        $data = [
            'identifier' => $element->getAttribute('identifier'),
            'originIsSystem' => 1,
            'packageID' => $this->installation->getPackageID(),
            'pageType' => $element->getElementsByTagName('pageType')->item(0)->nodeValue,
            'name' => [],
            'title' => [],
            'content' => [],
            'customURL' => [],
            'metaDescription' => [],
        ];

        /** @var \DOMElement $name */
        foreach ($element->getElementsByTagName('name') as $name) {
            $data['name'][LanguageFactory::getInstance()->getLanguageByCode($name->getAttribute('language'))->languageID] = $name->nodeValue;
        }

        $optionalElements = [
            'controller',
            'handler',
            'hasFixedParent',
            'parent',
            'options',
            'permissions',
            'cssClassName',
            'allowSpidersToIndex',
            'excludeFromLandingPage',
            'availableDuringOfflineMode',
            'requireObjectID',
        ];

        $zeroDefaultOptions = [
            'hasFixedParent',
            'allowSpidersToIndex',
            'excludeFromLandingPage',
            'availableDuringOfflineMode',
            'requireObjectID',
        ];

        foreach ($optionalElements as $optionalElementName) {
            $optionalElement = $element->getElementsByTagName($optionalElementName)->item(0);
            if ($optionalElement !== null) {
                $data[$optionalElementName] = $optionalElement->nodeValue;
            } elseif ($saveData) {
                if (\in_array($optionalElementName, $zeroDefaultOptions, true)) {
                    $data[$optionalElementName] = 0;
                } else {
                    $data[$optionalElementName] = '';
                }
            }
        }

        $readData = static function ($languageID, \DOMElement $content) use (&$data, $saveData) {
            foreach (['title', 'content', 'customURL', 'metaDescription'] as $contentElementName) {
                $contentElement = $content->getElementsByTagName($contentElementName)->item(0);

                if ($contentElement !== null) {
                    $data[$contentElementName][$languageID] = $contentElement->nodeValue;
                } elseif ($saveData) {
                    $data[$contentElementName][$languageID] = '';
                }
            }
        };

        /** @var \DOMElement $content */
        foreach ($element->getElementsByTagName('content') as $content) {
            $languageCode = $content->getAttribute('language');
            if ($languageCode === '') {
                foreach (LanguageFactory::getInstance()->getLanguages() as $language) {
                    $readData($language->languageID, $content);
                }
            } else {
                $readData(
                    LanguageFactory::getInstance()->getLanguageByCode($languageCode)->languageID,
                    $content
                );
            }
        }

        if ($saveData) {
            if ($this->editedEntry !== null) {
                unset($data['name']);
            } else {
                $titles = [];
                foreach ($data['name'] as $languageID => $title) {
                    $titles[LanguageFactory::getInstance()->getLanguage($languageID)->languageCode] = $title;
                }

                if (isset($data['name'][LanguageFactory::getInstance()->getDefaultLanguage()->languageID])) {
                    // use the default language
                    $data['name'] = $data['name'][LanguageFactory::getInstance()->getDefaultLanguage()->languageID];
                } else {
                    $english = LanguageFactory::getInstance()->getLanguageByCode('en');
                    if ($english !== null && isset($data['name'][$english->languageID])) {
                        $data['name'] = $data['name'][$english->languageID];
                    } else {
                        $data['name'] = \reset($data['name']);
                    }
                }
            }

            $content = [];

            foreach (['title', 'content', 'customURL', 'metaDescription'] as $contentProperty) {
                if (!empty($data[$contentProperty])) {
                    foreach ($data[$contentProperty] as $languageID => $value) {
                        $languageCode = LanguageFactory::getInstance()->getLanguage($languageID)->languageCode;

                        if (!isset($content[$languageCode])) {
                            $content[$languageCode] = [];
                        }

                        $content[$languageCode][$contentProperty] = $value;
                    }
                }

                unset($data[$contentProperty]);
            }

            foreach ($content as $languageCode => $values) {
                foreach (['title', 'content', 'customURL', 'metaDescription'] as $contentProperty) {
                    if (!isset($values[$contentProperty])) {
                        $content[$languageCode][$contentProperty] = '';
                    }
                }
            }

            $data['content'] = $content;

            if (isset($data['parent'])) {
                $parent = $data['parent'];
                unset($data['parent']);

                if (!empty($parent)) {
                    $data['parentPageID'] = Page::getPageByIdentifier($parent)->pageID;
                }
            }
        }

        return $data;
    }

    /**
     * @return string
     * @since   5.2
     */
    #[\Override]
    public function getElementIdentifier(\DOMElement $element)
    {
        return $element->getAttribute('identifier');
    }

    /**
     * @return void
     * @since   5.2
     */
    #[\Override]
    protected function setEntryListKeys(IDevtoolsPipEntryList $entryList)
    {
        $entryList->setKeys([
            'identifier' => 'wcf.acp.pip.page.identifier',
            'pageType' => 'wcf.acp.pip.page.pageType',
        ]);
    }

    /**
     * @return \DOMElement
     * @since   5.2
     */
    #[\Override]
    protected function prepareXmlElement(\DOMDocument $document, IFormDocument $form)
    {
        $formData = $form->getData();
        $data = $formData['data'];

        $page = $document->createElement($this->tagName);
        $page->setAttribute('identifier', $data['identifier']);

        $page->appendChild($document->createElement('pageType', $data['pageType']));

        $this->appendElementChildren(
            $page,
            ['controller' => ''],
            $form
        );

        $names = $formData['name_i18n'] ?? [];
        if ($names === []) {
            $names[LanguageFactory::getInstance()->getDefaultLanguageID()] = $formData['data']['name'];
        }

        foreach ($names as $languageID => $name) {
            $name = $document->createElement('name', $this->getAutoCdataValue($name));
            $name->setAttribute('language', LanguageFactory::getInstance()->getLanguage($languageID)->languageCode);

            $page->appendChild($name);
        }

        $this->appendElementChildren(
            $page,
            [
                'handler' => '',
                'hasFixedParent' => 0,
                'parent' => '',
                'options' => '',
                'permissions' => '',
                'cssClassName' => '',
                'allowSpidersToIndex' => 0,
                'excludeFromLandingPage' => 0,
                'availableDuringOfflineMode' => 0,
                'requireObjectID' => 0,
            ],
            $form
        );

        $languages = LanguageFactory::getInstance()->getLanguages();

        // sort languages by language code but keep English first
        \uasort($languages, static function (Language $language1, Language $language2) {
            if ($language1->languageCode === 'en') {
                return -1;
            } elseif ($language2->languageCode === 'en') {
                return 1;
            }

            return $language1->languageCode <=> $language2->languageCode;
        });

        foreach ($languages as $language) {
            $content = null;

            foreach (['title', 'content', 'customURL', 'metaDescription'] as $property) {
                if (!empty($formData[$property . '_i18n'][$language->languageID])) {
                    if ($content === null) {
                        $content = $document->createElement('content');
                        $content->setAttribute('language', $language->languageCode);

                        $page->appendChild($content);
                    }

                    if ($property === 'content') {
                        $contentContent = $document->createElement('content');
                        $contentContent->appendChild(
                            $document->createCDATASection(
                                StringUtil::escapeCDATA(StringUtil::unifyNewlines(
                                    $formData[$property . '_i18n'][$language->languageID]
                                ))
                            )
                        );

                        $content->appendChild($contentContent);
                    } else {
                        $content->appendChild(
                            $document->createElement(
                                $property,
                                $formData[$property . '_i18n'][$language->languageID]
                            )
                        );
                    }
                }
            }
        }

        return $page;
    }

    /**
     * @return void
     */
    protected function saveObject(\DOMElement $newElement, ?\DOMElement $oldElement = null)
    {
        $this->traitSaveObject($newElement, $oldElement);

        PageBuilder::resetCache();
    }
}
