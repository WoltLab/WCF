/**
 * Search interface for the package server lists.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
define(["require", "exports", "tslib", "./PrepareInstallation", "WoltLabSuite/Core/Acp/Component/Package/ErrorMessage", "WoltLabSuite/Core/Api/Packages/RefreshPackageDatabase", "WoltLabSuite/Core/Api/Packages/SearchPackages", "WoltLabSuite/Core/Helper/PromiseMutex"], function (require, exports, tslib_1, PrepareInstallation_1, ErrorMessage_1, RefreshPackageDatabase_1, SearchPackages_1, PromiseMutex_1) {
    "use strict";
    PrepareInstallation_1 = tslib_1.__importDefault(PrepareInstallation_1);
    class AcpUiPackageSearch {
        abortController = undefined;
        input;
        installation;
        isBusy = false;
        isFirstRequest = true;
        lastValue = "";
        options;
        resultList;
        resultListContainer;
        resultCounter;
        timerDelay = undefined;
        constructor() {
            this.input = document.getElementById("packageSearchInput");
            this.installation = new PrepareInstallation_1.default();
            this.options = {
                delay: 300,
                minLength: 3,
            };
            this.resultList = document.getElementById("packageSearchResultList");
            this.resultListContainer = document.getElementById("packageSearchResultContainer");
            this.resultCounter = document.getElementById("packageSearchResultCounter");
            this.input.addEventListener("keyup", () => this.keyup());
        }
        keyup() {
            const value = this.input.value.trim();
            if (this.lastValue === value) {
                return;
            }
            this.lastValue = value;
            window.clearTimeout(this.timerDelay);
            this.abortController?.abort();
            if (value.length < this.options.minLength) {
                this.setStatus("idle");
                return;
            }
            if (this.isFirstRequest) {
                this.setStatus("refreshDatabase");
                if (!this.isBusy) {
                    void this.refreshDatabase();
                }
                return;
            }
            this.timerDelay = window.setTimeout(() => {
                this.setStatus("loading");
                void this.search(value);
            }, this.options.delay);
        }
        async refreshDatabase() {
            this.isBusy = true;
            try {
                const result = await (0, RefreshPackageDatabase_1.refreshPackageDatabase)();
                if (!result.ok && result.error.param === "benchmark") {
                    (0, ErrorMessage_1.showErrorMessage)(result.error.code);
                }
                else {
                    result.unwrap();
                    this.isFirstRequest = false;
                }
            }
            finally {
                this.isBusy = false;
                // Forces the next input to be processed, even if the value remains the same.
                this.lastValue = "";
                if (this.isFirstRequest) {
                    this.setStatus("idle");
                }
            }
            if (!this.isFirstRequest) {
                this.keyup();
            }
        }
        async search(value) {
            const abortController = new AbortController();
            this.abortController = abortController;
            try {
                const result = await (0, SearchPackages_1.searchPackages)(value, abortController.signal);
                if (result === undefined || abortController.signal.aborted) {
                    return;
                }
                this.showResults(result.unwrap());
            }
            catch (e) {
                if (!abortController.signal.aborted) {
                    this.lastValue = "";
                    this.setStatus("idle");
                }
                throw e;
            }
        }
        showResults({ count, template }) {
            if (count === 0) {
                this.setStatus("noResults");
                return;
            }
            this.resultList.innerHTML = template;
            this.resultCounter.textContent = count.toString();
            this.setStatus("showResults");
            const callback = (0, PromiseMutex_1.promiseMutex)((button) => {
                return this.installation.start(button.dataset.package, button.dataset.packageVersion);
            });
            this.resultList.querySelectorAll(".jsInstallPackage").forEach((button) => {
                button.addEventListener("click", (event) => {
                    event.preventDefault();
                    if (callback(button)) {
                        button.blur();
                    }
                });
            });
        }
        setStatus(status) {
            this.resultListContainer.dataset.status = status;
        }
    }
    return AcpUiPackageSearch;
});
