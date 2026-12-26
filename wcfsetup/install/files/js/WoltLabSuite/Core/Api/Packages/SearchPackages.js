/**
 * Searches for packages that can be installed from the package servers.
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
    exports.searchPackages = searchPackages;
    /**
     * Resolves to `undefined` if the request was aborted through `signal`.
     */
    async function searchPackages(query, signal) {
        const url = new URL(`${window.WSC_RPC_API_URL}core/packages/search`);
        url.searchParams.set("query", query);
        const request = (0, Backend_1.prepareRequest)(url).get().disableLoadingIndicator();
        const abortController = request.getAbortController();
        signal.addEventListener("abort", () => abortController.abort(), { once: true });
        let response;
        try {
            response = (await request.fetchAsJson());
        }
        catch (e) {
            if (signal.aborted) {
                return undefined;
            }
            return (0, Result_1.apiResultFromError)(e);
        }
        if (response === undefined) {
            return undefined;
        }
        return (0, Result_1.apiResultFromValue)(response);
    }
});
