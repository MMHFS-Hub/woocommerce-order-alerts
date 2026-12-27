import { mkdir, readdir, readFile, writeFile } from "node:fs/promises";
import { zipSync } from "fflate";

/** Packs the plugin, and the small shop around it, as the browser needs them. */
const PLUGIN = [
  "order-alerts.php",
  "uninstall.php",
  "LICENSE",
  "README.md",
  "src",
  "assets",
];
const SHOP = {
  "demo/shop/ghanti.php": "mu-plugins/ghanti.php",
  "demo/shop/theme": "themes/mitti",
  "demo/shop/products": "uploads/products",
};

type Files = Record<string, Uint8Array>;

async function add(files: Files, from: string, to: string) {
  const inside = await readdir(from).catch(() => null);
  if (!inside) {
    files[to] = await readFile(from);
    return;
  }
  for (const name of inside)
    await add(files, `${from}/${name}`, `${to}/${name}`);
}

const [plugin, shop]: [Files, Files] = [{}, {}];
for (const name of PLUGIN) await add(plugin, name, `order-alerts/${name}`);
for (const [from, to] of Object.entries(SHOP)) await add(shop, from, to);

await mkdir("demo/public/shop", { recursive: true });
await writeFile("demo/public/shop/order-alerts.zip", zipSync(plugin));
await writeFile("demo/public/shop/shop.zip", zipSync(shop));
