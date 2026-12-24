<?php

namespace wcf\acp\form;

use Laminas\Diactoros\Response\RedirectResponse;
use wcf\acp\page\PackageUpdateServerListPage;
use wcf\data\package\update\server\PackageUpdateServer;
use wcf\http\Helper;
use wcf\system\form\builder\field\PasswordFormField;
use wcf\system\form\builder\field\UrlFormField;
use wcf\system\interaction\admin\PackageUpdateServerInteractions;
use wcf\system\interaction\StandaloneInteractionContextMenuComponent;
use wcf\system\request\LinkHandler;
use wcf\system\WCF;

/**
 * Shows the server edit form.
 *
 * @author      Marcel Werk
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class PackageUpdateServerEditForm extends PackageUpdateServerAddForm
{
    /**
     * @inheritDoc
     */
    public $activeMenuItem = 'wcf.acp.menu.link.package.server.list';

    public string $formAction = 'edit';

    #[\Override]
    public function readParameters()
    {
        parent::readParameters();

        $this->formObject = Helper::fetchObjectFromQueryParameter(PackageUpdateServer::class);

        if ($this->formObject->isWoltLabUpdateServer() || $this->formObject->isWoltLabStoreServer()) {
            $this->setPsr7Response(new RedirectResponse(
                LinkHandler::getInstance()->getControllerLink(LicenseEditForm::class),
                303
            ));
        }
    }

    #[\Override]
    protected function createForm(): void
    {
        parent::createForm();

        $serverUrlField = $this->form->getFormField('serverURL');
        \assert($serverUrlField instanceof UrlFormField);
        $serverUrlField->immutable();
        // The server URL cannot be modified, thus we do not need to validate it.
        $serverUrlField->removeValidator('serverUrlValidator');

        if ($this->formObject->loginUsername !== '') {
            $passwordField = $this->form->getFormField('loginPassword');
            \assert($passwordField instanceof PasswordFormField);
            $passwordField->placeholder('wcf.acp.updateServer.loginPassword.noChange');
        }
    }

    #[\Override]
    public function assignVariables()
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'interactionContextMenu' => StandaloneInteractionContextMenuComponent::forContentHeaderButton(
                new PackageUpdateServerInteractions(),
                $this->formObject,
                LinkHandler::getInstance()->getControllerLink(PackageUpdateServerListPage::class)
            ),
        ]);
    }
}
