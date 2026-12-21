<?php

namespace wcf\system\package;

use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use Psr\Http\Client\ClientExceptionInterface;
use wcf\data\package\Package;
use wcf\data\package\update\server\PackageUpdateServer;
use wcf\data\package\update\server\PackageUpdateServerEditor;
use wcf\event\package\PackageUpdateListChanged;
use wcf\system\cache\builder\PackageUpdateCacheBuilder;
use wcf\system\database\util\PreparedStatementConditionBuilder;
use wcf\system\event\EventHandler;
use wcf\system\exception\SystemException;
use wcf\system\io\HttpFactory;
use wcf\system\package\validation\PackageValidationException;
use wcf\system\SingletonFactory;
use wcf\system\WCF;
use wcf\util\StringUtil;
use wcf\util\XML;

/**
 * Provides functions to manage package updates.
 *
 * @author  Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @phpstan-type PackageInfo array{
 *  author: string,
 *  authorURL: string,
 *  isApplication: int,
 *  packageName: string,
 *  packageDescription: string,
 *  pluginStoreFileID: int,
 *  versions: array<string, array{
 *    compatibility?: list<string>,
 *    excludedPackages?: array<string, array{version: string}>,
 *    isAccessible: int,
 *    file?: string,
 *    fromversions?: list<string>,
 *    isJqueryFree?: bool,
 *    license?: array{license: string, licenseURL: string},
 *    packageDate: string,
 *    requiredPackages?: array<string, array{minversion?: string}>,
 *    suggestedPackages?: list<string>,
 *  }>,
 * }
 */
final class PackageUpdateDispatcher extends SingletonFactory
{
    private bool $hasAuthCode = false;

    /**
     * @var array{
     *  woltlab: array<string, string>,
     *  pluginstore: array<string, string>,
     * }
     */
    private array $purchasedVersions = [
        'woltlab' => [],
        'pluginstore' => [],
    ];

    /**
     * Refreshes the package database.
     *
     * @param int[] $packageUpdateServerIDs
     */
    public function refreshPackageDatabase(array $packageUpdateServerIDs = [], bool $ignoreCache = false): void
    {
        // get update server data
        $tmp = PackageUpdateServer::getActiveUpdateServers($packageUpdateServerIDs);

        // loop servers
        $updateServers = [];
        $requirePurchasedVersions = false;
        foreach ($tmp as $updateServer) {
            if ($ignoreCache || $updateServer->lastUpdateTime < \TIME_NOW - 600) {
                if (\preg_match('~^https?://(?:update|store)\.woltlab\.com\/~', $updateServer->serverURL)) {
                    $requirePurchasedVersions = true;
                }

                $updateServers[] = $updateServer;
            }
        }

        if ($requirePurchasedVersions && \PACKAGE_SERVER_AUTH_CODE !== '') {
            $this->fetchPurchasedVersions();
        }

        // loop servers
        $refreshedPackageLists = false;
        foreach ($updateServers as $updateServer) {
            $errorMessage = '';

            try {
                $this->fetchPackageUpdateXML($updateServer);
                $refreshedPackageLists = true;
            } catch (SystemException $e) {
                $errorMessage = $e->getMessage();
            } catch (PackageUpdateUnauthorizedException $e) {
                $body = $e->getResponseMessage();

                // Try to find the page <title>.
                if (\preg_match('~<title>(?<title>.*?)</title>~', $body, $matches)) {
                    $errorMessage = $matches['title'];
                } else {
                    $errorMessage = $body;
                }

                $errorMessage = \mb_substr(StringUtil::trim(\strip_tags($errorMessage)), 0, 65000);
            }

            if ($errorMessage !== '') {
                // save error status
                $updateServerEditor = new PackageUpdateServerEditor($updateServer);
                $updateServerEditor->update([
                    'status' => 'offline',
                    'errorMessage' => $errorMessage,
                ]);
            }
        }

        if ($refreshedPackageLists) {
            PackageUpdateCacheBuilder::getInstance()->reset();
            foreach ($updateServers as $updateServer) {
                EventHandler::getInstance()->fire(
                    new PackageUpdateListChanged($updateServer)
                );
            }
        }
    }

