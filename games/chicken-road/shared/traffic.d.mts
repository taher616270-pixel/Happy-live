export type TrafficDifficulty = "easy" | "medium" | "hard";
export interface CarScheduleItem {
  carId: string;
  spawnTime: number;
  lane: number;
  speed: number;
  carSize: number;
}
export const TRAFFIC: Readonly<Record<TrafficDifficulty, Readonly<{
  carsPerSecond: number; spawnRate: number; speed: number; carSize: number;
}>>>;
export function carRandom(seed: string, tick: number, slot: number): number;
export function buildCarSchedule(seed: string, diff: TrafficDifficulty, roundStart: number, fromTick: number, toTick: number): CarScheduleItem[];
export function collisionAt(schedule: CarScheduleItem[], lane: number, landingAt: number): boolean;
export function collisionFromSeed(seed: string, diff: TrafficDifficulty, roundStart: number, lane: number, landingAt: number): boolean;
