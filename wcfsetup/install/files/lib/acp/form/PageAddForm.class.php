<?php

namespace wcf\acp\form;

use Laminas\Diactoros\Response\RedirectResponse;
use wcf\acp\page\PageListPage;
use wcf\command\page\CreatePage;
use wcf\command\page\UpdatePage;
use wcf\data\application\ApplicationList;
use wcf\data\box\Box;
use wcf\data\box\BoxList;
use wcf\data\DatabaseObjectBuilder;
use wcf\data\language\Language;
use wcf\data\menu\item\MenuItemAction;
use wcf\data\menu\item\MenuItemNode;
use wcf\data\menu\item\MenuItemNodeTree;
use wcf\data\menu\MenuCache;
use wcf\data\page\content\PageContent;
use wcf\data\page\Page;
use wcf\data\page\PageBuilder;
use wcf\data\page\PageCache;
use wcf\data\page\PageEditor;
use wcf\data\page\PageNode;
use wcf\data\page\PageNodeTree;
use wcf\form\AbstractDatabaseObjectBuilderForm;
use wcf\system\acl\simple\SimpleAclHandler;
use wcf\system\exception\IllegalLinkException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\container\TabFormContainer;
use wcf\system\form\builder\container\TabMenuFormContainer;
use wcf\system\form\builder\container\TabTabMenuFormContainer;
use wcf\system\form\builder\container\wysiwyg\WysiwygFormContainer;
use wcf\system\form\builder\field\acl\simple\SimpleAclFormField;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\dependency\NonEmptyFormFieldDependency;
use wcf\system\form\builder\field\IFormField;
use wcf\system\form\builder\field\MultipleSelectionFormField;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\form\builder\field\SourceCodeFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\TitleFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\field\wysiwyg\WysiwygFormField;
use wcf\system\form\builder\IFormChildNode;
use wcf\system\form\builder\IFormDocument;
use wcf\system\language\LanguageFactory;
use wcf\system\request\LinkHandler;
use wcf\system\request\RouteHandler;
use wcf\system\style\FontAwesomeIcon;
use wcf\system\WCF;
use wcf\util\HtmlString;
use wcf\util\StringUtil;

/**
 * Shows the page add form.
 *
 * @author  Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractDatabaseObjectBuilderForm<Page, PageBuilder>
 */
