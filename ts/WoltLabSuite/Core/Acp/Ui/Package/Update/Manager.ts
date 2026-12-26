/**
 * Allows the selection of packages for an update and starts the update.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2022 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

import AcpUiPackagePrepareInstallation from "../PrepareInstallation";

class AcpUiPackageUpdateManager {
  private readonly installation = new AcpUiPackagePrepareInstallation();
  private readonly packages = new Map<HTMLElement, HTMLInputElement | null>();
  private readonly submitButton: HTMLButtonElement;

  constructor() {
    this.submitButton = document.getElementById("packageUpdateSubmitButton") as HTMLButtonElement;

    this.submitButton.addEventListener("click", (event) => {
      event.preventDefault();

      void this.startUpdate();
    });

    this.initPackages();
  }

  private initPackages(): void {
    document.querySelectorAll(".packageUpdate").forEach((element: HTMLElement) => {
      const checkbox = element.querySelector<HTMLInputElement>('input[type="checkbox"]');
      checkbox?.addEventListener("change", () => this.updateSubmitButtonState());

      this.packages.set(element, checkbox);
    });
  }

  private updateSubmitButtonState(): void {
    let disableButton = true;
    this.packages.forEach((checkbox) => {
      if (checkbox === null || checkbox.checked) {
        disableButton = false;
      }
    });

    this.submitButton.disabled = disableButton;
  }

  private getSelectedPackages(): Record<string, string> {
    const packages = {};
    this.packages.forEach((checkbox, element) => {
      if (checkbox === null || checkbox.checked) {
        packages[element.dataset.package!] = element.dataset.version!;
      }
    });

    return packages;
  }

  private async startUpdate(): Promise<void> {
    const packages = this.getSelectedPackages();
    if (Object.keys(packages).length === 0) {
      return;
    }

    this.submitButton.disabled = true;
    try {
      await this.installation.startUpdate(packages);
    } finally {
      this.submitButton.disabled = false;
    }
  }
}

let acpUiPackageUpdateManager: AcpUiPackageUpdateManager;
export function setup(): void {
  if (acpUiPackageUpdateManager === undefined) {
    acpUiPackageUpdateManager = new AcpUiPackageUpdateManager();
  }
}
