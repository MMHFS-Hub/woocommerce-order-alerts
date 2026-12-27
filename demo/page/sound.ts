/** The voice of a small brass bell: how high, how loud, how long. */
const TONES = [
  [0.5, 0.16, 2.6],
  [1, 0.5, 2.2],
  [1.19, 0.26, 1.5],
  [1.51, 0.18, 1.3],
  [2.01, 0.34, 1.0],
  [2.74, 0.2, 0.7],
  [3.76, 0.14, 0.42],
  [5.42, 0.09, 0.22],
] as const;
const HEIGHT = 1240;

let context: AudioContext | null = null;
let isOn = true;

export const hasSound = () => isOn;
export function setSound(on: boolean) {
  isOn = on;
}

/** Rings once. Browsers allow this after the first click on the page. */
export function ding(loud: number) {
  if (!isOn) return;
  context ??= new AudioContext();
  if (context.state === "suspended") void context.resume();
  const now = context.currentTime;
  const out = context.createGain();
  out.gain.value = 0.16 * loud * loud;
  out.connect(context.destination);

  for (const [ratio, level, seconds] of TONES) {
    // Two tones close together tremble a little, like real metal.
    for (const off of [-0.9, 0.9]) {
      const tone = context.createOscillator();
      const gain = context.createGain();
      tone.frequency.value = HEIGHT * ratio + off;
      gain.gain.setValueAtTime(0, now);
      gain.gain.linearRampToValueAtTime(level, now + 0.002);
      gain.gain.exponentialRampToValueAtTime(0.0001, now + seconds);
      tone.connect(gain).connect(out);
      tone.start(now);
      tone.stop(now + seconds);
    }
  }
}
