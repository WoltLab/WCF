<?php

namespace wcf\acp\form;

use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use wcf\command\user\authentication\failure\LogUserAuthenticationFailure;
use wcf\data\user\authentication\failure\UserAuthenticationFailure;
use wcf\data\user\User;
use wcf\data\user\UserProfile;
use wcf\event\user\authentication\UserLoggedIn;
use wcf\form\AbstractForm;
use wcf\form\AbstractFormBuilderForm;
use wcf\form\LostPasswordForm;
use wcf\system\application\ApplicationHandler;
use wcf\system\event\EventHandler;
use wcf\system\exception\NamedUserException;
use wcf\system\exception\UserInputException;
use wcf\system\form\builder\field\CaptchaFormField;
use wcf\system\form\builder\field\PasswordFormField;
use wcf\system\form\builder\field\TextFormField;
use wcf\system\form\builder\field\validation\FormFieldValidationError;
use wcf\system\request\LinkHandler;
use wcf\system\request\RequestHandler;
use wcf\system\user\authentication\configuration\UserAuthenticationConfigurationFactory;
use wcf\system\user\authentication\DefaultUserAuthentication;
use wcf\system\user\authentication\EmailUserAuthentication;
use wcf\system\user\authentication\LoginRedirect;
use wcf\system\user\authentication\UserAuthenticationFactory;
use wcf\system\WCF;
use wcf\util\HeaderUtil;
use wcf\util\HtmlString;
use wcf\util\StringUtil;
use wcf\util\UserUtil;

/**
 * Shows the acp login form.
 *
 * @author  Marcel Werk
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 *
 * @extends AbstractFormBuilderForm<null>
 */
class LoginForm extends AbstractFormBuilderForm
{
    protected bool $useCaptcha = false;
    protected ?User $user = null;

    /**
     * URL to redirect to after the login in the ACP, carried in the form action because a
     * guest without a session has nowhere else to keep it
     */
    private ?string $redirectUrl = null;

    #[\Override]
    protected function createForm()
    {
        parent::createForm();

        $this->form->appendChildren([
            TextFormField::create('username')
                ->label('wcf.user.usernameOrEmail')
                ->required()
                ->autoFocus()
                ->maximumLength(255),
            PasswordFormField::create('password')
                ->label('wcf.user.password')
                ->description(
                    UserAuthenticationConfigurationFactory::getInstance()->getConfigration()->canChangePassword
                        ? HtmlString::fromSafeHtml(\sprintf(
                            '<a href="%s">%s</a>',
                            StringUtil::encodeHTML(LinkHandler::getInstance()->getControllerLink(LostPasswordForm::class)),
                            WCF::getLanguage()->getDynamicVariable('wcf.user.lostPassword')
                        )) : null
                )
                ->required()
                ->passwordStrengthMeter(false)
                ->removeFieldClass('medium')
                ->addFieldClass('long')
                ->autoComplete("current-password"),
            CaptchaFormField::create()
                ->available($this->useCaptcha)
                ->objectType(\CAPTCHA_TYPE)
        ]);
    }

    #[\Override]
    public function finalizeForm()
    {
        parent::finalizeForm();

        $this->renameSubmitButton();
    }

    /**
     * @return \Psr\Http\Message\ResponseInterface
     */
    #[\Override]
    public function __run()
    {
        WCF::getTPL()->assign([
            '__isLogin' => true,
        ]);

        return parent::__run();
    }