    private function fetchPurchasedVersions(): void
    {
        $client = HttpFactory::makeClientWithTimeout(5);
        $request = new Request(
            'POST',
            'https://api.woltlab.com/1.0/customer/license/list.json',
            [
                'content-type' => 'application/x-www-form-urlencoded',
            ],
            \http_build_query([
                'authCode' => \PACKAGE_SERVER_AUTH_CODE,
            ], '', '&', \PHP_QUERY_RFC1738)
        );

        try {
            $response = $client->send($request);

            $reply = \json_decode((string)$response->getBody(), true, flags: \JSON_THROW_ON_ERROR);

            if ((int)$reply['status'] === 200) {
                $this->hasAuthCode = true;
                $this->purchasedVersions = [
                    'woltlab' => ($reply['woltlab'] ?? []),
                    'pluginstore' => ($reply['pluginstore'] ?? []),
                ];
            }
        } catch (ClientExceptionInterface | \JsonException) {
            // ignore
        }
    }

    /**
     * Fetches the package_update.xml from an update server.
     *
     * @throws  PackageUpdateUnauthorizedException
     * @throws  SystemException
     */
    private function fetchPackageUpdateXML(PackageUpdateServer $updateServer): void
    {
        $authData = $updateServer->getAuthData();
        $options = [
            // The lists arrive within a fraction of a second, while the default
            // timeout lets a hanging server stall every refresh, including the
            // suggested packages after an installation, for a minute.
            RequestOptions::TIMEOUT => 5,
        ];
        if ($authData !== []) {
            $options[RequestOptions::AUTH] = [
                $authData['username'],
                $authData['password'],
            ];
        }
        $client = HttpFactory::makeClient($options);
        $headers = [
            // Guzzle suppresses `Accept-Encoding` unless set explicitly, but the
            // lists compress about 16:1 and dominate the duration of the refresh.
            'accept-encoding' => 'gzip',
        ];

        $requestedVersion = \wcf\getMinorVersion();
        if (PackageUpdateServer::isUpgradeOverrideEnabled()) {
            $requestedVersion = WCF::AVAILABLE_UPGRADE_VERSION;
        }
        $headers['requested-woltlab-suite-version'] = $requestedVersion;

        $apiVersion = $updateServer->apiVersion;
        if (\in_array($apiVersion, ['2.1', '3.1'], true)) {
            // skip etag check for WoltLab servers when an auth code is provided
            if (
                !\preg_match('~^https?://(?:update|store)\.woltlab\.com\/~', $updateServer->serverURL)
                || \PACKAGE_SERVER_AUTH_CODE === ''
            ) {
                $metaData = $updateServer->getMetaData();
                if (isset($metaData['list']['etag'])) {
                    $headers['if-none-match'] = $metaData['list']['etag'];
                }
                if (isset($metaData['list']['lastModified'])) {
                    $headers['if-modified-since'] = $metaData['list']['lastModified'];
                }
            }
        }

        $request = new Request(
            'GET',
            $updateServer->getListURL(),
            $headers
        );

        try {
            $response = $client->send($request);
        } catch (ClientException $e) {
            throw new PackageUpdateUnauthorizedException(
                $e->getResponse()->getStatusCode(),
                $e->getResponse()->getHeaders(),
                $e->getResponse()->getBody(),
                $updateServer,
            );
        } catch (ServerException $e) {
            throw new SystemException(
                WCF::getLanguage()->get('wcf.acp.package.update.error.listNotFound') . ' (' . $e->getResponse()->getStatusCode() . ')'
            );
        } catch (TransferException $e) {
            // Timeouts and connection failures must not abort the refresh of the remaining servers.
            throw new SystemException(
                WCF::getLanguage()->get('wcf.acp.package.update.error.listNotFound') . ' (' . $e->getMessage() . ')'
            );
        }

        if ($response->getStatusCode() !== 200 && $response->getStatusCode() !== 304) {
            throw new SystemException(
                WCF::getLanguage()->get('wcf.acp.package.update.error.listNotFound') . ' (' . $response->getStatusCode() . ')'
            );
        }

        $data = [
            'lastUpdateTime' => \TIME_NOW,
            'status' => 'online',
            'errorMessage' => '',
        ];

        // check if server indicates support for a newer API
        if ($updateServer->apiVersion !== '3.1' && $response->getHeader('wcf-update-server-api') !== []) {
            $apiVersions = \explode(' ', $response->getHeader('wcf-update-server-api')[0]);
            if (\in_array('3.1', $apiVersions, true)) {
                $apiVersion = $data['apiVersion'] = '3.1';
            } elseif (\in_array('2.1', $apiVersions, true)) {
                $apiVersion = $data['apiVersion'] = '2.1';
            }
        }

        // parse given package update xml
        $allNewPackages = false;
        if ($apiVersion === '2.0' || $response->getStatusCode() !== 304) {
            $size = $response->getBody()->getSize();
            if ($size === null || $size === 0) {
                throw new SystemException(WCF::getLanguage()->get('wcf.acp.package.update.error.listNotFound'));
            }

            $allNewPackages = $this->parsePackageUpdateXML($updateServer, $response->getBody(), $apiVersion);
        }

        // Rewriting the stored list is the most expensive step of the refresh, but
        // yields identical rows whenever the parsed list has not changed.
        $storedContentHash = $updateServer->getMetaData()['contentHash'] ?? '';
        $contentHash = $storedContentHash;
        if ($allNewPackages !== false) {
            $contentHash = \hash('xxh128', \serialize($allNewPackages));
        }

        $metaData = [
            'contentHash' => $contentHash,
        ];
        if (\in_array($apiVersion, ['2.1', '3.1'], true)) {
            if ($response->getHeader('etag') === [] && $response->getHeader('last-modified') === []) {
                throw new SystemException("Missing required HTTP headers 'etag' and 'last-modified'.");
            }

            $metaData['list'] = [];
            if ($response->getHeader('etag') !== []) {
                $metaData['list']['etag'] = $response->getHeader('etag')[0];
            }
            if ($response->getHeader('last-modified') !== []) {
                $metaData['list']['lastModified'] = $response->getHeader('last-modified')[0];
            }
        }
        $data['metaData'] = \serialize($metaData);

        unset($request, $response);

        if ($allNewPackages !== false && $contentHash !== $storedContentHash) {
            // purge package list
            $sql = "DELETE FROM wcf1_package_update
                    WHERE       packageUpdateServerID = ?";
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute([$updateServer->packageUpdateServerID]);

            // save packages
            if ($allNewPackages !== []) {
                $this->savePackageUpdates($allNewPackages, $updateServer->packageUpdateServerID);
            }
            unset($allNewPackages);
        }

        // update server status
        $updateServerEditor = new PackageUpdateServerEditor($updateServer);
        $updateServerEditor->update($data);
    }

