export type TrafficDifficulty = "easy" | "medium" | "hard";
export interface CarScheduleItem {
  carId: string;
  spawnTime: number;
  lane: number;
  speed: number;
  carSize: number;
  crash?: boolean;
}
export const TRAFFIC: Readonly<Record<TrafficDifficulty, Readonly<{
  carsPerSecond: number; spawnRate: number; speed: number; carSize: number; death: number;
}>>>;
export const MAX_LANES: number;
export const CAR_START_Y: number;
export const CAR_HEIGHT: number;
export const CHICKEN_Y: number;
export const CHICKEN_HALF: number;
export function crashAt(diff: TrafficDifficulty, u: number): number;
export function crashStepFromSeed(seed: string, diff: TrafficDifficulty): number;
export function buildCrashCar(seed: string, diff: TrafficDifficulty, lane: number, landingAt: number): CarScheduleItem | null;
export function carRandom(seed: string, tick: number, slot: number): number;
export function buildCarSchedule(seed: string, diff: TrafficDifficulty, roundStart: number, fromTick: number, toTick: number): CarScheduleItem[];
export function collisionAt(schedule: CarScheduleItem[], lane: number, landingAt: number): boolean;
export function collisionFromSeed(seed: string, diff: TrafficDifficulty, roundStart: number, lane: number, landingAt: number): boolean;
