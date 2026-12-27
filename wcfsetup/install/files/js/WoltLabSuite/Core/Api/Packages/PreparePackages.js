/**
 * Downloads packages including their requirements and creates the queue for their
 * installation or update.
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
    exports.preparePackages = preparePackages;
    /**
     * `packages` maps the package identifier to the version, an empty string selects
     * the newest version. Resolves to `undefined` if the request was aborted by
     * leaving the page.
     *
     * Errors that are meant for the user are reported as the error code. Their
     * parameter is `unknownPackage` if a package is not available on any package
     * server and `preparation` for all other reasons.
     */
    async function preparePackages(action, packages, authData) {
        const payload = { action, packages };
        if (authData !== undefined) {
            payload.authData = authData;
        }
        let response;
        try {
            response = (await (0, Backend_1.prepareRequest)(`${window.WSC_RPC_API_URL}core/packages/prepare`).post(payload).fetchAsJson());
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
