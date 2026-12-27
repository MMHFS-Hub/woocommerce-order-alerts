import angles from "./bell.json" with { type: "json" };

/** How often the bell swings in a second, and how fast it gets calm. */
const SPEED = 2 * Math.PI * 1.55;
const CALM = 0.85;

/**
 * The brass bell. It was photographed at 33 angles, and swings by the laws of a
 * pendulum. Each time the clapper hits, it rings.
 */
export class Bell {
  private readonly canvas: HTMLCanvasElement;
  private readonly pen: CanvasRenderingContext2D;
  private readonly photo = new Image();
  private angle = 0;
  private speed = 0;
  private last = 0;
  private shown = -1;
  private readonly onHit: (loud: number) => void;

  constructor(canvas: HTMLCanvasElement, onHit: (loud: number) => void) {
    this.canvas = canvas;
    this.pen = canvas.getContext("2d")!;
    this.onHit = onHit;
    canvas.width = angles.width;
    canvas.height = angles.height;
    this.photo.src = "./photos/bell.webp";
    void this.photo.decode().then(
      () => {
        this.draw();
        canvas.dataset["ready"] = "";
      },
      () => {},
    );
  }

  /** Somebody pulls at the bell. */
  ring(strength = 1) {
    const isCalm = Math.abs(this.speed) < 1 && Math.abs(this.angle) < 0.5;
    this.speed += 175 * strength * (this.speed < 0 ? -1 : 1);
    if (isCalm) {
      this.last = performance.now();
      requestAnimationFrame(this.tick);
    }
  }

  private readonly tick = (now: number) => {
    // Small steps, so that a slow screen does not change how it swings.
    let left = Math.min(0.05, (now - this.last) / 1000);
    this.last = now;
    while (left > 0) {
      const step = Math.min(0.004, left);
      const before = this.speed;
      this.speed -= (SPEED * SPEED * this.angle + 2 * CALM * this.speed) * step;
      this.angle += this.speed * step;
      left -= step;
      const isTurning = before * this.speed <= 0;
      if (isTurning && Math.abs(this.angle) > 7)
        this.onHit(Math.min(1, Math.abs(this.angle) / 18));
    }
    this.draw();
    if (Math.abs(this.speed) > 0.6 || Math.abs(this.angle) > 0.3)
      requestAnimationFrame(this.tick);
    else {
      this.angle = this.speed = 0;
      this.draw();
    }
  };

  private draw() {
    const { width, height, columns, step, count } = angles;
    const middle = (count - 1) / 2;
    const index = Math.max(
      0,
      Math.min(count - 1, Math.round(this.angle / step + middle)),
    );
    if (index === this.shown || !this.photo.naturalWidth) return;
    this.shown = index;
    this.pen.clearRect(0, 0, width, height);
    this.pen.drawImage(
      this.photo,
      (index % columns) * width,
      Math.floor(index / columns) * height,
      width,
      height,
      0,
      0,
      width,
      height,
    );
  }
}
