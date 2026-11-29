<?php

namespace wcf\acp\form;

use Laminas\Diactoros\Response\RedirectResponse;
use wcf\command\application\SynchronizeCookieDomain;
use wcf\command\user\authentication\failure\LogUserAuthenticationFailure;
use wcf\data\application\Application;
use wcf\data\application\ApplicationBuilder;
use wcf\data\application\ApplicationList;
use wcf\data\user\authentication\failure\UserAuthenticationFailure;
use wcf\data\user\User;
use wcf\form\AbstractForm;
use wcf\system\application\ApplicationHandler;
use wcf\system\exception\NamedUserException;
use wcf\system\exception\UserInputException;
use wcf\system\flood\FloodControl;
use wcf\system\Regex;
use wcf\system\request\RouteHandler;
use wcf\system\user\authentication\EmailUserAuthentication;
use wcf\system\user\authentication\UserAuthenticationFactory;
use wcf\system\WCF;
use wcf\system\WCFACP;
use wcf\util\FileUtil;
use wcf\util\HtmlString;
use wcf\util\StringUtil;
use wcf\util\UserUtil;

/**
 * Shows the rescue mode form.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
final class RescueModeForm extends AbstractForm
{
    /**
     * @var Application[]|null
     */
    public ?array $applications = null;

    /**
     * @var array<int, string>
     */
    public array $applicationValues = [];

    /**
     * login password
     */
    public string $password = '';

    public ?User $user = null;

    /**
     * login username
     */
    public string $username = '';

    public string $domainName = '';

    private const ALLOWED_ATTEMPTS_PER_10M = 3;

    private const ALLOWED_ATTEMPTS_PER_1D = 10;

    private const ALLOWED_ATTEMPTS_PER_1D_GLOBAL = 30;

    /**
     * @phpstan-ignore return.unusedType
     */
    #[\Override]
    public function __run()
    {
        if (!WCFACP::inRescueMode()) {
            // redirect to currently active application's ACP
            return new RedirectResponse(
                ApplicationHandler::getInstance()->getActiveApplication()->getPageURL() . 'acp/'
            );
        }

        WCF::getTPL()->assign([
            '__isLogin' => true,
        ]);

        return parent::__run();
    }

    #[\Override]
    public function readParameters(): void
    {
        parent::readParameters();

        // check authentication failures
        if (\ENABLE_USER_AUTHENTICATION_FAILURE !== 0) {
            $failures = UserAuthenticationFailure::countIPFailures(UserUtil::getIpAddress());
            if (\USER_AUTHENTICATION_FAILURE_IP_BLOCK !== 0 && $failures >= \USER_AUTHENTICATION_FAILURE_IP_BLOCK) {
                throw new NamedUserException(HtmlString::fromSafeHtml(
                    WCF::getLanguage()->getDynamicVariable('wcf.user.login.blocked')
                ));
            }
        }

        // Check flood control.
        $floodExceeded = false;
        $floodControl = FloodControl::getInstance();

        // @phpstan-ignore booleanOr.leftAlwaysFalse
        $floodExceeded = $floodExceeded || $floodControl->countGuestContent(
            'com.woltlab.wcf.rescueMode',
            UserUtil::getIpAddress(),
            new \DateInterval('PT10M')
        )['count'] >= self::ALLOWED_ATTEMPTS_PER_10M;

        $floodExceeded = $floodExceeded || $floodControl->countGuestContent(
            'com.woltlab.wcf.rescueMode',
            UserUtil::getIpAddress(),
            new \DateInterval('P1D')
        )['count'] >= self::ALLOWED_ATTEMPTS_PER_1D;

        $floodExceeded = $floodExceeded || $floodControl->countGuestContent(
            'com.woltlab.wcf.rescueMode',
            'global',
            new \DateInterval('P1D')
        )['count'] >= self::ALLOWED_ATTEMPTS_PER_1D_GLOBAL;

        if ($floodExceeded) {
            throw new NamedUserException(HtmlString::fromSafeHtml(
                WCF::getLanguage()->getDynamicVariable('wcf.page.error.flood')
            ));
        }

        // read applications
        $applicationList = new ApplicationList();
        $applicationList->readObjects();
        $this->applications = $applicationList->getObjects();
    }

    #[\Override]
    public function readFormParameters(): void
    {
        parent::readFormParameters();

        if (isset($_POST['username'])) {
            $this->username = StringUtil::trim($_POST['username']);
        }
        if (isset($_POST['password'])) {
            $this->password = $_POST['password'];
        }
        if (isset($_POST['domainName'])) {
            $this->domainName = StringUtil::trim($_POST['domainName']);
        }

        $applicationValues = $_POST['applicationValues'] ?? [];
        if (!\is_array($applicationValues)) {
            $applicationValues = [];
        }

        // The validation and the template expect a path for every application, a request
        // can omit some of them or send something other than a string.
        foreach ($this->applications as $application) {
            $domainPath = $applicationValues[$application->packageID] ?? '';

            $this->applicationValues[$application->packageID] = \is_string($domainPath)
                ? StringUtil::trim($domainPath)
                : '';
        }
    }

    /**
     * Validates the user access data.
     */
    protected function validateUser(): void
    {
        try {
            $this->user = UserAuthenticationFactory::getInstance()->getUserAuthentication()->loginManually(
                $this->username,
                $this->password
            );
        } catch (UserInputException $e) {
            if ($e->getField() === 'username') {
                try {
                    $this->user = EmailUserAuthentication::getInstance()->loginManually(
                        $this->username,
                        $this->password
                    );
                } catch (UserInputException $e2) {
                    if ($e2->getField() === 'username') {
                        throw $e;
                    }
                    throw $e2;
                }
            } else {
                throw $e;
            }
        }

        // simulate login in order to access permissions
        WCF::getSession()->disableUpdate();
        WCF::getSession()->changeUser($this->user, true);

        if (!WCF::getSession()->hasPermission('admin.configuration.canManageApplication')) {
            throw new UserInputException('username', 'notAuthorized');
        }

        if (\ENABLE_ENTERPRISE_MODE !== 0 && !WCF::getUser()->hasOwnerAccess()) {
            throw new UserInputException('username', 'notAuthorized');
        }
    }

    private function validateDomainName(): void
    {
        if (empty($this->domainName)) {
            throw new UserInputException('domainName');
        }

        $regex = new Regex('^https?\://');
        $this->domainName = FileUtil::removeTrailingSlash($regex->replace($this->domainName, ''));

        // domain may not contain path components
        $regex = new Regex('[/#\?&]');
        if ($regex->match($this->domainName) !== 0) {
            throw new UserInputException('domainName', 'containsPath');
        }
    }

    protected function validateApplications(): void
    {
        $usedPaths = [];
        foreach ($this->applications as $application) {
            $packageID = $application->packageID;

            if ($this->applicationValues[$packageID] === '') {
                throw new UserInputException("application_{$packageID}");
            }

            $domainPath = FileUtil::addLeadingSlash(FileUtil::addTrailingSlash($this->applicationValues[$packageID]));

            $this->applicationValues[$packageID] = $domainPath;

            if (isset($usedPaths[$domainPath])) {
                WCF::getTPL()->assign(
                    'conflictApplication',
                    $this->applications[$usedPaths[$domainPath]]->getPackage()
                );
                throw new UserInputException("application_{$packageID}", 'conflict');
            }

            $usedPaths[$domainPath] = $packageID;
        }
    }

    #[\Override]
    public function submit(): void
    {
        parent::submit();

        if ($this->errorField === 'username' || $this->errorField === 'password') {
            FloodControl::getInstance()->registerGuestContent(
                'com.woltlab.wcf.rescueMode',
                UserUtil::getIpAddress()
            );
            FloodControl::getInstance()->registerGuestContent(
                'com.woltlab.wcf.rescueMode',
                'global'
            );

            if (\ENABLE_USER_AUTHENTICATION_FAILURE !== 0) {
                new LogUserAuthenticationFailure(
                    'admin',
                    $this->user,
                    $this->username,
                    'invalid' . \ucfirst($this->errorField)
                )();
            }
        }
    }

    #[\Override]
    protected function validateSecurityToken(): void
    {
        // The XSRF validation is not functional in this very slimmed down template.
    }

    #[\Override]
    public function validate(): void
    {
        parent::validate();

        // error handling
        if (empty($this->username)) {
            throw new UserInputException('username');
        }

        if (empty($this->password)) {
            throw new UserInputException('password');
        }

        $this->validateUser();
        $this->validateDomainName();
        $this->validateApplications();
    }

    #[\Override]
    public function save(): void
    {
        parent::save();

        // strip port from cookie domain
        $regex = new Regex(':[0-9]+$');
        $cookieDomain = $regex->replace($this->domainName, '');

        foreach ($this->applications as $application) {
            ApplicationBuilder::forUpdate($application)
                ->setDomainName($this->domainName)
                ->setDomainPath($this->applicationValues[$application->packageID])
                ->setCookieDomain($cookieDomain)
                ->update();
        }

        new SynchronizeCookieDomain()();

        // reload currently active application to avoid outdated cache data
        $application = ApplicationHandler::getInstance()->getActiveApplication();
        $application = new Application($application->packageID);

        // redirect to ACP of currently active application
        $this->setPsr7Response(new RedirectResponse(
            $application->getPageURL() . 'acp/',
            303
        ));
    }

    #[\Override]
    public function readData(): void
    {
        parent::readData();

        if ($_POST === []) {
            $this->domainName = $_SERVER['HTTP_HOST'] ?? '';

            foreach ($this->applications as $application) {
                $this->applicationValues[$application->packageID] = $application->domainPath;
            }
        }
    }

    #[\Override]
    public function assignVariables(): void
    {
        parent::assignVariables();

        WCF::getTPL()->assign([
            'applications' => $this->applications,
            'applicationValues' => $this->applicationValues,
            'pageURL' => WCFACP::getRescueModePageURL() . 'acp/index.php?rescue-mode/',
            'password' => $this->password,
            'username' => $this->username,
            'domainName' => $this->domainName,
            'protocol' => RouteHandler::getProtocol(),
            'assets' => [
                'woltlabSuite.png' => \sprintf(
                    'data:image/png;base64,%s',
                    \base64_encode(\file_get_contents(\WCF_DIR . 'acp/images/woltlabSuite.png'))
                ),
                'WCFSetup.css' => \sprintf(
                    'data:text/css;base64,%s',
                    \base64_encode(\file_get_contents(\WCF_DIR . 'acp/style/setup/WCFSetup.css'))
                ),
            ],
        ]);
    }
}