    #[\Override]
    public function readParameters()
    {
        parent::readParameters();

        $url = $_REQUEST['url'] ?? null;
        if (\is_string($url) && $url !== '') {
            $url = StringUtil::trim($url);
            LoginRedirect::setUrl($url);

            if (
                RequestHandler::getInstance()->isACPRequest()
                && ApplicationHandler::getInstance()->isInternalURL($url)
            ) {
                $this->redirectUrl = $url;
            }
        }

        if (!WCF::getUser()->isGuest()) {
            // User is already logged in
            $this->setPsr7Response($this->getRedirectResponse());

            return;
        }

        // check authentication failures
        if (\ENABLE_USER_AUTHENTICATION_FAILURE !== 0) {
            $failures = UserAuthenticationFailure::countIPFailures(UserUtil::getIpAddress());
            if (\USER_AUTHENTICATION_FAILURE_IP_BLOCK !== 0 && $failures >= \USER_AUTHENTICATION_FAILURE_IP_BLOCK) {
                throw new NamedUserException(HtmlString::fromSafeHtml(
                    WCF::getLanguage()->getDynamicVariable('wcf.user.login.blocked')
                ));
            }
            if (\USER_AUTHENTICATION_FAILURE_IP_CAPTCHA !== 0 && $failures >= \USER_AUTHENTICATION_FAILURE_IP_CAPTCHA) {
                $this->useCaptcha = true;
            } elseif (\USER_AUTHENTICATION_FAILURE_USER_CAPTCHA !== 0) {
                if (isset($_POST['username'])) {
                    $user = User::getUserByUsername(StringUtil::trim($_POST['username']));
                    if ($user->isGuest()) {
                        $user = User::getUserByEmail(StringUtil::trim($_POST['username']));
                    }

                    if (!$user->isGuest()) {
                        $failures = UserAuthenticationFailure::countUserFailures($user->userID);
                        if (
                            \USER_AUTHENTICATION_FAILURE_USER_CAPTCHA > 0
                            && $failures >= \USER_AUTHENTICATION_FAILURE_USER_CAPTCHA
                        ) {
                            $this->useCaptcha = true;
                        }
                    }
                }
            }
        }

        // The cookie proves cookie support on submit for guests without a session, it must
        // not replace a URL that the frontend login stored in it. A submit that lacks the
        // cookie receives it too, otherwise every further attempt would be rejected.
        if (!LoginRedirect::hasCookie()) {
            LoginRedirect::ensureCookie();
        }
    }

    #[\Override]
    protected function setFormAction()
    {
        if ($this->redirectUrl !== null) {
            $this->form->action(LinkHandler::getInstance()->getControllerLink(static::class, [
                'url' => $this->redirectUrl,
            ]));
        } else {
            parent::setFormAction();
        }
    }

    #[\Override]
    public function validate()
    {
        // Validators of sibling form fields are unable to depend on each other,
        // therefore the credentials must not be checked from within a validator
        // of the password field: The captcha would be validated afterwards,
        // rendering it useless as a protection against brute force attacks.
        //
        // `parent::validate()` throws if any form field, including the captcha,
        // is invalid, thus the credentials are only checked after the captcha
        // has been solved.
        parent::validate();

        $passwordFormField = $this->form->getFormField('password');
        \assert($passwordFormField instanceof PasswordFormField);

        $this->validatePassword($passwordFormField);

        if ($this->form->hasValidationErrors()) {
            // The cleanup on destruction runs after the session has been written, so a solved
            // captcha would otherwise cover every further password attempt of this session.
            $captchaFormField = $this->form->getFormField('captcha');
            \assert($captchaFormField instanceof CaptchaFormField);
            if ($captchaFormField->isAvailable()) {
                $captchaFormField->cleanup();
            }

            throw new UserInputException($this->form->getPrefixedId());
        }
    }

