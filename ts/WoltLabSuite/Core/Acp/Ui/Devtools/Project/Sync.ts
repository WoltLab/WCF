import { getPhrase } from "WoltLabSuite/Core/Language";
import { showDefaultSuccessSnackbar } from "WoltLabSuite/Core/Component/Snackbar";
import { syncPackageInstallationPlugin } from "WoltLabSuite/Core/Api/Devtools/Projects/SyncPackageInstallationPlugin";
import { syncVersion } from "WoltLabSuite/Core/Api/Devtools/Projects/SyncVersion";

type PendingPip = [string, string];

class AcpUiDevtoolsProjectSync {
  private readonly buttons = new Map<string, HTMLButtonElement>();
  private readonly buttonStatus = new Map<string, HTMLElement>();
  private readonly buttonSyncAll: HTMLButtonElement = document.getElementById("devtoolsSyncAll") as HTMLButtonElement;
  private readonly container = document.getElementById("syncPipMatches")!;
  readonly #fullSyncQueue: PendingPip[];
  private readonly projectId: number;
  #allowUnsafe = false;
  #isFullSync = false;

  constructor(projectId: number, fullSyncQueue: PendingPip[]) {
    this.projectId = projectId;
    this.#fullSyncQueue = fullSyncQueue;

    const restrictedSync = document.getElementById("syncShowOnlyMatches") as HTMLInputElement;
    restrictedSync.addEventListener("change", () => {
      this.container.classList.toggle("jsShowOnlyMatches");
    });

    const showUnsafePips = document.getElementById("syncShowUnsafePips") as HTMLInputElement;
    const updateUnsafePips = () => {
      this.#allowUnsafe = showUnsafePips.checked;
      this.container.classList.toggle("jsHideUnsafePips", !showUnsafePips.checked);
    };
    showUnsafePips.addEventListener("change", () => updateUnsafePips());
    // Browsers may restore the checked state on reload.
    updateUnsafePips();

    this.container
      .querySelectorAll(".jsHasPipTargets:not(.jsSkipTargetDetection)")
      .forEach((pip: HTMLTableRowElement) => {
        const pluginName = pip.dataset.pluginName!;

        this.container
          .querySelectorAll(`.jsHasPipTargets[data-plugin-name="${pluginName}"] .jsInvokePip`)
          .forEach((button: HTMLButtonElement) => {
            const target = button.dataset.target!;

            button.addEventListener("click", (event) => {
              event.preventDefault();

              if (this.#isFullSync) {
                return;
              }

              void this.#syncTarget(pluginName, target);
            });

            const identifier = this.getButtonIdentifier(pluginName, target);
            this.buttons.set(identifier, button);
            this.buttonStatus.set(
              identifier,
              this.container.querySelector(
                `.jsHasPipTargets[data-plugin-name="${pluginName}"] .jsInvokePipResult[data-target="${target}"]`,
              ) as HTMLElement,
            );
          });
      });

    this.buttonSyncAll.addEventListener("click", () => void this.#syncAll());
  }

  async #syncTarget(pluginName: string, target: string): Promise<void> {
    if (await this.#sync(pluginName, target)) {
      showDefaultSuccessSnackbar();
    }
  }

  async #syncAll(): Promise<void> {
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

      await syncVersion(this.projectId);

      showDefaultSuccessSnackbar();
    } finally {
      this.#isFullSync = false;
      this.buttonSyncAll.classList.remove("disabled");
    }
  }

  /**
   * Returns true if the target has been synced.
   */
  async #sync(pluginName: string, target: string): Promise<boolean> {
    const identifier = this.getButtonIdentifier(pluginName, target);
    const button = this.buttons.get(identifier)!;
    const status = this.buttonStatus.get(identifier)!;

    button.disabled = true;
    status.innerHTML = '<fa-icon name="spinner" solid></fa-icon>';

    try {
      let invokeAgain: boolean;
      do {
        const result = await syncPackageInstallationPlugin(this.projectId, pluginName, target, this.#allowUnsafe);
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
    } catch (error) {
      // The global handler for rejected promises shows the details.
      this.#showFailure(status, () => {
        throw error;
      });

      return false;
    } finally {
      button.disabled = false;
    }

    return true;
  }

  #showFailure(status: HTMLElement, showDetails: () => never): void {
    status.innerHTML = `<a href="#">${getPhrase("wcf.acp.devtools.sync.status.failure")}</a>`;
    status.querySelector("a")!.addEventListener("click", (event) => {
      event.preventDefault();

      // eslint-disable-next-line @typescript-eslint/require-await
      void (async () => showDetails())();
    });
  }

  private getButtonIdentifier(pluginName: string, target: string): string {
    return `${pluginName}-${target}`;
  }
}

let acpUiDevtoolsProjectSync: AcpUiDevtoolsProjectSync;

export function init(projectId: number, fullSyncQueue: PendingPip[]): void {
  if (!acpUiDevtoolsProjectSync) {
    acpUiDevtoolsProjectSync = new AcpUiDevtoolsProjectSync(projectId, fullSyncQueue);
  }
}