    /**
     * Parses a stream containing info from a packages_update.xml.
     *
     * @return array<string, PackageInfo>
     * @throws SystemException
     */
    private function parsePackageUpdateXML(PackageUpdateServer $updateServer, string $content, string $apiVersion): array
    {
        $isTrustedServer = $updateServer->isTrustedServer();

        // load xml document
        $xml = new XML();
        $xml->loadXML('packageUpdateServer.xml', $content);
        $xpath = $xml->xpath();

        $allNewPackages = [];
        $packages = $xpath->query('/ns:section/ns:package');
        /** @var \DOMElement $package */
        foreach ($packages as $package) {
            if (!Package::isValidPackageName($package->getAttribute('name'))) {
                throw new SystemException("'" . $package->getAttribute('name') . "' is not a valid package name.");
            }

            $name = $package->getAttribute('name');
            if (\strpos($name, 'com.woltlab.') === 0 && !$isTrustedServer) {
                if (\ENABLE_DEBUG_MODE !== 0 && \ENABLE_DEVELOPER_TOOLS !== 0) {
                    throw new SystemException("The server '" . $updateServer->serverURL . "' attempted to provide an official WoltLab package, but is not authorized.");
                }

                // silently ignore this package to avoid unexpected errors for regular users
                continue;
            }

            $allNewPackages[$name] = $this->parsePackageUpdateXMLBlock($updateServer, $xpath, $package, $apiVersion);
        }

        return $allNewPackages;
    }

