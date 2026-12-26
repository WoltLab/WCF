<?php

namespace wcf\acp\form;

use wcf\command\application\SetApplicationDomain;
use wcf\command\application\SetLandingPage;
use wcf\data\application\Application;
use wcf\data\application\ApplicationList;
use wcf\data\page\Page;
use wcf\data\page\PageNode;
use wcf\data\page\PageNodeTree;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\system\application\ApplicationHandler;
use wcf\system\form\builder\container\FormContainer;
use wcf\system\form\builder\field\SelectFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\form\builder\field\validation\FormFieldValidator;
use wcf\system\form\builder\IFormDocument;
use wcf\system\WCF;
use wcf\util\FileUtil;
use wcf\util\HtmlString;

/**
 * Shows the application management form.
 *
 * @author      Alexander Ebert, Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
final class ApplicationManagementForm extends AbstractFormBuilderForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.application.management';

    /**
     * @inheritDoc
     */
    public $neededPermissions = ['admin.configuration.canManageApplication'];

    /**
     * @var Application[]
     */
    private array $applications;

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $this->form->formMode(IFormDocument::FORM_MODE_UPDATE);

        $applicationList = new ApplicationList();
        $applicationList->readObjects();
        $this->applications = $applicationList->getObjects();

        $this->form->appendChildren([
            $this->getDomainContainer(),
            $this->getLandingPageContainer(),
        ]);
    }

    private function getDomainContainer(): FormContainer
    {
        $core = ApplicationHandler::getInstance()->getWCF();

        return FormContainer::create('domain')
            ->label('wcf.acp.application.management.domain')
            ->available($this->canManageDomain())
            ->appendChildren([
                TextFormField::create('domainName')
                    ->label('wcf.acp.application.management.domainName')
                    ->description('wcf.acp.application.management.domainName.description')
                    ->maximumLength(255)
                    ->value($core->domainName)
                    ->required()
                    ->addValidator(new FormFieldValidator(
                        'domainName',
                        $this->validateDomainName(...)
                    )),
                TextFormField::create('cookieDomain')
                    ->label('wcf.acp.application.management.cookieDomain')
                    ->description('wcf.acp.application.management.cookieDomain.description')
                    ->maximumLength(255)
                    ->value($core->cookieDomain)
                    ->addValidator(new FormFieldValidator(
                        'cookieDomain',
                        $this->validateCookieDomain(...)
                    )),
            ]);
    }

    private function getLandingPageContainer(): FormContainer
    {
        $pageChoices = $this->getPageChoices();
        $defaultChoice = [
            'depth' => 0,
            'label' => HtmlString::fromSafeHtml(
                WCF::getLanguage()->get('wcf.acp.application.landingPage.default')
            ),
            'value' => 0,
        ];

        $container = FormContainer::create('landingPages')
            ->label('wcf.acp.application.landingPage');

        foreach ($this->applications as $application) {
            // The landing page of the Core is the fallback for all other apps.
            $isCore = $application->packageID === 1;

            $container->appendChild(
                SelectFormField::create($this->getLandingPageFieldID($application))
                    ->label(HtmlString::fromText($application->getPackage()->getName()))
                    ->description(HtmlString::fromText($application->getPageURL()))
                    ->choices($isCore ? $pageChoices : [$defaultChoice, ...$pageChoices], true)
                    // The stored page may have become ineligible in the meantime.
                    ->ignoreInvalidValues()
                    ->value($application->landingPageID ?? ($isCore ? null : 0))
                    ->required()
            );
        }

        return $container;
    }

    /**
     * @return list<array{depth: int, label: string, value: int}>
     */
    private function getPageChoices(): array
    {
        $choices = [];
        foreach (new PageNodeTree()->getNodeList() as $page) {
            \assert($page instanceof PageNode);

            if ($page->isDisabled !== 0 || $page->requireObjectID !== 0 || $page->excludeFromLandingPage !== 0) {
                continue;
            }

            $choices[] = [
                'depth' => $page->getDepth() - 1,
                'label' => $page->name,
                'value' => $page->pageID,
            ];
        }

        return $choices;
    }

    private function getLandingPageFieldID(Application $application): string
    {
        return 'landingPageID' . $application->packageID;
    }

    private function canManageDomain(): bool
    {
        return \ENABLE_ENTERPRISE_MODE === 0 || WCF::getUser()->hasOwnerAccess();
    }

    private function validateDomainName(TextFormField $formField): void
    {
        $domainName = $this->normalizeDomain($formField->getValue());
        $formField->value($domainName);

        if ($domainName === '') {
            $formField->addValidationError(new FormFieldValidationError('empty'));
        } elseif ($this->containsPath($domainName)) {
            $formField->addValidationError(new FormFieldValidationError(
                'containsPath',
                'wcf.acp.application.management.domainName.error.containsPath'
            ));
        }
    }

    private function validateCookieDomain(TextFormField $formField): void
    {
        $cookieDomain = $this->normalizeDomain($formField->getValue() ?? '');
        $formField->value($cookieDomain);

        if ($this->containsPath($cookieDomain)) {
            $formField->addValidationError(new FormFieldValidationError(
                'containsPath',
                'wcf.acp.application.management.cookieDomain.error.containsPath'
            ));

            return;
        }

        $cookieDomain = $this->stripPort($cookieDomain);
        $formField->value($cookieDomain);

        $domainNameField = $this->form->getFormField('domainName');
        if ($domainNameField->getValidationErrors() !== []) {
            return;
        }

        // The cookie domain must share the same domain, but may exclude subdomains.
        if (!\str_ends_with($this->stripPort($domainNameField->getValue()), $cookieDomain)) {
            $formField->addValidationError(new FormFieldValidationError(
                'invalid',
                'wcf.acp.application.management.cookieDomain.error.invalid'
            ));
        }
    }

    private function normalizeDomain(string $domain): string
    {
        return FileUtil::removeTrailingSlash(\preg_replace('~^https?://~', '', $domain));
    }

    private function containsPath(string $domain): bool
    {
        return \preg_match('~[/#?&]~', $domain) === 1;
    }

    private function stripPort(string $domain): string
    {
        return \preg_replace('~:[0-9]+$~', '', $domain);
    }

    #[\Override]
    public function save(): void
    {
        AbstractForm::save();

        if ($this->canManageDomain()) {
            new SetApplicationDomain(
                $this->form->getFormField('domainName')->getValue(),
                $this->form->getFormField('cookieDomain')->getValue()
            )();
        }

        foreach ($this->applications as $application) {
            $landingPageID = (int)$this->form->getFormField($this->getLandingPageFieldID($application))->getValue();
            if ($landingPageID === ($application->landingPageID ?? 0)) {
                continue;
            }

            new SetLandingPage(
                $application,
                $landingPageID === 0 ? null : new Page($landingPageID)
            )();
        }

        $this->saved();
    }

    #[\Override]
    public function saved(): void
    {
        AbstractForm::saved();

        // The form must not be rebuilt, `ApplicationHandler` still returns the previous domains in this request.
        $this->form->showSuccessMessage();
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'syncCookieDomain' => $this->canManageDomain()
                && $this->form->getFormField('domainName')->getValue() === $this->form->getFormField('cookieDomain')->getValue(),
        ]);
    }
}
