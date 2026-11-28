// One deterministic traffic simulation shared by the browser and Cloudflare Worker.
export const TRAFFIC = Object.freeze({
  easy: Object.freeze({ carsPerSecond: 1, spawnRate: 1000, speed: 520, carSize: 1.5 }),
  medium: Object.freeze({ carsPerSecond: 1, spawnRate: 1000, speed: 740, carSize: 1.5 }),
  hard: Object.freeze({ carsPerSecond: 2, spawnRate: 1000, speed: 980, carSize: 1.5 })
});

const MAX_LANES = 25;
const CAR_START_Y = -120;
const CAR_HEIGHT = 120;
const CHICKEN_Y = 500;
const CHICKEN_HALF = 40;

export function carRandom(seed, tick, slot) {
  let h = 2166136261;
  const input = seed + ':' + tick + ':' + slot;
  for (let i = 0; i < input.length; i++) {
    h ^= input.charCodeAt(i);
    h = Math.imul(h, 16777619);
  }
  h ^= h >>> 16;
  h = Math.imul(h, 0x7feb352d);
  h ^= h >>> 15;
  h = Math.imul(h, 0x846ca68b);
  h ^= h >>> 16;
  return h >>> 0;
}

export function buildCarSchedule(seed, diff, roundStart, fromTick, toTick) {
  const cfg = TRAFFIC[diff];
  if (!cfg || !seed || !Number.isFinite(roundStart)) return [];
  const items = [];
  for (let tick = Math.max(0, fromTick); tick <= toTick; tick++) {
    for (let slot = 0; slot < cfg.carsPerSecond; slot++) {
      const random = carRandom(seed, tick, slot);
      let lane = 1 + (random % MAX_LANES);
      if (slot > 0) {
        const firstLane = 1 + (carRandom(seed, tick, 0) % MAX_LANES);
        if (lane === firstLane) lane = lane % MAX_LANES + 1;
      }
      items.push({
        carId: tick + '-' + slot,
        spawnTime: roundStart + tick * cfg.spawnRate,
        lane,
        speed: cfg.speed,
        carSize: cfg.carSize
      });
    }
  }
  return items;
}

// Collision is evaluated only against schedule entries supplied by the server.
export function collisionAt(schedule, lane, landingAt) {
  return schedule.some((car) => {
    if (car.lane !== lane) return false;
    const elapsed = (landingAt - car.spawnTime) / 1000;
    if (elapsed < 0) return false;
    const top = CAR_START_Y + elapsed * car.speed;
    return top < CHICKEN_Y + CHICKEN_HALF && top + CAR_HEIGHT > CHICKEN_Y - CHICKEN_HALF;
  });
}

// Server-side replay uses the same schedule generator and the same collision function.
export function collisionFromSeed(seed, diff, roundStart, lane, landingAt) {
  const cfg = TRAFFIC[diff];
  if (!cfg || !seed || !Number.isFinite(roundStart)) return false;
  const around = Math.floor((landingAt - roundStart) / cfg.spawnRate);
  const schedule = buildCarSchedule(seed, diff, roundStart, around - 3, around + 1);
  return collisionAt(schedule, lane, landingAt);
}