    /**
     * Parses the xml structure from a packages_update.xml.
     *
     * @return PackageInfo
     * @throws  PackageValidationException
     */
    private function parsePackageUpdateXMLBlock(
        PackageUpdateServer $updateServer,
        \DOMXPath $xpath,
        \DOMElement $package,
        string $apiVersion
    ): array {
        // define default values
        $packageInfo = [
            'author' => '',
            'authorURL' => '',
            'isApplication' => 0,
            'packageDescription' => '',
            'versions' => [],
            'pluginStoreFileID' => 0,
        ];

        // parse package information
        $elements = $xpath->query('./ns:packageinformation/*', $package);
        foreach ($elements as $element) {
            \assert($element instanceof \DOMElement);
            switch ($element->tagName) {
                case 'packagename':
                    $packageInfo['packageName'] = $element->textContent;
                    break;

                case 'packagedescription':
                    $packageInfo['packageDescription'] = $element->textContent;
                    break;

                case 'isapplication':
                    $packageInfo['isApplication'] = \intval($element->textContent);
                    break;

                case 'pluginStoreFileID':
                    if ($updateServer->isWoltLabStoreServer()) {
                        $packageInfo['pluginStoreFileID'] = \intval($element->textContent);
                    }
                    break;
            }
        }

        // parse author information
        $elements = $xpath->query('./ns:authorinformation/*', $package);
        foreach ($elements as $element) {
            \assert($element instanceof \DOMElement);
            switch ($element->tagName) {
                case 'author':
                    $packageInfo['author'] = $element->textContent;
                    break;

                case 'authorurl':
                    $packageInfo['authorURL'] = $element->textContent;
                    break;
            }
        }

        $key = '';
        if ($this->hasAuthCode) {
            if ($updateServer->isWoltLabUpdateServer()) {
                $key = 'woltlab';
            } elseif ($updateServer->isWoltLabStoreServer()) {
                $key = 'pluginstore';
            }
        }

        $packageName = $package->getAttribute('name');

        // parse versions
        $elements = $xpath->query('./ns:versions/ns:version', $package);
        /** @var \DOMElement $element */
        foreach ($elements as $element) {
            $versionNo = $element->getAttribute('name');

            $isAccessible = ($element->getAttribute('accessible') === 'true') ? 1 : 0;
            if ($key !== '' && $element->getAttribute('requireAuth') === 'true') {
                if (isset($this->purchasedVersions[$key][$packageName])) {
                    if ($this->purchasedVersions[$key][$packageName] === '*') {
                        $isAccessible = 1;
                    } else {
                        $isAccessible = (Package::compareVersion(
                            $versionNo,
                            $this->purchasedVersions[$key][$packageName] . '.99',
                            '<='
                        ) ? 1 : 0);
                    }
                } else {
                    $isAccessible = 0;
                }
            }

            $packageInfo['versions'][$versionNo] = ['isAccessible' => $isAccessible];

            $children = $xpath->query('child::*', $element);
            /** @var \DOMElement $child */
            foreach ($children as $child) {
                switch ($child->tagName) {
                    case 'fromversions':
                        $fromversions = $xpath->query('child::*', $child);
                        foreach ($fromversions as $fromversion) {
                            if ($fromversion->textContent === '*') {
                                continue;
                            }

                            $packageInfo['versions'][$versionNo]['fromversions'][] = $fromversion->textContent;
                        }
                        break;

                    case 'timestamp':
                        $packageInfo['versions'][$versionNo]['packageDate'] = $child->textContent;
                        break;

                    case 'file':
                        $packageInfo['versions'][$versionNo]['file'] = $child->textContent;
                        break;

                    case 'isjqueryfree':
                        if ($updateServer->isWoltLabStoreServer()) {
                            $packageInfo['versions'][$versionNo]['isJqueryFree'] = $child->textContent === '1';
                        }
                        break;

                    case 'requiredpackages':
                        $requiredPackages = $xpath->query('child::*', $child);

                        /** @var \DOMElement $requiredPackage */
                        foreach ($requiredPackages as $requiredPackage) {
                            $minVersion = $requiredPackage->getAttribute('minversion');
                            $required = $requiredPackage->textContent;

                            $packageInfo['versions'][$versionNo]['requiredPackages'][$required] = [];
                            if (!empty($minVersion)) {
                                $packageInfo['versions'][$versionNo]['requiredPackages'][$required]['minversion'] = $minVersion;
                            }
                        }
                        break;

                    case 'suggestedpackages':
                        $suggestedPackages = [];

                        // The list is never validated against an XSD, and a duplicate would violate the
                        // unique key of the multi-row insert, which compares case-insensitively.
                        foreach ($xpath->query('child::*', $child) as $suggestedPackage) {
                            $suggestion = $suggestedPackage->textContent;
                            $normalizedSuggestion = \strtolower($suggestion);
                            if (
                                !Package::isValidPackageName($suggestion)
                                || $normalizedSuggestion === \strtolower($packageName)
                                || isset($suggestedPackages[$normalizedSuggestion])
                            ) {
                                continue;
                            }

                            $suggestedPackages[$normalizedSuggestion] = $suggestion;
                        }

                        $packageInfo['versions'][$versionNo]['suggestedPackages'] = \array_values($suggestedPackages);
                        break;

                    case 'excludedpackages':
                        $excludedpackages = $xpath->query('child::*', $child);
                        /** @var \DOMElement $excludedPackage */
                        foreach ($excludedpackages as $excludedPackage) {
                            $exclusion = $excludedPackage->textContent;
                            $version = $excludedPackage->getAttribute('version');

                            $packageInfo['versions'][$versionNo]['excludedPackages'][$exclusion] = [
                                'version' => $version,
                            ];
                        }
                        break;

                    case 'license':
                        $packageInfo['versions'][$versionNo]['license'] = [
                            'license' => $child->textContent,
                            'licenseURL' => $child->hasAttribute('url') ? $child->getAttribute('url') : '',
                        ];
                        break;

                    case 'compatibility':
                        if ($apiVersion !== '3.1') {
                            continue 2;
                        }

                        $packageInfo['versions'][$versionNo]['compatibility'] = [];

                        /** @var \DOMElement $compatibleVersion */
                        foreach ($xpath->query('child::*', $child) as $compatibleVersion) {
                            if ($compatibleVersion->nodeName === 'api' && $compatibleVersion->hasAttribute('version')) {
                                $versionNumber = $compatibleVersion->getAttribute('version');
                                if (!\preg_match('~^(?:201[7-9]|20[2-9][0-9])$~', $versionNumber)) {
                                    if (\ENABLE_DEBUG_MODE !== 0 && \ENABLE_DEVELOPER_TOOLS !== 0) {
                                        throw new PackageValidationException(
                                            PackageValidationException::INVALID_API_VERSION,
                                            ['version' => $versionNumber]
                                        );
                                    } else {
                                        continue;
                                    }
                                }

                                $packageInfo['versions'][$versionNo]['compatibility'][] = $versionNumber;
                            }
                        }
                        break;
                }
            }
        }

        return $packageInfo;
    }

