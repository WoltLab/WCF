<?php

namespace wcf\form;

use wcf\data\contact\option\ContactOption;
use wcf\data\contact\option\ContactOptionList;
use wcf\data\contact\recipient\ContactRecipient;
use wcf\data\contact\recipient\ContactRecipientList;
use wcf\data\file\FileList;
use wcf\event\page\ContactFormSpamChecking;
use wcf\command\contact\form\SubmitContactForm;
use wcf\command\file\DeleteFiles;
use wcf\system\event\EventHandler;
use wcf\system\exception\NamedUserException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\flood\FloodControl;
use wcf\system\form\builder\field\CaptchaFormField;
use wcf\system\form\builder\field\EmailFormField;
use wcf\system\form\builder\field\FileProcessorFormField;
use wcf\system\form\builder\field\ICensorshipFormField;
use wcf\system\form\builder\field\IFormField;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;
use wcf\util\HeaderUtil;
use wcf\util\HtmlString;
use wcf\util\UserUtil;

/**
 * Customizable contact form with selectable recipients.
 *
 * @author      Marcel Werk
 * @copyright   2001-2025 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
class ContactForm extends AbstractFormBuilderForm
{
    private const ALLOWED_MAILS_PER_10M = 2;

    /**
     * @inheritDoc
     */
    public $neededModules = ['MODULE_CONTACT_FORM'];

    #[\Override]
    protected function createForm()
    {
        parent::createForm();

        $this->form->appendChildren([
            TextFormField::create('name')
                ->label('wcf.contact.sender')
                ->required()
                ->censorship(WCF::getUser()->isGuest())
                ->immutable(!WCF::getUser()->isGuest())
                ->value(WCF::getUser()->username ?: ''),
            EmailFormField::create('email')
                ->label('wcf.user.email')
                ->required()
                ->immutable(!WCF::getUser()->isGuest())
                ->value(WCF::getUser()->email ?: ''),
            $this->getRecipientFormField(),
            ...$this->getOptionFormFields()
        ]);

        if (\CONTACT_FORM_ENABLE_ATTACHMENTS !== 0) {
            $this->form->appendChild($this->getFileUploadFormField());
        }

        if (WCF::getUser()->isGuest()) {
            $this->form->appendChild(
                CaptchaFormField::create()
                    ->objectType(\CAPTCHA_TYPE)
            );
        }
    }

    #[\Override]
    public function validate()
    {
        $requests = FloodControl::getInstance()->countContent(
            'com.woltlab.wcf.contactForm',
            new \DateInterval('PT10M')
        );
        if ($requests['count'] >= self::ALLOWED_MAILS_PER_10M) {
            throw new NamedUserException(HtmlString::fromSafeHtml(
                WCF::getLanguage()->getDynamicVariable('wcf.page.error.flood')
            ));
        }

        parent::validate();
    }

    #[\Override]
    public function save()
    {
        AbstractForm::save();

        $formData = $this->form->getData();
        $data = $formData['data'];

        $availableRecipients = $this->getAvailableRecipients();
        if (\count($availableRecipients) > 1) {
            $recipient = $availableRecipients[$data['recipientID']];
        } else {
            $recipient = \reset($availableRecipients);
        }

        $optionValues = [];
        foreach ($this->getAvailableOptions() as $option) {
            $key = 'option' . $option->optionID;

            if (\array_key_exists($key, $formData['data'])) {
                $optionValues[$option->optionID] =
                    $formData['data'][$key] !== null
                    ? $option->getFormOption()->serializeValue($formData['data'][$key])
                    : null;
            } else if (\array_key_exists($key, $formData)) {
                // multi-select fields place value at top-level via custom processor, see MultipleSelectionFormField::populate
                $optionValues[$option->optionID] =
                    $formData[$key] !== null
                    ? $option->getFormOption()->serializeValue($formData[$key])
                    : null;
            }
        }

        $fileIDs = $formData['attachments'] ?? [];

        $this->handleSpamCheck(
            $data['email'],
            $optionValues,
            $fileIDs
        );

        new SubmitContactForm(
            $recipient,
            $data['name'],
            $data['email'],
            $optionValues,
            $fileIDs,
            WCF::getUser()->isGuest() ? null : WCF::getUser()
        )();

        $this->saved();

        FloodControl::getInstance()->registerContent('com.woltlab.wcf.contactForm');

        HeaderUtil::delayedRedirect(
            LinkHandler::getInstance()->getLink(),
            WCF::getLanguage()->getDynamicVariable('wcf.contact.success')
        );

        exit;
    }

    /**
     * @param array<int, mixed> $optionValues
     * @param list<int> $fileIDs
     */
    private function handleSpamCheck(string $email, array $optionValues, array $fileIDs): void
    {
        $messages = [];
        foreach ($this->getAvailableOptions() as $option) {
            $value = $optionValues[$option->optionID] ?? null;
            // Options without a value are not relevant for the spam check. `'0'` is
            // the serialized representation of an unset value for options like
            // ratings or checkboxes.
            if ($value === null || $value === '' || $value === '0') {
                continue;
            }

            if (!\in_array($option->optionType, [
                'text',
                'textarea'
            ], true)) {
                continue;
            }

            $messages[] = $value;
        }

        $spamCheckEvent = new ContactFormSpamChecking(
            $email,
            UserUtil::getIpAddress(),
            $messages,
        );
        EventHandler::getInstance()->fire($spamCheckEvent);
        if ($spamCheckEvent->defaultPrevented()) {
            // The files were already released when the form data was collected,
            // and a rejected message must not leave anything behind.
            $this->deleteFiles($fileIDs);

            // Resets the solved captcha, otherwise a resubmit would skip it.
            $this->form->cleanup();

            throw new PermissionDeniedException();
        }
    }

    /**
     * @param list<int> $fileIDs
     */
    private function deleteFiles(array $fileIDs): void
    {
        if ($fileIDs === []) {
            return;
        }

        $fileList = new FileList();
        $fileList->setObjectIDs($fileIDs);
        $fileList->readObjects();
        $files = \array_values($fileList->getObjects());

        if ($files !== []) {
            new DeleteFiles($files)();
        }
    }

    protected function getRecipientFormField(): SelectFormField
    {
        $recipients = $this->getAvailableRecipients();
        if ($recipients === []) {
            throw new \BadMethodCallException('Contact form has no available recipients.');
        }

        $options = \array_map(
            static fn(ContactRecipient $recipient) => $recipient->getName(),
            $recipients
        );

        return SelectFormField::create('recipientID')
            ->label('wcf.contact.recipientID')
            ->required()
            ->choices($options)
            ->available(\count($recipients) > 1);
    }

    /**
     * @return array<int, ContactRecipient>
     */
    protected function getAvailableRecipients(): array
    {
        $recipientList = new ContactRecipientList();
        $recipientList->getConditionBuilder()->add("contact_recipient.isDisabled = ?", [0]);
        $recipientList->readObjects();

        return $recipientList->getObjects();
    }

    /**
     * @return array<int, ContactOption>
     */
    protected function getAvailableOptions(): array
    {
        $optionList = new ContactOptionList();
        $optionList->getConditionBuilder()->add("contact_option.isDisabled = ?", [0]);
        $optionList->readObjects();

        return $optionList->getObjects();
    }

    /**
     * @return IFormField[]
     */
    protected function getOptionFormFields(): array
    {
        $formFields = [];

        foreach ($this->getAvailableOptions() as $option) {
            $formField = $option->getFormOption()->getFormField(
                'option' . $option->optionID,
                $option->getConfiguration()
            );
            $formField->label(HtmlString::fromText($option->getTitle()));
            $formField->description(HtmlString::fromText($option->getDescription()));

            if ((bool)($option->getConfiguration()['required'] ?? false)) {
                $formField->required();
            }

            if ($formField instanceof ICensorshipFormField) {
                $formField->censorship();
            }

            $formFields[] = $formField;
        }

        return $formFields;
    }

    protected function getFileUploadFormField(): FileProcessorFormField
    {
        return FileProcessorFormField::create('attachments')
            ->objectType('com.woltlab.wcf.contact.form')
            ->label('wcf.contact.attachments')
            ->description('wcf.upload.multiple.limits', [
                'maximumCount' => WCF::getSession()->getPermission('user.contactForm.attachment.maxCount'),
                'maximumSize' => WCF::getSession()->getPermission('user.contactForm.attachment.maxSize'),
                'allowedFileExtensions' => \explode(
                    "\n",
                    WCF::getSession()->getPermission('user.contactForm.attachment.allowedExtensions')
                ),
            ]);
    }
}
