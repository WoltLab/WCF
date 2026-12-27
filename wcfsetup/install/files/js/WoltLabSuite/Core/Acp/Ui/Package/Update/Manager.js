/**
 * Allows the selection of packages for an update and starts the update.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2022 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */
define(["require", "exports", "tslib", "../PrepareInstallation"], function (require, exports, tslib_1, PrepareInstallation_1) {
    "use strict";
    Object.defineProperty(exports, "__esModule", { value: true });
    exports.setup = setup;
    PrepareInstallation_1 = tslib_1.__importDefault(PrepareInstallation_1);
    class AcpUiPackageUpdateManager {
        installation = new PrepareInstallation_1.default();
        packages = new Map();
        submitButton;
        constructor() {
            this.submitButton = document.getElementById("packageUpdateSubmitButton");
            this.submitButton.addEventListener("click", (event) => {
                event.preventDefault();
                void this.startUpdate();
            });
            this.initPackages();
        }
        initPackages() {
            document.querySelectorAll(".packageUpdate").forEach((element) => {
                const checkbox = element.querySelector('input[type="checkbox"]');
                checkbox?.addEventListener("change", () => this.updateSubmitButtonState());
                this.packages.set(element, checkbox);
            });
        }
        updateSubmitButtonState() {
            let disableButton = true;
            this.packages.forEach((checkbox) => {
                if (checkbox === null || checkbox.checked) {
                    disableButton = false;
                }
            });
            this.submitButton.disabled = disableButton;
        }
        getSelectedPackages() {
            const packages = {};
            this.packages.forEach((checkbox, element) => {
                if (checkbox === null || checkbox.checked) {
                    packages[element.dataset.package] = element.dataset.version;
                }
            });
            return packages;
        }
        async startUpdate() {
            const packages = this.getSelectedPackages();
            if (Object.keys(packages).length === 0) {
                return;
            }
            this.submitButton.disabled = true;
            try {
                await this.installation.startUpdate(packages);
            }
            finally {
                this.submitButton.disabled = false;
            }
        }
    }
    let acpUiPackageUpdateManager;
    function setup() {
        if (acpUiPackageUpdateManager === undefined) {
            acpUiPackageUpdateManager = new AcpUiPackageUpdateManager();
        }
    }
});
