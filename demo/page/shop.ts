import type { PlaygroundClient } from "@wp-playground/client";
import { ProgressTracker } from "@php-wasm/progress";
import seed from "../shop/seed.php?raw";

/**
 * A real WordPress with a real WooCommerce, in an iframe. PHP and the database
 * run as WebAssembly in the browser of the visitor. WordPress makes this
 * possible with its Playground.
 */
const HOME = "https://playground.wordpress.net";

/** What the shop tells the page. See demo/shop/ghanti.php. */
export type News =
  | { kind: "order" }
  | { kind: "arrived" | "refused"; place: "slack" | "telegram"; text: string };

export class Shop {
  private readonly client: PlaygroundClient;

  private constructor(client: PlaygroundClient) {
    this.client = client;
  }

  static async open(
    iframe: HTMLIFrameElement,
    onProgress: (percent: number) => void,
    onNews: (news: News) => void,
  ) {
    // The library has to fit to the page that it talks to, so both come from
    // the same place.
    const { startPlaygroundWeb } = (await import(
      /* @vite-ignore */ `${HOME}/client/index.js`
    )) as typeof import("@wp-playground/client");
    const file = (name: string) => ({
      resource: "url" as const,
      url: new URL(`./shop/${name}`, location.href).href,
    });
    const progressTracker = new ProgressTracker();
    progressTracker.addEventListener("progress", ((
      event: CustomEvent<{ progress: number }>,
    ) => onProgress(event.detail.progress)) as EventListener);

    const client = await startPlaygroundWeb({
      iframe,
      remoteUrl: `${HOME}/remote.html`,
      progressTracker: progressTracker as never,
      disableProgressBar: true,
      blueprint: {
        preferredVersions: { php: "8.4", wp: "latest" },
        login: true,
        landingPage: "/",
        steps: [
          {
            step: "unzip",
            zipFile: file("shop.zip"),
            extractToPath: "/wordpress/wp-content",
          },
          {
            step: "installPlugin",
            pluginData: {
              resource: "wordpress.org/plugins",
              slug: "woocommerce",
            },
          },
          { step: "installPlugin", pluginData: file("order-alerts.zip") },
          { step: "runPHP", code: seed },
        ],
      },
    });
    await client.onMessage((data) => onNews(JSON.parse(data) as News));
    return new Shop(client);
  }

  /** Runs a few lines of PHP in the shop, and gives back what they print. */
  async run(code: string) {
    const { text } = await this.client.run({
      code: `<?php require_once '/wordpress/wp-load.php'; ${code}`,
    });
    return text;
  }

  goTo(path: string) {
    return this.client.goTo(path);
  }
}