class PageAddForm extends AbstractDatabaseObjectBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.cms.page.add';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.content.cms.canManagePage'];

    /**
     * @inheritDoc
     */
    public string $objectEditLinkController = PageEditForm::class;

    /**
     * true if created page is multi-lingual
     */
    public int $isMultilingual = 0;

    /**
     * page type
     */
    public string $pageType = '';

    /**
     * page whose values are used as a preset for the new page
     */
    public ?Page $presetPage = null;

    /**
     * @var array<int, Box>
     */
    private array $availableBoxes;

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        if (isset($_GET['presetPageID'])) {
            $this->presetPage = new Page((int)$_GET['presetPageID']);
            if ($this->presetPage->pageID === 0 || $this->presetPage->pageType === 'system') {
                throw new IllegalLinkException();
            }
        }

        $this->readPageType();
    }

    /**
     * Reads basic page parameters controlling type and i18n.
     *
     * @throws IllegalLinkException
     */
    protected function readPageType(): void
    {
        if ($this->presetPage !== null) {
            $this->isMultilingual = $this->presetPage->isMultilingual;
            $this->pageType = $this->presetPage->pageType;

            return;
        }

        $pageType = $_REQUEST['pageType'] ?? '';

        // work-around to force adding pages via dialog overlay
        if ($_POST === [] && $pageType === '') {
            $this->setPsr7Response(new RedirectResponse(
                LinkHandler::getInstance()->getControllerLink(PageListPage::class, ['showPageAddDialog' => 1]),
                303
            ));

            return;
        }

        if (!\in_array($pageType, Page::$availablePageTypes, true) || $pageType === 'system') {
            throw new IllegalLinkException();
        }

        $this->pageType = $pageType;
        if (
            (int)($_REQUEST['isMultilingual'] ?? 0) !== 0
            && \count(LanguageFactory::getInstance()->getLanguages()) > 1
        ) {
            $this->isMultilingual = 1;
        }
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->prefix('page');

        $this->form->appendChild(
            TabMenuFormContainer::create('tabMenu')
                ->appendChildren([
                    TabFormContainer::create('generalTab')
                        ->label('wcf.global.form.data')
                        ->appendChild(
                            FormContainer::create('general')
                                ->appendChildren($this->getGeneralFormFields())
                        ),
                    $this->getContentsTab(),
                    TabFormContainer::create('boxesTab')
                        ->label('wcf.acp.box.list')
                        ->appendChild(
                            FormContainer::create('boxes')
                                ->appendChild($this->getBoxesFormField())
                        ),
                    TabFormContainer::create('aclTab')
                        ->label('wcf.acl.access')
                        ->available($this->pageType !== 'system')
                        ->appendChild(
                            FormContainer::create('aclContainer')
                                ->appendChild($this->getAclFormField())
                        ),
                ])
        );
    }

    /**
     * @return list<IFormChildNode>
     */
    protected function getGeneralFormFields(): array
    {
        return [
            TextFormField::create('name')
                ->label('wcf.global.name')
                ->required()
                ->autoFocus()
                ->maximumLength(255)
                ->addValidator(new FormFieldValidator('unique', function (IFormField $field) {
                    $name = (string)$field->getSaveValue();
                    if (
                        $this->formObject !== null
                        && \mb_strtolower($name) === \mb_strtolower($this->formObject->name)
                    ) {
                        return;
                    }

                    if (Page::getPageByName($name) !== null) {
                        $field->addValidationError(new FormFieldValidationError(
                            'notUnique',
                            'wcf.acp.page.name.error.notUnique'
                        ));
                    }
                }))
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $builder->setName((string)$field->getSaveValue());
                })
                ->loadValueCallback(static function (Page $object, IFormField $field) {
                    $field->value($object->name);
                }),
            $this->getParentPageFormField(),
            ...$this->getApplicationFormFields(),
            ...$this->getCustomUrlFormFields(),
            TextFormField::create('cssClassName')
                ->label('wcf.acp.page.cssClassName')
                ->maximumLength(255)
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $builder->setCssClassName((string)$field->getSaveValue());
                })
                ->loadValueCallback(static function (Page $object, IFormField $field) {
                    $field->value($object->cssClassName);
                }),
            BooleanFormField::create('isDisabled')
                ->label('wcf.acp.page.isDisabled')
                ->available($this->pageType !== 'system')
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $builder->setIsDisabled((bool)$field->getSaveValue());
                })
                ->loadValueCallback(function (Page $object, IFormField $field) {
                    // The copy of a page is disabled by default.
                    $field->value($this->formAction === 'create' || $object->isDisabled !== 0);
                }),
            BooleanFormField::create('availableDuringOfflineMode')
                ->label('wcf.acp.page.availableDuringOfflineMode')
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $builder->setAvailableDuringOfflineMode((bool)$field->getSaveValue());
                })
                ->loadValueCallback(static function (Page $object, IFormField $field) {
                    $field->value($object->availableDuringOfflineMode !== 0);
                }),
            BooleanFormField::create('allowSpidersToIndex')
                ->label('wcf.acp.page.allowSpidersToIndex')
                ->value(true)
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $builder->setAllowSpidersToIndex((bool)$field->getSaveValue());
                })
                ->loadValueCallback(static function (Page $object, IFormField $field) {
                    $field->value($object->allowSpidersToIndex !== 0);
                }),
            ...($this->formAction === 'create' ? $this->getMenuItemFormFields() : []),
            BooleanFormField::create('enableShareButtons')
                ->label('wcf.acp.page.enableShareButtons')
                ->available($this->pageType !== 'system')
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $builder->setEnableShareButtons((bool)$field->getSaveValue());
                })
                ->loadValueCallback(static function (Page $object, IFormField $field) {
                    $field->value($object->enableShareButtons !== 0);
                }),
        ];
    }

    protected function getParentPageFormField(): SelectFormField
    {
        $hasFixedParent = $this->formObject !== null && $this->formObject->hasFixedParent !== 0;

        $choices = [];
        foreach (new PageNodeTree()->getNodeList() as $page) {
            \assert($page instanceof PageNode);

            if ($hasFixedParent) {
                $isSelectable = $page->pageID === $this->formObject->parentPageID;
            } elseif ($page->pageID === $this->formObject?->parentPageID) {
                // Pages delivered by packages can have a parent page that requires an
                // object id, it must remain selectable to not be lost on save.
                $isSelectable = true;
            } else {
                $isSelectable = $page->requireObjectID === 0 && $page->pageID !== $this->formObject?->pageID;
            }

            $choices[] = [
                'depth' => $page->getDepth() - 1,
                'isSelectable' => $isSelectable,
                'label' => $page->name,
                'value' => $page->pageID,
            ];
        }

        $formField = SelectFormField::create('parentPageID')
            ->label('wcf.acp.page.parentPage')
            ->choices($choices, true)
            ->ignoreInvalidValues()
            ->immutable($hasFixedParent)
            ->loadValueCallback(static function (Page $object, IFormField $field) {
                $field->value($object->parentPageID);
            });

        if (!$hasFixedParent) {
            $formField
                ->addValidator(new FormFieldValidator('ancestor', function (IFormField $field) {
                    if ($this->formObject === null) {
                        return;
                    }

                    $parentPageID = $field->getSaveValue();
                    while ($parentPageID !== null) {
                        if ((int)$parentPageID === $this->formObject->pageID) {
                            $field->addValidationError(new FormFieldValidationError(
                                'invalid',
                                'wcf.acp.page.parentPage.error.invalid'
                            ));

                            return;
                        }

                        $parentPageID = PageCache::getInstance()->getPage((int)$parentPageID)?->parentPageID;
                    }
                }))
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $parentPageID = $field->getSaveValue();
                    $builder->setParentPageID($parentPageID !== null ? (int)$parentPageID : null);
                });
        }

        return $formField;
    }

    /**
     * @return list<IFormField>
     */
    protected function getApplicationFormFields(): array
    {
        $applicationList = new ApplicationList();
        $applicationList->readObjects();
        $choices = [];
        foreach ($applicationList as $application) {
            $choices[$application->packageID] = $application->domainName . $application->domainPath;
        }

        // The app of a page that has been delivered by a package is immutable,
        // but can be overridden.
        if ($this->formObject !== null && $this->formObject->originIsSystem !== 0) {
            return [
                SelectFormField::create('overrideApplicationPackageID')
                    ->label('wcf.acp.page.application')
                    ->choices($choices)
                    ->defaultValue($this->formObject->applicationPackageID)
                    ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                        // Picking the same app would have the same result, but also
                        // creates some overhead in the internal routing.
                        $packageID = (int)$field->getSaveValue();
                        $builder->setOverrideApplicationPackageID(
                            $packageID !== $builder->getExistingObject()->applicationPackageID ? $packageID : null
                        );
                    })
                    ->loadValueCallback(static function (Page $object, IFormField $field) {
                        $field->value($object->overrideApplicationPackageID);
                    }),
            ];
        }

        return [
            SelectFormField::create('applicationPackageID')
                ->label('wcf.acp.page.application')
                ->choices($choices)
                ->defaultValue(1)
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                    $builder
                        ->setApplicationPackageID((int)$field->getSaveValue())
                        ->setOverrideApplicationPackageID(null);
                })
                ->loadValueCallback(static function (Page $object, IFormField $field) {
                    $field->value($object->overrideApplicationPackageID ?? $object->applicationPackageID);
                }),
        ];
    }

    /**
     * @return list<TextFormField>
     */
    protected function getCustomUrlFormFields(): array
    {
        if ($this->pageType === 'system') {
            return [
                TextFormField::create('customURL')
                    ->label('wcf.acp.page.customURL')
                    ->maximumLength(255)
                    ->addValidator(new FormFieldValidator('customURL', function (TextFormField $field) {
                        $this->validateCustomUrl($field, $this->formObject->controllerCustomURL);
                    }))
                    ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                        $builder->setControllerCustomURL((string)$field->getSaveValue());
                    })
                    ->loadValueCallback(static function (Page $object, IFormField $field) {
                        $field->value($object->controllerCustomURL);
                    }),
            ];
        }

        $formFields = [];
        foreach ($this->getContentLanguages() as $language) {
            $languageID = $language?->languageID;

            $label = WCF::getLanguage()->get('wcf.acp.page.customURL');
            if ($language !== null) {
                $label .= ' (' . StringUtil::encodeHTML($language->languageName) . ')';
            }

            $formFields[] = TextFormField::create('customURL' . $this->getFieldSuffix($language))
                ->label(HtmlString::fromSafeHtml($label))
                ->required()
                ->maximumLength(255)
                ->addValidator(new FormFieldValidator('customURL', function (TextFormField $field) use ($languageID) {
                    $this->validateCustomUrl(
                        $field,
                        $this->formObject !== null
                            ? $this->getPageContent($this->formObject, $languageID)?->customURL
                            : null
                    );
                }))
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) use ($languageID) {
                    $builder->getPageContentBuilder($languageID)->setCustomURL((string)$field->getSaveValue());
                })
                ->loadValueCallback(function (Page $object, IFormField $field) use ($languageID) {
                    $field->value($this->getPageContent($object, $languageID)->customURL ?? '');
                });
        }

        return $formFields;
    }

    /**
     * Normalizes the custom url and validates that it is well-formed and unique.
     */
    protected function validateCustomUrl(TextFormField $field, ?string $existingCustomUrl): void
    {
        $customUrl = $this->normalizeCustomUrl((string)$field->getValue());
        $field->value($customUrl);

        if ($customUrl === '') {
            // The value could have consisted of slashes only.
            if ($field->isRequired()) {
                $field->addValidationError(new FormFieldValidationError('empty'));
            }

            return;
        }

        // The uniqueness can only be checked against an existing app.
        if (($this->form->getFormField('applicationPackageID')?->getValidationErrors() ?? []) !== []) {
            return;
        }

        $applicationPackageID = $this->getSelectedApplicationPackageID();
        if (
            $existingCustomUrl !== null
            && $customUrl === \mb_strtolower($existingCustomUrl)
            && $applicationPackageID === $this->formObject->applicationPackageID
        ) {
            return;
        }

        if (!RouteHandler::isValidCustomUrl($customUrl)) {
            $field->addValidationError(new FormFieldValidationError(
                'invalid',
                'wcf.acp.page.customURL.error.invalid'
            ));

            return;
        }

        $isUnique = PageEditor::isUniqueCustomUrl($customUrl, $applicationPackageID, $this->formObject->pageID ?? 0);
        foreach ($this->getContentLanguages() as $language) {
            $otherField = $this->form->getFormField('customURL' . $this->getFieldSuffix($language));
            if (
                $otherField !== null
                && $otherField !== $field
                && $this->normalizeCustomUrl((string)$otherField->getValue()) === $customUrl
            ) {
                $isUnique = false;
            }
        }

        if (!$isUnique) {
            $field->addValidationError(new FormFieldValidationError(
                'notUnique',
                'wcf.acp.page.customURL.error.notUnique'
            ));
        }
    }

    /**
     * Returns the id of the app the page belongs to, disregarding an app that
     * overrides it.
     */
    protected function getSelectedApplicationPackageID(): int
    {
        $formField = $this->form->getFormField('applicationPackageID');
        if ($formField === null) {
            return $this->formObject->applicationPackageID;
        }

        return (int)$formField->getSaveValue();
    }

    /**
     * Replaces consecutive slashes with a single slash and trims any leading
     * or trailing slashes.
     *
     * @since 6.0
     */
    protected function normalizeCustomUrl(string $customUrl): string
    {
        $customUrl = \mb_strtolower(StringUtil::trim($customUrl));
        $customUrl = \preg_replace('~/{2,}~', '/', $customUrl);

        return \trim($customUrl, '/');
    }

    /**
     * @return list<IFormField>
     */
    protected function getMenuItemFormFields(): array
    {
        $menuItems = [];
        foreach (new MenuItemNodeTree(MenuCache::getInstance()->getMainMenuID(), null, false)->getNodeList() as $menuItem) {
            \assert($menuItem instanceof MenuItemNode);

            $menuItems[] = [
                'depth' => $menuItem->getDepth() - 1,
                'label' => $menuItem->getTitle(),
                'value' => $menuItem->itemID,
            ];
        }

        return [
            BooleanFormField::create('addPageToMainMenu')
                ->label('wcf.acp.page.addPageToMainMenu'),
            SelectFormField::create('parentMenuItemID')
                ->label('wcf.acp.menu.item.parentItem')
                ->choices($menuItems, true)
                ->addDependency(
                    NonEmptyFormFieldDependency::create('addPageToMainMenu')
                        ->fieldId('addPageToMainMenu')
                ),
        ];
    }

    protected function getContentsTab(): TabFormContainer|TabTabMenuFormContainer
    {
        if ($this->isMultilingual === 0 && $this->pageType !== 'system') {
            return TabFormContainer::create('contentsTab')
                ->label('wcf.acp.page.contents')
                ->appendChildren($this->getContentNodes(null));
        }

        $tabMenu = TabTabMenuFormContainer::create('contentsTab')
            ->label('wcf.acp.page.contents');
        foreach (LanguageFactory::getInstance()->getLanguages() as $language) {
            $tabMenu->appendChild(
                TabFormContainer::create('language' . $this->getFieldSuffix($language))
                    ->label(HtmlString::fromText($language->languageName))
                    ->appendChildren($this->getContentNodes($language))
            );
        }

        return $tabMenu;
    }

    /**
     * Returns the form nodes for the content in the given language. Pass `null`
     * for the monolingual content.
     *
     * @return list<IFormChildNode>
     */
    protected function getContentNodes(?Language $language): array
    {
        $languageID = $language?->languageID;
        $suffix = $this->getFieldSuffix($language);

        $container = FormContainer::create('contentSection' . $suffix)
            ->appendChildren([
                TitleFormField::create('title' . $suffix)
                    // Pages can dynamically generate their title based on a given
                    // id (e.g. `ArticlePage`).
                    ->required($this->pageType !== 'system' || $this->formObject->requireObjectID === 0)
                    ->maximumLength(255)
                    ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) use ($languageID) {
                        $builder->getPageContentBuilder($languageID)->setTitle((string)$field->getSaveValue());
                    })
                    ->loadValueCallback(function (Page $object, IFormField $field) use ($languageID) {
                        $field->value($this->getPageContent($object, $languageID)->title ?? '');
                    }),
                TextFormField::create('metaDescription' . $suffix)
                    ->label('wcf.acp.page.metaDescription')
                    ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) use ($languageID) {
                        $builder->getPageContentBuilder($languageID)->setMetaDescription((string)$field->getSaveValue());
                    })
                    ->loadValueCallback(function (Page $object, IFormField $field) use ($languageID) {
                        $field->value($this->getPageContent($object, $languageID)->metaDescription ?? '');
                    }),
            ]);

        if ($this->pageType === 'system') {
            return [$container];
        }

        if ($this->pageType === 'text') {
            return [$container, $this->getWysiwygContainer($language)];
        }

        $container->appendChild(
            SourceCodeFormField::create('content' . $suffix)
                ->label('wcf.acp.page.content')
                ->language($this->pageType === 'tpl' ? 'smartymixed' : 'htmlmixed')
                ->supportCmsToolbar()
                ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) use ($languageID) {
                    $builder->getPageContentBuilder($languageID)
                        ->setContent(StringUtil::trim((string)$field->getSaveValue()));
                })
                ->loadValueCallback(function (Page $object, IFormField $field) use ($languageID) {
                    $field->value($this->getPageContent($object, $languageID)->content ?? '');
                })
        );

        return [$container];
    }

    /**
     * Creates and configures the WYSIWYG container for the given language. Pass
     * `null` for the monolingual content.
     */
    protected function getWysiwygContainer(?Language $language): WysiwygFormContainer
    {
        $languageID = $language?->languageID;

        $container = WysiwygFormContainer::create('content' . $this->getFieldSuffix($language))
            ->label('wcf.acp.page.content')
            ->messageObjectType('com.woltlab.wcf.page.content')
            ->enablePreviewButton(false)
            ->autosaveId(\sprintf(
                'com.woltlab.wcf.page%s-%d-%d',
                $this->formAction === 'create' ? 'Add' : 'Edit',
                $this->formObject->pageID ?? 0,
                $languageID ?? 0
            ))
            ->lastEditTime($this->formObject->lastUpdateTime ?? 0);

        $container->getWysiwygField()
            ->censorship(false)
            ->supportCmsToolbar()
            ->saveValueCallback(static function (PageBuilder $builder, WysiwygFormField $field) use ($languageID) {
                $builder->getPageContentBuilder($languageID)->setHtmlInputProcessor($field->getHtmlInputProcessor());
            })
            ->loadValueCallback(function (Page $object, IFormField $field) use ($languageID) {
                $field->value($this->getPageContent($object, $languageID)->content ?? '');
            });

        return $container;
    }

    protected function getBoxesFormField(): MultipleSelectionFormField
    {
        $choices = $defaultValue = [];
        foreach ($this->getAvailableBoxes() as $box) {
            // The main menu is part of every page.
            if ($box->identifier === 'com.woltlab.wcf.MainMenu') {
                continue;
            }

            $label = StringUtil::encodeHTML($box->name);
            if ($box->isDisabled !== 0) {
                $label .= \sprintf(
                    ' <span class="jsTooltip" title="%s">%s</span>',
                    WCF::getLanguage()->get('wcf.acp.box.isDisabled'),
                    FontAwesomeIcon::fromValues('triangle-exclamation')->toHtml()
                );
            }

            $choices[$box->boxID] = HtmlString::fromSafeHtml($label);
            if ($box->visibleEverywhere !== 0) {
                $defaultValue[] = $box->boxID;
            }
        }

        return MultipleSelectionFormField::create('boxIDs')
            ->label('wcf.acp.page.boxes')
            ->description(
                $this->formObject !== null ? 'wcf.acp.page.boxOrder.pageEdit' : 'wcf.acp.page.boxOrder.pageAdd',
                ['page' => $this->formObject]
            )
            ->filterable()
            ->choices($choices)
            ->value($defaultValue)
            ->saveValueCallback(function (PageBuilder $builder, IFormField $field) {
                $boxIDs = \array_map(\intval(...), $field->getValue());

                $boxAssignments = [];
                foreach ($this->getAvailableBoxes() as $box) {
                    $isVisible = $box->identifier === 'com.woltlab.wcf.MainMenu'
                        || \in_array($box->boxID, $boxIDs, true);
                    if ($isVisible !== ($box->visibleEverywhere !== 0)) {
                        $boxAssignments[$box->boxID] = $isVisible;
                    }
                }

                $builder->setBoxAssignments($boxAssignments);
            })
            ->loadValueCallback(function (Page $object, IFormField $field) {
                $boxIDs = [];
                foreach ($this->getAvailableBoxes() as $box) {
                    // An assignment inverts the default visibility of the box.
                    $isAssigned = \in_array($box->boxID, $object->getBoxIDs(), true);
                    if (
                        $box->identifier !== 'com.woltlab.wcf.MainMenu'
                        && $isAssigned !== ($box->visibleEverywhere !== 0)
                    ) {
                        $boxIDs[] = $box->boxID;
                    }
                }

                $field->value($boxIDs);
            });
    }

    /**
     * @return array<int, Box>
     */
    private function getAvailableBoxes(): array
    {
        if (!isset($this->availableBoxes)) {
            $boxList = new BoxList();
            $boxList->sqlOrderBy = 'box.name';
            $boxList->readObjects();
            $this->availableBoxes = $boxList->getObjects();
        }

        return $this->availableBoxes;
    }

    protected function getAclFormField(): SimpleAclFormField
    {
        return SimpleAclFormField::create('acl')
            ->supportInvertedPermissions()
            ->saveValueCallback(static function (PageBuilder $builder, IFormField $field) {
                $value = $field->getValue();
                if (!\is_array($value)) {
                    return;
                }

                $builder->setAclValues(
                    [
                        'allowAll' => (bool)($value['allowAll'] ?? true),
                        'user' => \array_values(\array_map(\intval(...), $value['user'] ?? [])),
                        'group' => \array_values(\array_map(\intval(...), $value['group'] ?? [])),
                    ],
                    $value['invertPermissions'] ?? false
                );
            })
            ->loadValueCallback(static function (Page $object, IFormField $field) {
                $field->value([
                    ...SimpleAclHandler::getInstance()->getValues('com.woltlab.wcf.page', $object->pageID),
                    'invertPermissions' => $object->invertPermissions !== 0,
                ]);
            });
    }

    /**
     * Returns the languages of the page's contents, `null` represents the
     * monolingual content.
     *
     * @return list<?Language>
     */
    protected function getContentLanguages(): array
    {
        if ($this->isMultilingual !== 0) {
            return \array_values(LanguageFactory::getInstance()->getLanguages());
        }

        return [null];
    }

    protected function getFieldSuffix(?Language $language): string
    {
        return $language !== null ? "_{$language->languageCode}" : '';
    }

    /**
     * Returns the page content for the given language or `null` if it does not
     * exist. Pass `null` for the monolingual content.
     */
    protected function getPageContent(Page $object, ?int $languageID): ?PageContent
    {
        return $object->getPageContents()[$languageID ?? 0] ?? null;
    }

    #[\Override]
    public function readData(): void
    {
        if ($this->presetPage !== null && $_POST === []) {
            $this->form->formMode(IFormDocument::FORM_MODE_CREATE);
            $this->form->updatedObject($this->presetPage);
        }

        parent::readData();
    }

    #[\Override]
    protected function setFormAction(): void
    {
        $this->form->action(LinkHandler::getInstance()->getControllerLink(self::class, [
            'pageType' => $this->pageType,
            'isMultilingual' => $this->isMultilingual,
        ]));
    }

    #[\Override]
    protected function getDatabaseObjectBuilder(): PageBuilder
    {
        return PageBuilder::forCreate()
            ->setGenericIdentifier()
            ->setPageType($this->pageType)
            ->setIsMultilingual($this->isMultilingual !== 0)
            ->setPackageID(1)
            ->setLastUpdateTime(\TIME_NOW);
    }

    #[\Override]
    protected function getCommand(DatabaseObjectBuilder $builder): callable
    {
        if ($this->formObject !== null) {
            return new UpdatePage($builder);
        }

        return function () use ($builder) {
            $page = new CreatePage($builder)();

            if ((bool)$this->form->getFormField('addPageToMainMenu')?->getSaveValue()) {
                $this->createMenuItem($page);
            }

            return $page;
        };
    }

    /**
     * Adds the page to the main menu, placing it behind the existing menu items.
     */
    private function createMenuItem(Page $page): void
    {
        $menuID = MenuCache::getInstance()->getMainMenuID();
        $parentItemID = $this->form->getFormField('parentMenuItemID')?->getSaveValue();
        $parentItemID = $parentItemID !== null ? (int)$parentItemID : null;

        $sql = "SELECT  COALESCE(MAX(showOrder), 0)
                FROM    wcf1_menu_item
                WHERE   menuID = ?
                    AND parentItemID <=> ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$menuID, $parentItemID]);
        $showOrder = $statement->fetchSingleColumn() + 1;

        $parameters = [
            'data' => [
                'isDisabled' => $page->isDisabled,
                'title' => '',
                'pageID' => $page->pageID,
                'menuID' => $menuID,
                'parentItemID' => $parentItemID,
                'showOrder' => $showOrder,
                'identifier' => '',
                'packageID' => 1,
            ],
        ];
        if ($page->isMultilingual !== 0) {
            $parameters['title_i18n'] = \array_map(
                static fn(PageContent $pageContent) => $pageContent->title,
                $page->getPageContents()
            );
        } else {
            $parameters['data']['title'] = $this->getPageContent($page, null)->title;
        }

        new MenuItemAction([], 'create', $parameters)->executeAction();
    }
}
