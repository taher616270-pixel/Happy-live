export const state = {
 token: "", socket: null, round: null, balance: 0, phase: "offline",
 bets: { 1: null, 2: null }, autoSent: { 1: "", 2: "" },
 serverOffset: 0, player: null, muted: false, bots: [], history: [],
 ready: false, generation: 0, retryTimer: 0, gsapTicker: null
};
export function resetConnection() {
 state.generation++;
 if (state.socket) { try { state.socket.close(); } catch {} }
 state.socket = null; state.ready = false; state.phase = "offline";
 return state.generation;
}