    /**
     * Updates information parsed from a packages_update.xml into the database.
     *
     * @param array<string, PackageInfo> $allNewPackages
     */
    private function savePackageUpdates(array $allNewPackages, int $packageUpdateServerID): void
    {
        $excludedPackagesParameters = $requirementInserts = $fromversionInserts = $suggestionInserts = $packageInserts = $versionInserts = [];
        foreach ($allNewPackages as $identifier => $packageData) {
            $packageInserts[] = [
                $packageUpdateServerID,
                $identifier,
                $packageData['packageName'],
                $packageData['packageDescription'],
                $packageData['author'],
                $packageData['authorURL'],
                $packageData['isApplication'],
                $packageData['pluginStoreFileID'],
            ];
        }
        $this->insertRows(
            'wcf1_package_update',
            ['packageUpdateServerID', 'package', 'packageName', 'packageDescription', 'author', 'authorURL', 'isApplication', 'pluginStoreFileID'],
            $packageInserts
        );

        $sql = "SELECT  packageUpdateID, package
                FROM    wcf1_package_update
                WHERE   packageUpdateServerID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$packageUpdateServerID]);
        $packageUpdateIDs = $statement->fetchMap('package', 'packageUpdateID');

        foreach ($allNewPackages as $package => $packageData) {
            foreach ($packageData['versions'] as $packageVersion => $versionData) {
                $versionInserts[] = [
                    $versionData['file'] ?? '',
                    $versionData['license']['license'] ?? '',
                    $versionData['license']['licenseURL'] ?? '',
                    $versionData['isAccessible'] !== 0 ? 1 : 0,
                    ($versionData['isJqueryFree'] ?? false) === true ? 1 : 0,
                    $versionData['packageDate'],
                    $packageUpdateIDs[$package],
                    $packageVersion,
                ];
            }
        }
        $this->insertRows(
            'wcf1_package_update_version',
            ['filename', 'license', 'licenseURL', 'isAccessible', 'isJqueryFree', 'packageDate', 'packageUpdateID', 'packageVersion'],
            $versionInserts
        );

        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add('packageUpdateID IN (?)', [\array_values($packageUpdateIDs)]);
        $sql = "SELECT  packageUpdateVersionID, packageUpdateID, packageVersion
                FROM    wcf1_package_update_version
                {$conditions}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditions->getParameters());
        $packageUpdateVersions = [];
        while ($row = $statement->fetchArray()) {
            if (!isset($packageUpdateVersions[$row['packageUpdateID']])) {
                $packageUpdateVersions[$row['packageUpdateID']] = [];
            }

            $packageUpdateVersions[$row['packageUpdateID']][$row['packageVersion']] = $row['packageUpdateVersionID'];
        }

        foreach ($allNewPackages as $package => $packageData) {
            foreach ($packageData['versions'] as $packageVersion => $versionData) {
                $packageUpdateID = $packageUpdateIDs[$package];
                $packageUpdateVersionID = $packageUpdateVersions[$packageUpdateID][$packageVersion];

                if (isset($versionData['requiredPackages'])) {
                    foreach ($versionData['requiredPackages'] as $requiredIdentifier => $required) {
                        $requirementInserts[] = [
                            $packageUpdateVersionID,
                            $requiredIdentifier,
                            $required['minversion'] ?? '',
                        ];
                    }
                }

                // The API compatibility versions are deprecated, any package that exposes them must
                // exclude at most `com.woltlab.wcf` in version `6.0.0 Alpha 1`.
                if (isset($versionData['compatibility']) && $versionData['compatibility'] !== []) {
                    $excludeCore60 = '6.0.0 Alpha 1';
                    $coreExclude = $versionData['excludedPackages']['com.woltlab.wcf']['version'] ?? null;
                    if ($coreExclude === null || Package::compareVersion($coreExclude, $excludeCore60, '>')) {
                        $versionData['excludedPackages']['com.woltlab.wcf'] = ['version' => $excludeCore60];
                    }
                }

                if (isset($versionData['excludedPackages'])) {
                    foreach ($versionData['excludedPackages'] as $excludedIdentifier => $exclusion) {
                        $excludedPackagesParameters[] = [
                            $packageUpdateVersionID,
                            $excludedIdentifier,
                            $exclusion['version'],
                        ];
                    }
                }

                if (isset($versionData['fromversions'])) {
                    foreach ($versionData['fromversions'] as $fromversion) {
                        $fromversionInserts[] = [
                            $packageUpdateVersionID,
                            $fromversion,
                        ];
                    }
                }

                if (isset($versionData['suggestedPackages'])) {
                    foreach ($versionData['suggestedPackages'] as $suggestedIdentifier) {
                        $suggestionInserts[] = [
                            $packageUpdateVersionID,
                            $suggestedIdentifier,
                        ];
                    }
                }
            }
        }

        $this->insertRows(
            'wcf1_package_update_requirement',
            ['packageUpdateVersionID', 'package', 'minversion'],
            $requirementInserts
        );
        $this->insertRows(
            'wcf1_package_update_exclusion',
            ['packageUpdateVersionID', 'excludedPackage', 'excludedPackageVersion'],
            $excludedPackagesParameters
        );
        $this->insertRows(
            'wcf1_package_update_fromversion',
            ['packageUpdateVersionID', 'fromversion'],
            $fromversionInserts
        );
        $this->insertRows(
            'wcf1_package_update_suggestion',
            ['packageUpdateVersionID', 'package'],
            $suggestionInserts
        );
    }

    /**
     * Inserts the rows using multi-row `INSERT` statements, which avoids one
     * database round trip per row for the tens of thousands of rows of the
     * Plugin-Store's list.
     *
     * @param list<string> $columns
     * @param list<list<mixed>> $rows
     */
    private function insertRows(string $tableName, array $columns, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $placeholders = '(' . \implode(', ', \array_fill(0, \count($columns), '?')) . ')';
        $columnList = \implode(', ', $columns);

        WCF::getDB()->beginTransaction();
        foreach (\array_chunk($rows, 500) as $batch) {
            $sql = "INSERT INTO {$tableName}
                                ({$columnList})
                    VALUES      " . \implode(', ', \array_fill(0, \count($batch), $placeholders));
            $statement = WCF::getDB()->prepare($sql);
            $statement->execute(\array_merge(...$batch));
        }
        WCF::getDB()->commitTransaction();
    }

    /**
     * Returns a list of available updates for installed packages.
     *
     * @return mixed[]
     * @throws SystemException
     */
    public function getAvailableUpdates(bool $removeRequirements = true, bool $removeOlderMinorReleases = false): array
    {
        $updates = [];

        // get update server data
        $updateServers = PackageUpdateServer::getActiveUpdateServers();
        $packageUpdateServerIDs = \array_keys($updateServers);
        if ($packageUpdateServerIDs === []) {
            return $updates;
        }

        // get existing packages and their versions
        $existingPackages = [];
        $sql = "SELECT  packageID, package, packageDescription, packageName,
                        packageVersion, packageDate, author, authorURL, isApplication
                FROM    wcf1_package";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute();
        while ($row = $statement->fetchArray()) {
            $existingPackages[$row['package']][] = $row;
        }

        if ($existingPackages === []) {
            return $updates;
        }

        // get all update versions
        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add("pu.packageUpdateServerID IN (?)", [$packageUpdateServerIDs]);
        $conditions->add("package IN (
            SELECT  DISTINCT package
            FROM    wcf1_package
        )");

        $sql = "SELECT      pu.packageUpdateID, pu.packageUpdateServerID, pu.package,
                            puv.packageUpdateVersionID, puv.packageDate, puv.filename, puv.packageVersion
                FROM        wcf1_package_update pu
                INNER JOIN  wcf1_package_update_version puv
                ON          puv.packageUpdateID = pu.packageUpdateID
                        AND puv.isAccessible = 1
                {$conditions}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditions->getParameters());
        while ($row = $statement->fetchArray()) {
            if (!isset($existingPackages[$row['package']])) {
                if (\ENABLE_DEBUG_MODE !== 0 && \ENABLE_DEVELOPER_TOOLS !== 0) {
                    throw new SystemException("Invalid package update data, identifier '" . $row['package'] . "' does not match any installed package (case-mismatch).");
                }

                // case-mismatch, skip the update
                continue;
            }

            // test version
            foreach ($existingPackages[$row['package']] as $existingVersion) {
                if (Package::compareVersion($existingVersion['packageVersion'], $row['packageVersion'], '<')) {
                    // package data
                    if (!isset($updates[$existingVersion['packageID']])) {
                        $existingVersion['versions'] = [];
                        $updates[$existingVersion['packageID']] = $existingVersion;
                    }

                    // version data
                    if (!isset($updates[$existingVersion['packageID']]['versions'][$row['packageVersion']])) {
                        $updates[$existingVersion['packageID']]['versions'][$row['packageVersion']] = [
                            'packageDate' => $row['packageDate'],
                            'packageVersion' => $row['packageVersion'],
                            'servers' => [],
                        ];
                    }

                    // server data
                    $updates[$existingVersion['packageID']]['versions'][$row['packageVersion']]['servers'][] = [
                        'packageUpdateID' => $row['packageUpdateID'],
                        'packageUpdateServerID' => $row['packageUpdateServerID'],
                        'packageUpdateVersionID' => $row['packageUpdateVersionID'],
                        'filename' => $row['filename'],
                    ];
                }
            }
        }

        // sort package versions
        // and remove old versions
        foreach ($updates as $packageID => $data) {
            \uksort($updates[$packageID]['versions'], ['wcf\data\package\Package', 'compareVersion']);
            $updates[$packageID]['version'] = \end($updates[$packageID]['versions']);
        }

        // remove requirements of application packages
        if ($removeRequirements) {
            foreach ($existingPackages as $instances) {
                foreach ($instances as $instance) {
                    if ($instance['isApplication'] !== 0 && isset($updates[$instance['packageID']])) {
                        $updates = $this->removeUpdateRequirements(
                            $updates,
                            $updates[$instance['packageID']]['version']['servers'][0]['packageUpdateVersionID']
                        );
                    }
                }
            }
        }

        // remove older minor releases from list, e.g. only display 1.0.2, even if 1.0.1 is available
        if ($removeOlderMinorReleases) {
            foreach ($updates as &$updateData) {
                $highestVersions = [];
                foreach ($updateData['versions'] as $versionNumber => $dummy) {
                    if (\preg_match('~^(\d+\.\d+)\.~', $versionNumber, $matches)) {
                        $major = $matches[1];
                        if (isset($highestVersions[$major])) {
                            if (Package::compareVersion($highestVersions[$major], $versionNumber, '<')) {
                                // version is newer, discard current version
                                unset($updateData['versions'][$highestVersions[$major]]);
                                $highestVersions[$major] = $versionNumber;
                            } else {
                                // version is lower, discard
                                unset($updateData['versions'][$versionNumber]);
                            }
                        } else {
                            $highestVersions[$major] = $versionNumber;
                        }
                    }
                }
            }
            unset($updateData);
        }

        return $updates;
    }

    /**
     * Removes unnecessary updates of requirements from the list of available updates.
     *
     * @param mixed[] $updates
     * @return mixed[]
     */
    private function removeUpdateRequirements(array $updates, int $packageUpdateVersionID): array
    {
        $sql = "SELECT      pur.package, pur.minversion, p.packageID
                FROM        wcf1_package_update_requirement pur
                LEFT JOIN   wcf1_package p
                ON          p.package = pur.package
                WHERE       pur.packageUpdateVersionID = ?";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$packageUpdateVersionID]);
        while ($row = $statement->fetchArray()) {
            if (isset($updates[$row['packageID']])) {
                $updates = $this->removeUpdateRequirements(
                    $updates,
                    $updates[$row['packageID']]['version']['servers'][0]['packageUpdateVersionID']
                );
                if (
                    Package::compareVersion(
                        $row['minversion'],
                        $updates[$row['packageID']]['version']['packageVersion'],
                        '>='
                    )
                ) {
                    unset($updates[$row['packageID']]);
                }
            }
        }

        return $updates;
    }

    /**
     * Returns package update versions of the specified package.
     *
     * @return mixed[]
     * @throws  SystemException
     */
    public function getPackageUpdateVersions(string $package, string $version = ''): array
    {
        $packageUpdateServerIDs = [];
        foreach (PackageUpdateServer::getActiveUpdateServers() as $packageUpdateServer) {
            $packageUpdateServerIDs[] = $packageUpdateServer->packageUpdateServerID;
        }

        // get newest package version
        if (empty($version)) {
            $version = $this->getNewestPackageVersion($package);
        }

        if ($version === null) {
            throw new SystemException("Cannot find the package '" . $package . "'");
        }

        // get versions
        $conditions = new PreparedStatementConditionBuilder();
        $conditions->add('pu.package = ?', [$package]);
        $conditions->add('puv.packageVersion = ?', [$version]);
        $conditions->add('puv.isAccessible = ?', [1]);
        $conditions->add('pus.packageUpdateServerID IN (?)', [$packageUpdateServerIDs]);

        $sql = "SELECT      puv.*, pu.*, pus.serverURL, pus.loginUsername, pus.loginPassword
                FROM        wcf1_package_update_version puv
                LEFT JOIN   wcf1_package_update pu
                ON          pu.packageUpdateID = puv.packageUpdateID
                LEFT JOIN   wcf1_package_update_server pus
                ON          pus.packageUpdateServerID = pu.packageUpdateServerID
                {$conditions}";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute($conditions->getParameters());
        $versions = $statement->fetchAll(\PDO::FETCH_ASSOC);

        if ($versions === []) {
            throw new SystemException("Cannot find the package '" . $package . "' in version '" . $version . "'");
        }

        return $versions;
    }

    /**
     * Returns the newest available version of a package.
     */
    public function getNewestPackageVersion(string $package): ?string
    {
        // get all versions
        $versions = [];
        $sql = "SELECT  packageVersion
                FROM    wcf1_package_update_version
                WHERE   packageUpdateID IN (
                            SELECT  packageUpdateID
                            FROM    wcf1_package_update
                            WHERE   package = ?
                        )";
        $statement = WCF::getDB()->prepare($sql);
        $statement->execute([$package]);
        while ($row = $statement->fetchArray()) {
            $versions[$row['packageVersion']] = $row['packageVersion'];
        }

        // sort by version number
        \usort($versions, [Package::class, 'compareVersion']);

        // take newest (last)
        return \array_pop($versions);
    }

    /**
     * Stores the filename of a download in session.
     */
    public function cacheDownload(string $package, string $version, string $filename): void
    {
        $cachedDownloads = WCF::getSession()->getVar('cachedPackageUpdateDownloads');
        if (!\is_array($cachedDownloads)) {
            $cachedDownloads = [];
        }

        // store in session
        $cachedDownloads[$package . '@' . $version] = $filename;
        WCF::getSession()->register('cachedPackageUpdateDownloads', $cachedDownloads);
    }
}
