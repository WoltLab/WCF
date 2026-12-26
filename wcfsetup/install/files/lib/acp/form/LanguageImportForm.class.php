<?php

namespace wcf\acp\form;

use wcf\data\language\Language;
use wcf\data\language\LanguageEditor;
use wcf\event\language\LanguageImported;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\system\cache\CacheHandler;
use wcf\system\event\EventHandler;
use wcf\system\exception\SystemException;
use wcf\system\exception\UserInputException;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\form\builder\field\UploadFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\language\LanguageFactory;
use wcf\util\XML;

/**
 * Shows the language import form.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
final class LanguageImportForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.language.import';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.language.canManageLanguage'];

    public ?LanguageEditor $language = null;

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->appendChild(
            FormContainer::create('general')
                ->appendChildren([
                    UploadFormField::create('languageUpload')
                        ->label('wcf.acp.language.import.source.upload')
                        ->required()
                        ->maximum(1)
                        ->setAcceptableFiles(['.xml'])
                        ->setAllowedFileExtensions(['xml']),
                    SelectFormField::create('sourceLanguageID')
                        ->label('wcf.acp.language.add.source')
                        ->description('wcf.acp.language.add.source.description')
                        ->choices(\array_map(
                            static fn(Language $language) => \sprintf(
                                '%s (%s)',
                                $language->languageName,
                                $language->languageCode
                            ),
                            LanguageFactory::getInstance()->getLanguages()
                        ))
                        ->value(LanguageFactory::getInstance()->getDefaultLanguageID())
                        ->required(),
                ])
        );
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        $uploadField = $this->form->getFormField('languageUpload');
        \assert($uploadField instanceof UploadFormField);
        $file = \array_values($uploadField->getValue())[0];

        $sourceLanguage = LanguageFactory::getInstance()->getLanguage(
            (int)$this->form->getFormField('sourceLanguageID')->getValue()
        );
        \assert($sourceLanguage !== null);

        try {
            $xml = new XML();
            $xml->load($file->getLocation());

            $this->language = LanguageEditor::importLocalization($xml, $sourceLanguage);

            // `LanguageFactory` does not know a language that was created by the import.
            if (LanguageFactory::getInstance()->getLanguage($this->language->languageID) === null) {
                LanguageEditor::copyLanguageContent($sourceLanguage->languageID, $this->language->languageID);
            }
        } catch (SystemException | \InvalidArgumentException $e) {
            $uploadField->addValidationError(new FormFieldValidationError(
                'importFailed',
                'wcf.acp.language.import.error',
                ['message' => $e->getMessage()]
            ));

            throw new UserInputException('languageUpload', 'importFailed');
        }

        LanguageFactory::getInstance()->clearCache();
        LanguageFactory::getInstance()->deleteLanguageCache();

        EventHandler::getInstance()->fire(new LanguageImported(new Language($this->language->languageID)));

        // The localized values synchronized for the language are part of cached objects.
        CacheHandler::getInstance()->flushAll();

        @\unlink($file->getLocation());

        $this->saved();
    }
}
