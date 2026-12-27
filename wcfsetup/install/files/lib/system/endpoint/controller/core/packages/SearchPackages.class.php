<?php

namespace wcf\system\endpoint\controller\core\packages;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use wcf\data\package\update\ViewablePackageUpdate;
use wcf\http\Helper;
use wcf\system\endpoint\GetRequest;
use wcf\system\endpoint\IController;
use wcf\system\endpoint\RequiresAcpAuthentication;
use wcf\system\exception\UserInputException;
use wcf\system\package\InstallablePackageResolver;
use wcf\system\WCF;
use wcf\util\StringUtil;

/**
 * Searches for packages that can be installed from the package servers.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2026 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since       6.3
 */
#[GetRequest('/core/packages/search')]
#[RequiresAcpAuthentication]
final class SearchPackages implements IController
{
    #[\Override]
    public function __invoke(ServerRequestInterface $request, array $variables): ResponseInterface
    {
        WCF::getSession()->checkPermissions(['admin.configuration.package.canInstallPackage']);

        $parameters = Helper::mapApiParameters($request, SearchPackagesParameters::class);

        $query = StringUtil::trim($parameters->query);
        if ($query === '') {
            throw new UserInputException('query');
        }

        $packages = new InstallablePackageResolver()->search($query);

        return new JsonResponse([
            'count' => \count($packages),
            'template' => $packages === [] ? '' : $this->renderPackages($packages),
        ]);
    }

    /**
     * @param array<int, ViewablePackageUpdate> $packages
     */
    private function renderPackages(array $packages): string
    {
        \usort($packages, static function (ViewablePackageUpdate $a, ViewablePackageUpdate $b) {
            return \strnatcasecmp($a->getName(), $b->getName());
        });

        $officialPackages = $trustedSources = $thirdPartySources = [];
        foreach ($packages as $package) {
            $updateServer = $package->getUpdateServer();
            if ($updateServer->isWoltLabUpdateServer()) {
                $officialPackages[] = $package;
            } elseif ($updateServer->isTrustedServer() || $updateServer->isWoltLabStoreServer()) {
                $trustedSources[] = $package;
            } else {
                $thirdPartySources[] = $package;
            }
        }

        return WCF::getTPL()->render('wcf', 'shared_packageSearchResultList', [
            'officialPackages' => $officialPackages,
            'thirdPartySources' => $thirdPartySources,
            'trustedSources' => $trustedSources,
        ]);
    }
}

/** @internal */
final class SearchPackagesParameters
{
    public function __construct(
        /** @var non-empty-string */
        public readonly string $query,
    ) {}
}
