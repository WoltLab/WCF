/**
 * Searches while the user types in the page header.
 *
 * @author Marcel Werk
 * @copyright 2001-2026 WoltLab GmbH
 * @license GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 * @since 6.3
 * @woltlabExcludeBundle tiny
 */
define(["require", "exports", "WoltLabSuite/Core/Ajax/Backend", "WoltLabSuite/Core/Api/Result"], function (require, exports, Backend_1, Result_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.quickSearch = quickSearch;
    /**
     * Resolves to `undefined` if the request was aborted through `signal`.
     */
    async function quickSearch(query, scope, signal) {
        const url = new URL(`${window.WSC_RPC_API_URL}core/search/quick`);
        url.searchParams.set("q", query);
        url.searchParams.set("type", scope.type);
        for (const [key, value] of Object.entries(scope.parameters)) {
            url.searchParams.set(`parameters[${key}]`, value);
        }
        const request = (0, Backend_1.prepareRequest)(url).get().allowCaching().disableLoadingIndicator();
        const abortController = request.getAbortController();
        if (signal.aborted) {
            return undefined;
        }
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
