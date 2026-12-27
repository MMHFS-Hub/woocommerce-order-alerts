import "@fontsource-variable/bricolage-grotesque/opsz.css";
import "./style.css";
import { Bell } from "./bell.ts";
import { Phone } from "./phone.ts";
import { type News, Shop } from "./shop.ts";
import { ding, hasSound, setSound } from "./sound.ts";

const find = <T extends HTMLElement = HTMLElement>(selector: string) =>
  document.querySelector<T>(selector)!;

const phone = new Phone(find("#phone"));
const bell = new Bell(find<HTMLCanvasElement>("#bell"), ding);
const why = find("#why");
const actions = find("#actions");
const opening = find("#opening");
const narrow = matchMedia("(max-width: 63.99rem)");
let shop: Shop | null = null;
let isDown = false;
let isNight = false;

// ------------------------------------------------------- what can happen

const PEOPLE = [
  ["Sara", "Khan", "PK"],
  ["Lena", "Vogt", "DE"],
  ["Ayesha", "Malik", "PK"],
  ["James", "Reed", "US"],
  ["Noor", "Fatima", "GB"],
  ["Emre", "Demir", "TR"],
];
const THINGS = ["large-mug", "olive-mug", "spice-jar", "serving-dish"];
let number = 0;

/** The next customer, as PHP. JSON is also PHP, when it only has lists. */
function customer() {
  const [first, last, country] = PEOPLE[number++ % PEOPLE.length]!;
  return `['${first}', '${last}', '${country}', '${first!.toLowerCase()}@example.com']`;
}

/** Two minutes later, so that the last message is long gone. */
const LATER = "update_option( 'ghanti_shift', ghanti_shift() + 120 );";
const TIME = "echo ghanti_shift();";

/** Lets something happen in the shop, and moves the clock of the phone. */
async function happen(code: string) {
  if (!shop) return;
  const shift = Number(await shop.run(`${code} ghanti_work(); ${TIME}`));
  if (Number.isFinite(shift)) phone.shift = shift;
  phone.tick();
}

type Action = { name: () => string; run: () => Promise<void> };

const ACTIONS: Action[] = [
  {
    name: () => "Sell two mugs",
    async run() {
      await happen(
        `${LATER} ghanti_order( ['large-mug' => 2], ${customer()}, 'Please wrap it as a gift.' );`,
      );
      explain(
        isDown
          ? "Slack does not answer. The order is written down, and goes out when Slack is back."
          : isNight
            ? "Nobody has to wake up for two mugs. This one waits for the morning."
            : "The customer had the thank-you page before this message went out.",
      );
    },
  },
  {
    name: () => "A big order from Dubai",
    async run() {
      await happen(
        `${LATER} ghanti_order( ['four-bowls' => 6, 'serving-dish' => 4], ['Omar', 'Ali', 'AE', 'omar@example.com'] );`,
      );
      explain(
        isNight
          ? "A rule says: from $300, it rings at night too. The normal message waits."
          : "Two rules fit. Slack gets the order, and Telegram says in other words what to do.",
      );
    },
  },
  {
    name: () => "20 orders in one minute",
    async run() {
      const orders = Array.from({ length: 19 }, () => {
        const thing = THINGS[number % THINGS.length];
        return `ghanti_order( ['${thing}' => ${1 + (number % 3)}], ${customer()} );`;
      });
      await happen(
        `${LATER} ghanti_order( ['spice-jar' => 1], ${customer()} );`,
      );
      await happen(orders.join(" "));
      await happen("update_option( 'ghanti_shift', ghanti_shift() + 61 );");
      explain(
        isDown || isNight
          ? "All of them are written down, and will come as one message."
          : "The first one rings at once. The other 19 come together, so the phone stays calm.",
      );
    },
  },
  {
    name: () => (isDown ? "Slack is back" : "Slack goes down"),
    async run() {
      isDown = !isDown;
      const list = isDown ? "['slack']" : "[]";
      await happen(
        `update_option( 'ghanti_down', ${list} ); ${isDown ? "" : LATER}`,
      );
      explain(
        isDown
          ? "Now Slack does not answer any more. Let somebody order."
          : "Slack is back, and nothing is lost.",
      );
    },
  },
  {
    name: () => (isNight ? "Make it morning" : "Make it night"),
    async run() {
      const before = alerts;
      isNight = !isNight;
      document.body.classList.toggle("night", isNight);
      await happen(`ghanti_make_it( '${isNight ? "02:14" : "07:00"}' );`);
      explain(
        isNight
          ? "It is 2:14 at night in the shop. Let somebody order."
          : alerts > before
            ? "Seven o'clock. One message tells about the whole night."
            : "Seven o'clock. Nobody has ordered in the night.",
      );
    },
  },
];

