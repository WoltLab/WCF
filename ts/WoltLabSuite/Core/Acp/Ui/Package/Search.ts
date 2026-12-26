/**
 * Search interface for the package server lists.
 *
 * @author      Alexander Ebert
 * @copyright   2001-2019 WoltLab GmbH
 * @license     GNU Lesser General Public License <http://opensource.org/licenses/lgpl-license.php>
 */

import AcpUiPackagePrepareInstallation from "./PrepareInstallation";
import { showErrorMessage } from "WoltLabSuite/Core/Acp/Component/Package/ErrorMessage";
import { refreshPackageDatabase } from "WoltLabSuite/Core/Api/Packages/RefreshPackageDatabase";
import { searchPackages } from "WoltLabSuite/Core/Api/Packages/SearchPackages";
import { promiseMutex } from "WoltLabSuite/Core/Helper/PromiseMutex";

type Status = "idle" | "loading" | "noResults" | "refreshDatabase" | "showResults";

interface SearchOptions {
  delay: number;
  minLength: number;
}

class AcpUiPackageSearch {
  private abortController?: AbortController = undefined;
  private readonly input: HTMLInputElement;
  private readonly installation: AcpUiPackagePrepareInstallation;
  private isBusy = false;
  private isFirstRequest = true;
  private lastValue = "";
  private options: SearchOptions;
  private readonly resultList: HTMLElement;
  private readonly resultListContainer: HTMLElement;
  private readonly resultCounter: HTMLElement;
  private timerDelay?: number = undefined;

  constructor() {
    this.input = document.getElementById("packageSearchInput") as HTMLInputElement;
    this.installation = new AcpUiPackagePrepareInstallation();
    this.options = {
      delay: 300,
      minLength: 3,
    };
    this.resultList = document.getElementById("packageSearchResultList")!;
    this.resultListContainer = document.getElementById("packageSearchResultContainer")!;
    this.resultCounter = document.getElementById("packageSearchResultCounter")!;

    this.input.addEventListener("keyup", () => this.keyup());
  }

  private keyup(): void {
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

  private async refreshDatabase(): Promise<void> {
    this.isBusy = true;

    try {
      const result = await refreshPackageDatabase();
      if (!result.ok && result.error.param === "benchmark") {
        showErrorMessage(result.error.code);
      } else {
        result.unwrap();

        this.isFirstRequest = false;
      }
    } finally {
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

  private async search(value: string): Promise<void> {
    const abortController = new AbortController();
    this.abortController = abortController;

    try {
      const result = await searchPackages(value, abortController.signal);
      if (result === undefined || abortController.signal.aborted) {
        return;
      }

      this.showResults(result.unwrap());
    } catch (e) {
      if (!abortController.signal.aborted) {
        this.lastValue = "";
        this.setStatus("idle");
      }

      throw e;
    }
  }

  private showResults({ count, template }: { count: number; template: string }): void {
    if (count === 0) {
      this.setStatus("noResults");
      return;
    }

    this.resultList.innerHTML = template;
    this.resultCounter.textContent = count.toString();

    this.setStatus("showResults");

    const callback = promiseMutex((button: HTMLAnchorElement) => {
      return this.installation.start(button.dataset.package!, button.dataset.packageVersion!);
    });
    this.resultList.querySelectorAll<HTMLAnchorElement>(".jsInstallPackage").forEach((button) => {
      button.addEventListener("click", (event) => {
        event.preventDefault();

        if (callback(button)) {
          button.blur();
        }
      });
    });
  }

  private setStatus(status: Status): void {
    this.resultListContainer.dataset.status = status;
  }
}

export = AcpUiPackageSearch;
