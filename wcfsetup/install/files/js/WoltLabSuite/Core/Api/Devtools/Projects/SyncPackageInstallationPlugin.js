/**
 * Syncs a single target of a package installation plugin from a devtools project
 * into the installation.
 *
 * @author    Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license   GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since     6.3
 * @woltlabExcludeBundle all
 */
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "../../Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.syncPackageInstallationPlugin = syncPackageInstallationPlugin;
    /**
     * Resolves to `undefined` if the request was aborted by leaving the page.
     */
    async function syncPackageInstallationPlugin(projectId, pluginName, target, allowUnsafe) {
        let response;
        try {
            response = (await (0, Backend_1.prepareRequest)(`${window.WSC_RPC_API_URL}core/devtools/projects/${projectId}/sync`)
                .post({ pluginName, target, allowUnsafe })
                .fetchAsJson());
        }
        catch (e) {
            return (0, Result_1.apiResultFromError)(e);
        }
        if (response === undefined) {
            return undefined;
        }
        return (0, Result_1.apiResultFromValue)(response);
    }
});
