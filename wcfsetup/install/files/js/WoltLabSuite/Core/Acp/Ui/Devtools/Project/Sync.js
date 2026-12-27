define(["require", "exports", "WoltLabSuite/Core/Language", "WoltLabSuite/Core/Component/Snackbar", "WoltLabSuite/Core/Api/Devtools/Projects/SyncPackageInstallationPlugin", "WoltLabSuite/Core/Api/Devtools/Projects/SyncVersion"], function (require, exports, Language_1, Snackbar_1, SyncPackageInstallationPlugin_1, SyncVersion_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.init = init;
    class AcpUiDevtoolsProjectSync {
        buttons = new Map();
        buttonStatus = new Map();
        buttonSyncAll = document.getElementById("devtoolsSyncAll");
        container = document.getElementById("syncPipMatches");
        #fullSyncQueue;
        projectId;
        #allowUnsafe = false;
        #isFullSync = false;
        constructor(projectId, fullSyncQueue) {
            this.projectId = projectId;
            this.#fullSyncQueue = fullSyncQueue;
            const restrictedSync = document.getElementById("syncShowOnlyMatches");
            restrictedSync.addEventListener("change", () => {
                this.container.classList.toggle("jsShowOnlyMatches");
            });
            const showUnsafePips = document.getElementById("syncShowUnsafePips");
            const updateUnsafePips = () => {
                this.#allowUnsafe = showUnsafePips.checked;
                this.container.classList.toggle("jsHideUnsafePips", !showUnsafePips.checked);
            };
            showUnsafePips.addEventListener("change", () => updateUnsafePips());
            // Browsers may restore the checked state on reload.
            updateUnsafePips();
            this.container
                .querySelectorAll(".jsHasPipTargets:not(.jsSkipTargetDetection)")
                .forEach((pip) => {
                const pluginName = pip.dataset.pluginName;
                this.container
                    .querySelectorAll(`.jsHasPipTargets[data-plugin-name="${pluginName}"] .jsInvokePip`)
                    .forEach((button) => {
                    const target = button.dataset.target;
                    button.addEventListener("click", (event) => {
                        event.preventDefault();
                        if (this.#isFullSync) {
                            return;
                        }
                        void this.#syncTarget(pluginName, target);
                    });
                    const identifier = this.getButtonIdentifier(pluginName, target);
                    this.buttons.set(identifier, button);
                    this.buttonStatus.set(identifier, this.container.querySelector(`.jsHasPipTargets[data-plugin-name="${pluginName}"] .jsInvokePipResult[data-target="${target}"]`));
                });
            });
            this.buttonSyncAll.addEventListener("click", () => void this.#syncAll());
        }
        async #syncTarget(pluginName, target) {
            if (await this.#sync(pluginName, target)) {
                (0, Snackbar_1.showDefaultSuccessSnackbar)();
            }
        }
        async #syncAll() {
            if (this.#isFullSync) {
                return;
            }
            this.#isFullSync = true;
            this.buttonSyncAll.classList.add("disabled");
            try {
                for (const [pluginName, target] of this.#fullSyncQueue) {
                    if (!(await this.#sync(pluginName, target))) {
                        return;
                    }
                }
                await (0, SyncVersion_1.syncVersion)(this.projectId);
                (0, Snackbar_1.showDefaultSuccessSnackbar)();
            }
            finally {
                this.#isFullSync = false;
                this.buttonSyncAll.classList.remove("disabled");
            }
        }
        /**
         * Returns true if the target has been synced.
         */
        async #sync(pluginName, target) {
            const identifier = this.getButtonIdentifier(pluginName, target);
            const button = this.buttons.get(identifier);
            const status = this.buttonStatus.get(identifier);
            button.disabled = true;
            status.innerHTML = '<fa-icon name="spinner" solid></fa-icon>';
            try {
                let invokeAgain;
                do {
                    const result = await (0, SyncPackageInstallationPlugin_1.syncPackageInstallationPlugin)(this.projectId, pluginName, target, this.#allowUnsafe);
                    if (result === undefined) {
                        return false;
                    }
                    if (!result.ok) {
                        this.#showFailure(status, () => result.unwrap());
                        return false;
                    }
                    status.innerHTML = result.value.timeElapsed;
                    invokeAgain = result.value.invokeAgain;
                } while (invokeAgain);
            }
            catch (error) {
                // The global handler for rejected promises shows the details.
                this.#showFailure(status, () => {
                    throw error;
                });
                return false;
            }
            finally {
                button.disabled = false;
            }
            return true;
        }
        #showFailure(status, showDetails) {
            status.innerHTML = `<a href="#">${(0, Language_1.getPhrase)("wcf.acp.devtools.sync.status.failure")}</a>`;
            status.querySelector("a").addEventListener("click", (event) => {
                event.preventDefault();
                // eslint-disable-next-line @typescript-eslint/require-await
                void (async () => showDetails())();
            });
        }
        getButtonIdentifier(pluginName, target) {
            return `${pluginName}-${target}`;
        }
    }
    let acpUiDevtoolsProjectSync;
    function init(projectId, fullSyncQueue) {
        if (!acpUiDevtoolsProjectSync) {
            acpUiDevtoolsProjectSync = new AcpUiDevtoolsProjectSync(projectId, fullSyncQueue);
        }
    }
});