function explain(text: string) {
  why.textContent = text;
}

function showActions() {
  actions.replaceChildren(
    ...ACTIONS.map(({ name, run }, index) => {
      const button = document.createElement("button");
      button.type = "button";
      button.textContent = name();
      button.disabled = !shop;
      button.dataset["action"] = String(index);
      button.addEventListener("click", async () => {
        actions
          .querySelectorAll("button")
          .forEach((one) => (one.disabled = true));
        button.classList.add("busy");
        try {
          await run();
          await refresh();
        } finally {
          showActions();
        }
      });
      return button;
    }),
  );
}

// ------------------------------------------------------- what the shop says

let alerts = 0;
function onNews(news: News) {
  if (news.kind === "arrived") {
    if (narrow.matches)
      find("#phone").scrollIntoView({ behavior: "smooth", block: "center" });
    phone.show(news);
    bell.ring();
    alerts++;
    count.textContent = String(alerts);
    count.hidden = false;
  }
  // Somebody has ordered by hand. The page does what the server does each minute.
  if (news.kind === "order" && !actions.querySelector(".busy"))
    setTimeout(async () => {
      const before = alerts;
      await happen(LATER);
      explain(
        alerts > before
          ? "That was your order. A real shop sends the message in the same way."
          : "Your order is written down. The message goes out later.",
      );
    }, 300);
}

// ------------------------------------------------------- the pages of the shop

const ADMIN = "/wp-admin/admin.php?page=order-alerts";
const TABS = [
  ["The shop", () => "/"],
  ["Rules", () => `${ADMIN}&now=${Date.now()}`],
  ["Places and night", () => `${ADMIN}&now=${Date.now()}#places`],
  ["All alerts", () => `${ADMIN}&now=${Date.now()}#book`],
] as const;
let tab = 0;
const count = document.createElement("b");
count.hidden = true;

const tabs = TABS.map(([name], index) => {
  const button = document.createElement("button");
  button.type = "button";
  button.textContent = name;
  button.setAttribute("aria-pressed", String(index === 0));
  if (index === TABS.length - 1) button.append(count);
  button.addEventListener("click", () => void openTab(index));
  return button;
});
find("#tabs").append(...tabs);

async function openTab(index: number) {
  tab = index;
  tabs.forEach((one, i) =>
    one.setAttribute("aria-pressed", String(i === index)),
  );
  await shop?.goTo(TABS[index]![1]());
}

/** The list of all alerts shows the newest ones. */
async function refresh() {
  if (tab === TABS.length - 1) await openTab(tab);
}

// ------------------------------------------------------- the shop opens

const shutter = find("#shutter");
showActions();
explain("The shop opens in a moment. Then let somebody order.");

/** The shutter goes up a little while things arrive, and all the way at the end. */
function lift(percent: number) {
  opening.textContent = `The shop opens, ${Math.round(percent)}%`;
  shutter.style.setProperty("--up", `${Math.min(percent, 96) * 0.22}%`);
}

async function openShop() {
  try {
    shop = await Shop.open(find<HTMLIFrameElement>("#shop"), lift, onNews);
    await happen("ghanti_make_it( '11:20' );");
    find("#window").classList.add("open");
    explain("The shop is open. Let somebody order.");
    showActions();
  } catch (problem) {
    console.error(problem);
    opening.textContent =
      "The shop could not open in this browser. It needs a computer with a newer Chrome, Edge, Firefox or Safari.";
    explain("The pictures in the README show how it looks.");
  }
}
void openShop();

const sound = find("#sound");
sound.addEventListener("click", () => {
  setSound(!hasSound());
  sound.setAttribute("aria-pressed", String(hasSound()));
  sound.textContent = hasSound() ? "Sound on" : "Sound off";
  if (hasSound()) bell.ring(0.6);
});
find("#bell").addEventListener("click", () => bell.ring());
