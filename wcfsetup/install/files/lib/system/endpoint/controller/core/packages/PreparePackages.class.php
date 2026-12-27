<?php

namespace wcf\system\endpoint\controller\core\packages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\command\package\installation\queue\CreatePackageInstallationQueues;
use wcf\data\package\Package;
use wcf\data\package\update\server\PackageUpdateServer;
use wcf\http\Helper;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\PostRequest;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\NamedUserException;
use wcf\system\exception\PermissionDeniedException;
use wcf\system\exception\UserInputException;
use wcf\system\package\exception\UnknownPackage;
use wcf\system\package\PackageInstallationScheduler;
use wcf\system\package\PackageUpdateDispatcher;
use wcf\system\package\PackageUpdateUnauthorizedException;
use wcf\system\package\validation\PackageValidationException;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Downloads packages including their requirements and creates the queue for their
 * installation or update.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 *
 * @phpstan-import-type StackEntry from PackageInstallationScheduler
 */
#[PostRequest('/core/packages/prepare')]
#[RequiresAcpAuthentication]
final class PreparePackages implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        $parameters = Helper::mapApiParameters($request, PreparePackagesParameters::class);

        match ($parameters->action) {
            'install' => $this->assertPackagesCanBeInstalled($parameters->packages),
            'update' => $this->assertPackagesCanBeUpdated($parameters->packages),
        };

        if ($parameters->authData !== null) {
            $this->storeAuthData($parameters->authData);
        }

        $scheduler = new PackageInstallationScheduler($parameters->packages);

        try {
            $scheduler->buildPackageInstallationStack($parameters->action === 'install');
        } catch (PackageUpdateUnauthorizedException $e) {
            return new JsonResponse([
                'template' => $e->getRenderedTemplate(),
                'type' => 'authorizationRequired',
            ]);
        } catch (UnknownPackage $e) {
            throw new UserInputException('unknownPackage', $e->getMessage());
        } catch (PackageValidationException $e) {
            throw new UserInputException('preparation', $this->toPlainText($e->getErrorMessage()));
        } catch (NamedUserException $e) {
            throw new UserInputException('preparation', $this->toPlainText($e->getMessage()));
        }

        $excludedPackages = $scheduler->getExcludedPackages();
        if ($excludedPackages !== []) {
            return new JsonResponse([
                'template' => WCF::getTPL()->render('wcf', 'shared_packageUpdateExcludedPackages', [
                    'excludedPackages' => $excludedPackages,
                ]),
                'type' => 'conflict',
            ]);
        }

        $stack = $scheduler->getPackageInstallationStack();
        if ($parameters->action === 'update') {
            $this->assertNoOutstandingUpdates($stack);
        }

        $queueID = null;
        if ($stack !== []) {
            $queueID = new CreatePackageInstallationQueues(WCF::getUser()->userID, $stack)()->queueID;
        }

        return new JsonResponse([
            'queueID' => $queueID,
            'type' => 'queue',
        ]);
    }

    /**
     * @param array<string, string> $packages
     */
    private function assertPackagesCanBeInstalled(array $packages): void
    {
        WCF::getSession()->checkPermissions(['admin.configuration.package.canInstallPackage']);

        foreach (\array_keys($packages) as $package) {
            if (!Package::isValidPackageName($package)) {
                throw new UserInputException('packages', 'invalid');
            }
        }
    }

    /**
     * @param array<string, string> $packages
     */
    private function assertPackagesCanBeUpdated(array $packages): void
    {
        WCF::getSession()->checkPermissions(['admin.configuration.package.canUpdatePackage']);

        $availableVersions = \array_column(
            PackageUpdateDispatcher::getInstance()->getAvailableUpdates(),
            'versions',
            'package'
        );
        foreach ($packages as $package => $version) {
            if (!isset($availableVersions[$package][$version])) {
                throw new UserInputException('packages', 'invalid');
            }
        }
    }

    /**
     * The upgrade of the Core to a new version line must be the first entry of the stack,
     * any other entry in front of it is an outstanding update of the previous version line.
     *
     * @param array<int, StackEntry> $stack
     */
    private function assertNoOutstandingUpdates(array $stack): void
    {
        $index = \array_find_key($stack, static fn(array $entry) => $entry['package'] === 'com.woltlab.wcf');
        if ($index === null || $index === \array_key_first($stack)) {
            return;
        }

        $entry = $stack[$index];
        if ($entry['action'] !== 'update') {
            return;
        }

        if ($this->getVersionLine($entry['fromversion']) !== $this->getVersionLine($entry['toVersion'])) {
            throw new UserInputException(
                'preparation',
                WCF::getLanguage()->getDynamicVariable('wcf.acp.package.update.error.outstandingUpdates')
            );
        }
    }

    private function getVersionLine(string $version): string
    {
        return \implode('.', \array_slice(\explode('.', $version), 0, 2));
    }

    /**
     * @param array{
     *  isStoreCode?: bool,
     *  packageUpdateServerID?: positive-int,
     *  password: non-empty-string,
     *  saveCredentials?: bool,
     *  username: non-empty-string,
     * } $authData
     */
    private function storeAuthData(#[\SensitiveParameter] array $authData): void
    {
        $saveCredentials = $authData['saveCredentials'] ?? false;
        if (
            $saveCredentials
            && !WCF::getSession()->hasPermission('admin.configuration.package.canEditServer')
        ) {
            throw new PermissionDeniedException();
        }

        // A StoreCode belongs to the Plugin-Store, but a rejection can prompt for the
        // credentials of any other official package server.
        $isStoreCode = $authData['isStoreCode'] ?? false;
        if ($isStoreCode && !isset($authData['packageUpdateServerID'])) {
            $server = PackageUpdateServer::getPluginStoreServer();
        } else {
            $server = new PackageUpdateServer($authData['packageUpdateServerID'] ?? 0);
            if ($server->isNil()) {
                throw new UserInputException('packageUpdateServerID', 'invalid');
            }
        }

        PackageUpdateServer::storeAuthData(
            $server->packageUpdateServerID,
            $authData['username'],
            $authData['password'],
            $saveCredentials
        );

        if ($isStoreCode) {
            PackageUpdateServer::enableSecureMode();
        }
    }

    /**
     * The messages are phrases that contain HTML entities or even markup.
     */
    private function toPlainText(string $message): string
    {
        return StringUtil::decodeHTML(StringUtil::stripHTML($message));
    }
}

/** @internal */
final class PreparePackagesParameters
{
    public function __construct(
        /** @var 'install'|'update' */
        public readonly string $action,

        /** @var non-empty-array<string, string> */
        public readonly array $packages,

        /**
         * @var ?array{
         *  isStoreCode?: bool,
         *  packageUpdateServerID?: positive-int,
         *  password: non-empty-string,
         *  saveCredentials?: bool,
         *  username: non-empty-string,
         * }
         */
        #[\SensitiveParameter]
        public readonly ?array $authData = null,
    ) {}
}