    protected function validatePassword(PasswordFormField $passwordFormField): void
    {
        $usernameFormField = $this->form->getFormField('username');
        $validationError = null;

        try {
            $this->user = UserAuthenticationFactory::getInstance()
                ->getUserAuthentication()
                ->loginManually($usernameFormField->getValue(), $passwordFormField->getValue());
        } catch (UserInputException $e) {
            $validationError = $e;

            if ($e->getField() === 'username') {
                try {
                    $user = $this->tryAuthenticationByEmail($usernameFormField->getValue(), $passwordFormField->getValue());
                    if ($user !== null) {
                        $this->user = $user;
                        $validationError = null;
                    }
                } catch (UserInputException $emailException) {
                    // The attempt to use the email address as login username is
                    // only implicit, therefore we only use the inner exception
                    // if the error is about an incorrect password.
                    if ($emailException->getField() !== 'username') {
                        $validationError = $emailException;
                    }
                }
            }
        }

        if ($validationError !== null) {
            if ($validationError->getField() === 'username') {
                $usernameFormField->addValidationError(
                    new FormFieldValidationError(
                        $validationError->getType(),
                        'wcf.user.username.error.' . $validationError->getType(),
                        [
                            'username' => $usernameFormField->getValue(),
                        ]
                    )
                );
            } else if ($validationError->getField() === 'password') {
                $passwordFormField->addValidationError(
                    new FormFieldValidationError(
                        $validationError->getType(),
                        'wcf.user.password.error.' . $validationError->getType()
                    )
                );
            } else {
                throw new \LogicException('unreachable');
            }

            $this->saveAuthenticationFailure($validationError->getField(), $usernameFormField->getValue());
        }

        if (RequestHandler::getInstance()->isACPRequest() && $this->user !== null) {
            $userProfile = new UserProfile($this->user);
            if (!$userProfile->hasPermission('admin.general.canUseAcp')) {
                $usernameFormField->addValidationError(
                    new FormFieldValidationError(
                        'acpNotAuthorized',
                        'wcf.user.username.error.acpNotAuthorized',
                        [
                            'username' => $usernameFormField->getValue(),
                        ]
                    )
                );
            }
        }

        if (!$this->hasCookieSupport()) {
            $this->form->invalid();
            $this->form->errorMessage('wcf.user.login.error.cookieRequired');
        }
    }

    /**
     * Returns true if the request proves that the client accepts cookies.
     *
     * @since 6.3
     */
    protected function hasCookieSupport(): bool
    {
        // Guests without a session only carry the cookie sent by `readParameters()`.
        return WCF::getSession()->hasValidCookie() || LoginRedirect::hasCookie();
    }

    protected function tryAuthenticationByEmail(
        string $username,
        #[\SensitiveParameter] string $password
    ): ?User {
        $defaultAuthentication = UserAuthenticationFactory::getInstance()->getUserAuthentication();
        if (\get_class($defaultAuthentication) !== DefaultUserAuthentication::class) {
            // The email fallback is only supported for the built-in
            // authentication method.
            return null;
        }

        return EmailUserAuthentication::getInstance()->loginManually($username, $password);
    }

    protected function saveAuthenticationFailure(string $errorField, string $username): void
    {
        if (\ENABLE_USER_AUTHENTICATION_FAILURE === 0) {
            return;
        }

        $user = User::getUserByUsername($username);
        if ($user->isGuest()) {
            $user = User::getUserByEmail($username);
        }

        new LogUserAuthenticationFailure(
            RequestHandler::getInstance()->isACPRequest() ? 'admin' : 'user',
            $user,
            $username,
            'invalid' . \ucfirst($errorField)
        )();
    }

    #[\Override]
    public function save()
    {
        AbstractForm::save();

        $needsMultifactor = WCF::getSession()->changeUserAfterMultifactorAuthentication($this->user);

        // A guest without a session had the URL in the form action only, but the multi-factor
        // authentication reads it from the session, which exists by now.
        if ($this->redirectUrl !== null) {
            LoginRedirect::setUrl($this->redirectUrl);
        }

        if (!$needsMultifactor) {
            WCF::getSession()->registerReauthentication();

            EventHandler::getInstance()->fire(
                new UserLoggedIn($this->user)
            );
        }
        $this->saved();

        $this->setPsr7Response($this->getRedirectResponse($needsMultifactor));
    }

    /**
     * Performs the redirect after successful authentication.
     *
     * @deprecated 6.3 Use `getRedirectResponse()` and the PSR-7 layer instead.
     */
    protected function performRedirect(bool $needsMultifactor = false): void
    {
        HeaderUtil::redirect($this->getRedirectUrl($needsMultifactor));

        exit;
    }

    /**
     * Returns a response performing the redirect after successful authentication.
     *
     * @since 6.3
     */
    protected function getRedirectResponse(bool $needsMultifactor = false): ResponseInterface
    {
        return new RedirectResponse($this->getRedirectUrl($needsMultifactor), 303);
    }

    private function getRedirectUrl(bool $needsMultifactor): string
    {
        if ($needsMultifactor) {
            return LinkHandler::getInstance()->getLink('MultifactorAuthentication');
        }

        return LoginRedirect::getUrl();
    }

    private function renameSubmitButton(): void
    {
        $this->form->getButton('submitButton')->label('wcf.user.button.login');
    }
}
