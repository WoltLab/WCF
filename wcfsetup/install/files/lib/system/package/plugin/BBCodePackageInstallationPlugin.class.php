<?php

namespace wcf\system\package\plugin;

use wcf\data\bbcode\BBCode;
use wcf\data\bbcode\BBCodeBuilder;
use wcf\data\bbcode\BBCodeList;
use wcf\data\package\PackageCache;
use wcf\system\bbcode\IBBCode;
use wcf\system\cache\builder\BBCodeCacheBuilder;
use wcf\system\devtools\pip\IDevtoolsPipEntryList;
use wcf\system\devtools\pip\IGuiPackageInstallationPlugin;
use wcf\system\devtools\pip\TXmlGuiPackageInstallationPlugin;
use wcf\system\exception\SystemException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\data\processor\VoidFormDataProcessor;
use wcf\system\form\builder\field\bbcode\BBCodeAttributesFormField;
use wcf\system\form\builder\field\BooleanFormField;
use wcf\system\form\builder\field\ClassNameFormField;
use wcf\system\form\builder\field\dependency\NonEmptyFormFieldDependency;
use wcf\system\form\builder\field\dependency\ValueFormFieldDependency;
use wcf\system\form\builder\field\IconFormField;
use wcf\system\form\builder\field\RadioButtonFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\field\validation\FormFieldValidatorUtil;
use wcf\system\form\builder\IFormDocument;
use wcf\system\l10n\L10nLanguageItemSync;
use wcf\system\l10n\L10nStorage;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Installs, updates and deletes bbcodes.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class BBCodePackageInstallationPlugin extends AbstractXMLPackageInstallationPlugin implements
    IGuiPackageInstallationPlugin,
    IUniqueNameXMLPackageInstallationPlugin
{
    use TXmlGuiPackageInstallationPlugin;

    /**
     * @inheritDoc
     */
    public $tableName = 'bbcode';

    /**
     * @inheritDoc
     */
    public $tagName = 'bbcode';

    private bool $hasLanguageItems = false;

    #[\Override]
    protected function handleDelete(array $items)
    {
        $bbcodeList = new BBCodeList();
        $bbcodeList->getConditionBuilder()->add(
            'bbcodeTag IN (?)',
            [\array_map(static fn(array $item) => $item['attributes']['name'], $items)]
        );
        $bbcodeList->getConditionBuilder()->add('packageID = ?', [$this->installation->getPackageID()]);
        $bbcodeList->readObjectIDs();

        if ($bbcodeList->getObjectIDs() !== []) {
            BBCodeBuilder::deleteAll($bbcodeList->getObjectIDs());
            BBCodeCacheBuilder::getInstance()->reset();
        }
    }

    #[\Override]
    protected function getElement(\DOMXPath $xpath, array &$elements, \DOMElement $element)
    {
        $nodeValue = $element->nodeValue;

        // read pages
        if ($element->tagName === 'attributes') {
            $nodeValue = [];

            $attributes = $xpath->query('child::*', $element);
            /** @var \DOMElement $attribute */
            foreach ($attributes as $attribute) {
                $attributeNo = $attribute->getAttribute('name');
                $nodeValue[$attributeNo] = [];

                $attributeValues = $xpath->query('child::*', $attribute);
                foreach ($attributeValues as $attributeValue) {
                    \assert($attributeValue instanceof \DOMElement);
                    $nodeValue[$attributeNo][$attributeValue->tagName] = $attributeValue->nodeValue;
                }
            }
        } elseif ($element->tagName === 'wysiwygicon') {
            $nodeValue = $this->getIconValue($element);
        }

        $elements[$element->tagName] = $nodeValue;
    }

    /**
     * Returns the path of the image or the string representation of the
     * Font Awesome icon.
     */
    private function getIconValue(\DOMElement $element): string
    {
        $icon = $element->nodeValue;
        if ($icon === '' || $this->isIconPath($icon)) {
            return $icon;
        }

        return \sprintf(
            '%s;%s',
            $icon,
            $element->getAttribute('solid') === 'true' ? 'true' : 'false'
        );
    }

    private function isIconPath(string $icon): bool
    {
        return \str_contains($icon, '.');
    }

    #[\Override]
    protected function prepareImport(array $data)
    {
        $data = [
            'bbcodeTag' => \mb_strtolower(StringUtil::trim($data['attributes']['name'])),
            'htmlOpen' => !empty($data['elements']['htmlopen']) ? $data['elements']['htmlopen'] : '',
            'htmlClose' => !empty($data['elements']['htmlclose']) ? $data['elements']['htmlclose'] : '',
            'wysiwygIcon' => !empty($data['elements']['wysiwygicon']) ? $data['elements']['wysiwygicon'] : '',
            'attributes' => $data['elements']['attributes'] ?? [],
            'className' => !empty($data['elements']['classname']) ? $data['elements']['classname'] : '',
            'isBlockElement' => !empty($data['elements']['isBlockElement']) ? 1 : 0,
            'isSourceCode' => !empty($data['elements']['sourcecode']) ? 1 : 0,
            'buttonLabel' => $data['elements']['buttonlabel'] ?? '',
            'originIsSystem' => 1,
        ];

        if ($data['wysiwygIcon'] !== '' && $data['buttonLabel'] !== '') {
            $data['showButton'] = 1;
        }

        return $data;
    }

    #[\Override]
    public function getNameByData(array $data): string
    {
        return $data['bbcodeTag'];
    }

    #[\Override]
    protected function validateImport(array $data)
    {
        // check if bbcode tag already exists
        $sqlData = $this->findExistingItem($data);
        $statement = WCF::getDB()->prepare($sqlData['sql']);
        $statement->execute($sqlData['parameters']);
        $row = $statement->fetchArray();
        if ($row !== false && $row['packageID'] !== $this->installation->getPackageID()) {
            $package = PackageCache::getInstance()->getPackage($row['packageID']);
            throw new SystemException("BBCode '" . $data['bbcodeTag'] . "' is already provided by '" . $package . "' ('" . $package->package . "').");
        }
    }

    /**
     * @return mixed[]
     */
    #[\Override]
    protected function findExistingItem(array $data)
    {
        $sql = "SELECT  *
                FROM    wcf1_" . $this->tableName . "
                WHERE   bbcodeTag = ?";
        $parameters = [$data['bbcodeTag']];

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
    protected function import(array $row, array $data): BBCode
    {
        $languageItem = null;
        if ($row === []) {
            $this->prepareCreate($data);

            $builder = BBCodeBuilder::forCreate()
                ->setPackageID($data['packageID'])
                ->setWysiwygIcon($data['wysiwygIcon'])
                ->setShowButton((bool)($data['showButton'] ?? false));

            if ($this->isLanguageItem($data['buttonLabel'])) {
                $languageItem = $data['buttonLabel'];
                $builder->setL10nIdentifier($languageItem);
            } elseif ($data['buttonLabel'] !== '') {
                $builder->setButtonLabel([
                    L10nStorage::MONOLINGUAL => BBCode::getL10nDefinition()->truncateValue(
                        'buttonLabel',
                        $data['buttonLabel']
                    ),
                ]);
            }
        } else {
            // The values controlling the editor button may have been changed
            // by the administrator and are never updated.
            $builder = BBCodeBuilder::forUpdate(new BBCode(null, $row));
        }

        $builder
            ->setBbcodeTag($data['bbcodeTag'])
            ->setHtmlOpen($data['htmlOpen'])
            ->setHtmlClose($data['htmlClose'])
            ->setClassName($data['className'])
            ->setIsBlockElement((bool)$data['isBlockElement'])
            ->setIsSourceCode((bool)$data['isSourceCode'])
            ->setOriginIsSystem(true)
            ->setAttributes(\array_map(
                static fn(array $attribute) => [
                    'attributeHtml' => $attribute['html'] ?? '',
                    'validationPattern' => $attribute['validationpattern'] ?? '',
                    'required' => (bool)($attribute['required'] ?? false),
                    'useText' => (bool)($attribute['usetext'] ?? false),
                ],
                $data['attributes']
            ));

        if ($builder->isUpdate()) {
            return $builder->update();
        }

        $bbcode = $builder->create();

        if ($languageItem !== null) {
            $this->hasLanguageItems = true;

            // The phrase may be missing until the `language` PIP has been
            // executed. The pristine value is replaced once the phrase exists.
            new L10nStorage(BBCode::getL10nDefinition())->syncValues($bbcode->bbcodeID, [
                'buttonLabel' => [L10nStorage::MONOLINGUAL => $languageItem],
            ]);
        }

        return $bbcode;
    }

    /**
     * Returns `true` if the label is the name of a language variable, which
     * consists of at least three segments that are separated by dots.
     */
    private function isLanguageItem(string $label): bool
    {
        return \preg_match('~^[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+){2,}$~D', $label) === 1;
    }

    #[\Override]
    protected function postImport()
    {
        if ($this->hasLanguageItems) {
            L10nLanguageItemSync::sync(BBCode::getL10nDefinition());
        }

        BBCodeCacheBuilder::getInstance()->reset();
    }

    #[\Override]
    public static function getDefaultFilename(): string
    {
        return 'bbcode.xml';
    }

    #[\Override]
    public static function getSyncDependencies()
    {
        return [];
    }

    /**
     * @since   5.2
     */
    #[\Override]
    protected function fetchElementData(\DOMElement $element, bool $saveData)
    {
        $data = [
            'attributes' => [],
            'bbcodeTag' => $element->getAttribute('name'),
            'packageID' => $this->installation->getPackage()->packageID,
            'originIsSystem' => 1,
        ];

        $optionalElements = [
            'buttonLabel' => 'buttonlabel',
            'className' => 'classname',
            'htmlClose' => 'htmlclose',
            'htmlOpen' => 'htmlopen',
            'isBlockElement' => 'isBlockElement',
            'isSourceCode' => 'sourcecode',
        ];
        foreach ($optionalElements as $arrayKey => $elementName) {
            $child = $element->getElementsByTagName($elementName)->item(0);
            if ($child !== null) {
                $data[$arrayKey] = $child->nodeValue;
            } elseif ($saveData) {
                if (\substr($arrayKey, 0, 2) === 'is') {
                    $data[$arrayKey] = 0;
                } else {
                    $data[$arrayKey] = '';
                }
            }
        }

        $iconElement = $element->getElementsByTagName('wysiwygicon')->item(0);
        $icon = $iconElement !== null ? $this->getIconValue($iconElement) : '';
        if ($saveData) {
            $data['wysiwygIcon'] = $icon;
        } elseif ($icon !== '') {
            // Both icon fields share the same object property, the value must
            // only be assigned to the field that matches the type of the icon.
            if ($this->isIconPath($icon)) {
                $data['iconType'] = 'filePath';
                $data['iconPath'] = $icon;
            } else {
                $data['iconType'] = 'fontAwesome';
                $data['fontAwesomeIcon'] = $icon;
            }
        }

        if ($icon !== '' && ($data['buttonLabel'] ?? '') !== '') {
            $data['showButton'] = 1;
        } elseif ($saveData) {
            $data['showButton'] = 0;
        }

        // attributes
        $attributes = $element->getElementsByTagName('attributes')->item(0);
        if ($attributes !== null) {
            $optionalAttributeElements = [
                'html' => $saveData ? 'html' : 'attributeHtml',
                'required' => 'required',
                'usetext' => $saveData ? 'usetext' : 'useText',
                'validationpattern' => $saveData ? 'validationpattern' : 'validationPattern',
            ];

            /** @var \DOMElement $attribute */
            foreach ($attributes->childNodes as $attribute) {
                $attributeData = [];

                foreach ($optionalAttributeElements as $elementName => $arrayIndex) {
                    $child = $attribute->getElementsByTagName($elementName)->item(0);
                    if ($child !== null) {
                        $attributeData[$arrayIndex] = $child->nodeValue;
                    } elseif ($saveData) {
                        if ($elementName === 'required' || $elementName === 'usetext') {
                            $attributeData[$arrayIndex] = 0;
                        } else {
                            $attributeData[$arrayIndex] = '';
                        }
                    }
                }

                $data['attributes'][] = $attributeData;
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
        return $element->getAttribute('name');
    }

    /**
     * @return string
     * @since   5.2
     */
    protected function getXsdFilename()
    {
        return 'bbcode';
    }

    /**
     * @return void
     * @since   5.2
     */
    #[\Override]
    protected function addFormFields(IFormDocument $form)
    {
        /** @var FormContainer $dataContainer */
        $dataContainer = $form->getNodeById('data');

        // shared validators
        $htmlValidator = new FormFieldValidator('format', static function (TextFormField $formField) {
            $value = $formField->getValue();
            if ($value !== null && $value !== '') {
                if (\in_array(\substr($formField->getValue(), 0, 1), ['<', '>'], true)) {
                    $formField->addValidationError(
                        new FormFieldValidationError(
                            'leadingBracket',
                            'wcf.acp.pip.bbcode.htmlOpen.error.leadingBracket'
                        )
                    );
                } elseif (\in_array(\substr($formField->getValue(), -1, 1), ['<', '>'], true)) {
                    $formField->addValidationError(
                        new FormFieldValidationError(
                            'trailingBracket',
                            'wcf.acp.pip.bbcode.htmlOpen.error.trailingBracket'
                        )
                    );
                }
            }
        });

        // add fields
        $dataContainer->appendChildren([
            TextFormField::create('bbcodeTag')
                ->objectProperty('name')
                ->label('wcf.acp.pip.bbcode.bbcodeTag')
                ->description('wcf.acp.pip.bbcode.bbcodeTag.description')
                ->required()
                ->maximumLength(191)
                ->addValidator(FormFieldValidatorUtil::getRegularExpressionValidator(
                    '[a-z0-9]+',
                    'wcf.acp.pip.bbcode.bbcodeTag'
                ))
                ->addValidator(new FormFieldValidator('allNone', static function (TextFormField $formField) {
                    if ($formField->getValue() === 'all' || $formField->getValue() === 'none') {
                        $formField->addValidationError(
                            new FormFieldValidationError(
                                'allNone',
                                'wcf.acp.pip.bbcode.bbcodeTag.error.allNone'
                            )
                        );
                    }
                }))
                ->addValidator(new FormFieldValidator('uniqueness', function (TextFormField $formField) {
                    if (
                        $formField->getDocument()->getFormMode() === IFormDocument::FORM_MODE_CREATE
                        || $this->editedEntry->getAttribute('name') !== $formField->getValue()
                    ) {
                        $providerList = new BBCodeList();
                        $providerList->getConditionBuilder()->add('bbcodeTag = ?', [$formField->getValue()]);

                        if ($providerList->countObjects() > 0) {
                            $formField->addValidationError(
                                new FormFieldValidationError(
                                    'notUnique',
                                    'wcf.acp.pip.bbcode.bbcodeTag.error.notUnique'
                                )
                            );
                        }
                    }
                })),

            TextFormField::create('htmlOpen')
                ->objectProperty('htmlopen')
                ->label('wcf.acp.pip.bbcode.htmlOpen')
                ->description('wcf.acp.pip.bbcode.htmlOpen.description')
                ->maximumLength(255)
                ->addValidator($htmlValidator),

            TextFormField::create('htmlClose')
                ->objectProperty('htmlclose')
                ->label('wcf.acp.pip.bbcode.htmlClose')
                ->description('wcf.acp.pip.bbcode.htmlClose.description')
                ->maximumLength(255)
                // note: the language items for the opening tag are reused
                ->addValidator($htmlValidator),

            BooleanFormField::create('isBlockElement')
                ->label('wcf.acp.pip.bbcode.isBlockElement')
                ->description('wcf.acp.pip.bbcode.isBlockElement.description'),

            BooleanFormField::create('isSourceCode')
                ->objectProperty('sourcecode')
                ->label('wcf.acp.pip.bbcode.isSourceCode')
                ->description('wcf.acp.pip.bbcode.isSourceCode.description'),

            ClassNameFormField::create()
                ->objectProperty('classname')
                ->implementedInterface(IBBCode::class),

            BooleanFormField::create('showButton')
                ->objectProperty('showbutton')
                ->label('wcf.acp.pip.bbcode.showButton')
                ->description('wcf.acp.pip.bbcode.showButton.description'),

            TextFormField::create('buttonLabel')
                ->objectProperty('buttonlabel')
                ->label('wcf.acp.pip.bbcode.buttonLabel')
                ->description('wcf.acp.pip.bbcode.buttonLabel.description')
                ->required()
                ->maximumLength(255)
                ->addDependency(
                    NonEmptyFormFieldDependency::create('showButton')
                        ->fieldId('showButton')
                ),

            RadioButtonFormField::create('iconType')
                ->label('wcf.acp.pip.bbcode.iconType')
                ->addClass('floated')
                ->phraseChoices([
                    'filePath' => 'wcf.acp.pip.bbcode.iconType.filePath',
                    'fontAwesome' => 'wcf.acp.pip.bbcode.iconType.fontAwesome',
                ])
                ->required()
                ->value('fontAwesome')
                ->addDependency(
                    NonEmptyFormFieldDependency::create('showButton')
                        ->fieldId('showButton')
                ),

            TextFormField::create('iconPath')
                ->objectProperty('wysiwygicon')
                ->label('wcf.acp.pip.bbcode.iconPath')
                ->description(
                    'wcf.acp.pip.bbcode.iconPath.description',
                    ['path' => \WCF_DIR . 'icon/']
                )
                ->required()
                ->maximumLength(255)
                ->addValidator(new FormFieldValidator('fileExists', static function (TextFormField $formField) {
                    if (!\file_exists(\WCF_DIR . 'icon/' . $formField->getValue())) {
                        $formField->addValidationError(
                            new FormFieldValidationError(
                                'fileDoesNotExist',
                                'wcf.acp.pip.bbcode.iconPath.error.fileDoesNotExist'
                            )
                        );
                    }
                }))
                ->addDependency(
                    ValueFormFieldDependency::create('iconType')
                        ->fieldId('iconType')
                        ->values(['filePath'])
                ),

            IconFormField::create('fontAwesomeIcon')
                ->objectProperty('wysiwygicon')
                ->label('wcf.acp.pip.bbcode.wysiwygIcon')
                ->required()
                ->addDependency(
                    ValueFormFieldDependency::create('iconType')
                        ->fieldId('iconType')
                        ->values(['fontAwesome'])
                ),
        ]);

        $form->appendChild(
            FormContainer::create('bbcodeAttributes')
                ->attribute('data-ignore-dependencies', '1')
                ->label('wcf.acp.pip.bbcode.attributes')
                ->appendChild(
                    BBCodeAttributesFormField::create()
                )
        );

        // discard the `iconType` value as it is only used to distinguish the two icon input fields
        $form->getDataHandler()->addProcessor(new VoidFormDataProcessor('iconType'));
    }

    /**
     * @return void
     * @since   5.2
     */
    #[\Override]
    protected function setEntryListKeys(IDevtoolsPipEntryList $entryList)
    {
        $entryList->setKeys([
            'bbcodeTag' => 'wcf.acp.pip.bbcode.bbcodeTag',
            'htmlOpen' => 'wcf.acp.pip.bbcode.htmlOpen',
            'className' => 'wcf.form.field.className',
        ]);
    }

    /**
     * @return \DOMElement
     * @since   5.2
     */
    #[\Override]
    protected function prepareXmlElement(\DOMDocument $document, IFormDocument $form)
    {
        $data = $form->getData()['data'];

        $bbcode = $document->createElement($this->tagName);
        $bbcode->setAttribute('name', $data['name']);

        $this->appendElementChildren(
            $bbcode,
            [
                'classname' => '',
                'htmlopen' => [
                    'cdata' => true,
                    'defaultValue' => '',
                ],
                'htmlclose' => [
                    'cdata' => true,
                    'defaultValue' => '',
                ],
                'isBlockElement' => 0,
                'sourcecode' => 0,
                'buttonlabel' => '',
                'wysiwygicon' => '',
            ],
            $form
        );

        $icon = $bbcode->getElementsByTagName('wysiwygicon')->item(0);
        if ($icon !== null && !$this->isIconPath($icon->textContent)) {
            [$name, $solid] = \explode(';', $icon->textContent, 2);
            if ($solid === 'true') {
                $icon->setAttribute('solid', 'true');
            }

            $icon->textContent = $name;
        }

        if (!empty($data['attributes'])) {
            $attributes = $document->createElement('attributes');
            $bbcode->appendChild($attributes);

            foreach ($data['attributes'] as $attributeNumber => $attributeData) {
                $attribute = $document->createElement('attribute');
                $attribute->setAttribute('name', (string)$attributeNumber);

                if (!empty($attributeData['attributeHtml'])) {
                    $html = $document->createElement('html');
                    $html->appendChild($document->createCDATASection($attributeData['attributeHtml']));
                    $attribute->appendChild($html);
                }
                if (!empty($attributeData['validationPattern'])) {
                    $validationpattern = $document->createElement('validationpattern');
                    $validationpattern->appendChild($document->createCDATASection($attributeData['validationPattern']));
                    $attribute->appendChild($validationpattern);
                }
                if (!empty($attributeData['required'])) {
                    $attribute->appendChild($document->createElement('required', $attributeData['required']));
                }
                if (!empty($attributeData['useText'])) {
                    $attribute->appendChild($document->createElement('usetext', $attributeData['useText']));
                }

                $attributes->appendChild($attribute);
            }
        }

        return $bbcode;
    }
}
