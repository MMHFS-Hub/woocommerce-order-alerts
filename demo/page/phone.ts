/** One message, as the plugin wrote it for Slack or Telegram. */
export type Note = { place: "slack" | "telegram"; text: string };

const NAMES = { slack: "Slack", telegram: "Telegram" };
const MOST = 12;

/** Slack marks with signs, Telegram with HTML. The phone needs plain text. */
function plain(text: string) {
  const box = document.createElement("textarea");
  box.innerHTML = text
    .replace(/<([^|>]+)\|([^>]+)>/g, "$2")
    .replace(/<a [^>]+>|<\/a>|<\/?b>/g, "");
  return box.value.split("\n");
}

/** The shop is in Pakistan. Its day on this page starts at 11:20. */
const ZONE = "Asia/Karachi";
function untilOpening() {
  const [hours, minutes] = new Date()
    .toLocaleTimeString("en-GB", { timeZone: ZONE })
    .split(":")
    .map(Number);
  return (11 * 60 + 20 - hours! * 60 - minutes!) * 60;
}

export class Phone {
  private readonly root: HTMLElement;
  private readonly list: HTMLElement;
  /** Seconds between the clock of the shop and the real one. */
  shift = untilOpening();

  constructor(root: HTMLElement) {
    this.root = root;
    this.list = root.querySelector("#messages")!;
    this.tick();
    setInterval(() => this.tick(), 1000);
  }

  tick() {
    const now = new Date(Date.now() + this.shift * 1000);
    this.root.querySelector("#time")!.textContent = now.toLocaleTimeString(
      "en-GB",
      { hour: "2-digit", minute: "2-digit", timeZone: ZONE },
    );
    this.root.querySelector("#date")!.textContent = now.toLocaleDateString(
      "en-US",
      { weekday: "long", month: "long", day: "numeric", timeZone: ZONE },
    );
  }

  show({ place, text }: Note) {
    const [title = "", ...lines] = plain(text);
    const item = document.createElement("li");
    item.className = "new";
    item.dataset["place"] = place;
    const name = document.createElement("span");
    name.textContent = NAMES[place];
    const strong = document.createElement("strong");
    strong.textContent = title.replace(/^\*|\*$/g, "");
    item.append(name, strong);
    // The last line is the link to the order. On the phone, the message is it.
    for (const line of lines.slice(0, -1)) {
      const p = document.createElement("p");
      p.textContent = line;
      item.append(p);
    }
    this.list.prepend(item);
    while (this.list.children.length > MOST)
      this.list.lastElementChild!.remove();

    this.root.classList.remove("shakes");
    void this.root.offsetWidth;
    this.root.classList.add("shakes");
  }
}
