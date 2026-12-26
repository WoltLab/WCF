/**
 * Refreshes the lists of the packages that are available on the package servers.
 *
 * @author Alexander Ebert
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "WoltLabSuite/Core/Api/Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.refreshPackageDatabase = refreshPackageDatabase;
    async function refreshPackageDatabase() {
        try {
            await (0, Backend_1.prepareRequest)(`${window.WSC_RPC_API_URL}core/packages/refresh`)
                .post()
                .disableLoadingIndicator()
                .fetchAsJson();
        }
        catch (e) {
            return (0, Result_1.apiResultFromError)(e);
        }
        return (0, Result_1.apiResultFromValue)([]);
    }
});
