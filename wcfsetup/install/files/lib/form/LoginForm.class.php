<?php

namespace wcf\form;

use wcf\event\user\authentication\UserLoggedIn;
use wcf\system\event\EventHandler;
use wcf\system\form\builder\TemplateFormNode;
use wcf\system\user\authentication\LoginRedirect;
use wcf\system\WCF;

/**
 * Shows the user login form.
 *
 * @author      Marcel Werk
 * @copyright   2001-2024 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
class LoginForm extends \wcf\acp\form\LoginForm
{
    const AVAILABLE_DURING_OFFLINE_MODE = true;

    #[\Override]
    public function readParameters()
    {
        parent::readParameters();
        if ($this->hasPsr7Response()) {
            return;
        }

        // A POST must keep the URL that was stored by the preceding GET.
        if ($_POST === []) {
            LoginRedirect::ensureCookie();
        }
    }

    #[\Override]
    protected function hasCookieSupport(): bool
    {
        // Guests without a session only carry the cookie sent by `readParameters()`.
        return WCF::getSession()->hasValidCookie() || LoginRedirect::hasCookie();
    }

    #[\Override]
    protected function createForm()
    {
        parent::createForm();

        $this->form->appendChild(
            TemplateFormNode::create('thirdPartySsoButtons')
                ->templateName('thirdPartySsoButtons')
        );
    }

    #[\Override]
    public function save()
    {
        AbstractForm::save();

        $needsMultifactor = WCF::getSession()->changeUserAfterMultifactorAuthentication($this->user);
        if (!$needsMultifactor) {
            EventHandler::getInstance()->fire(
                new UserLoggedIn($this->user)
            );
        }

        $this->saved();

        $this->setPsr7Response($this->getRedirectResponse($needsMultifactor));
    }

    #[\Override]
    public function assignVariables()
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'forceLoginRedirect' => \FORCE_LOGIN,
        ]);
    }
}
