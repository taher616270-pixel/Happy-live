// TGParty room identity enrichment, read only from tables that already
// exist: profiles (country_code/gender), user_levels + level_tiers
// (wealth = sender type 2, charm = receiver type 1, charge = type 5,
// exactly as levels_api computes them), and mall_packs worn items
// (frame ware_type 4, bubble 5, profile card 28; is_used = 1 and not
// expired). Nothing is invented: a missing row, table or picture stays
// "" / 0 so the room renders the honest empty state.

export interface RoomUserIdentity {
  countryCode: string;
  gender: string;
  wealthLevel: number;
  wealthBadgeUrl: string;
  charmLevel: number;
  charmBadgeUrl: string;
  chargeLevel: number;
  frameUrl: string;
  bubbleUrl: string;
  profileFrameUrl: string;
}

export const EMPTY_ROOM_USER_IDENTITY: RoomUserIdentity = {
  countryCode: "",
  gender: "",
  wealthLevel: 0,
  wealthBadgeUrl: "",
  charmLevel: 0,
  charmBadgeUrl: "",
  chargeLevel: 0,
  frameUrl: "",
  bubbleUrl: "",
  profileFrameUrl: ""
};

const TYPE_CHARM = 1; // receiver الجاذبية
const TYPE_WEALTH = 2; // sender الثراء
const TYPE_CHARGE = 5; // الشحن

const WARE_FRAME = 4;
const WARE_BUBBLE = 5;
const WARE_PROFILE_FRAME = 28;

// D1 caps bound parameters per statement; audience can reach 100 users.
const ID_CHUNK = 50;

type Tier = { type: number; level: number; exp: number; img: string };

/** Same ladder rule as levels_api.levelForExp: 0 until the first tier. */
function levelForExp(tiers: Tier[], exp: number): { level: number; badge: string } {
  let level = 0;
  for (const tier of tiers) {
    if (exp >= tier.exp) level = tier.level;
    else break;
  }
  return { level, badge: tiers.find((t) => t.level === level)?.img ?? "" };
}

function chunks(ids: string[]): string[][] {
  const out: string[][] = [];
  for (let i = 0; i < ids.length; i += ID_CHUNK) out.push(ids.slice(i, i + ID_CHUNK));
  return out;
}

/**
 * Identity for every requested user id. Each source is read separately
 * and a failure (e.g. a migration not applied yet) leaves that part
 * empty instead of breaking the room contract.
 */
export async function loadRoomUserIdentities(
  db: D1Database,
  userIds: string[]
): Promise<Map<string, RoomUserIdentity>> {
  const ids = [...new Set(userIds.filter((id) => typeof id === "string" && id.length > 0))];
  const identities = new Map<string, RoomUserIdentity>();
  for (const id of ids) identities.set(id, { ...EMPTY_ROOM_USER_IDENTITY });
  if (ids.length === 0) return identities;

  // profiles: country_code / gender.
  try {
    for (const part of chunks(ids)) {
      const placeholders = part.map(() => "?").join(",");
      const rows = await db.prepare(
        "SELECT user_id, country_code, gender FROM profiles WHERE user_id IN (" + placeholders + ")"
      ).bind(...part).all<{ user_id: string; country_code: string | null; gender: string | null }>();
      for (const row of rows.results ?? []) {
        const identity = identities.get(row.user_id);
        if (!identity) continue;
        identity.countryCode = row.country_code ?? "";
        identity.gender = row.gender ?? "";
      }
    }
  } catch { /* profiles columns are baseline; keep empty on failure */ }

  // user_levels exp + level_tiers ladders -> wealth/charm/charge levels.
  try {
    const tierRows = await db.prepare(
      "SELECT type, level, exp, img FROM level_tiers ORDER BY type, level"
    ).all<Tier>();
    const tiers = tierRows.results ?? [];
    const wealthTiers = tiers.filter((t) => t.type === TYPE_WEALTH);
    const charmTiers = tiers.filter((t) => t.type === TYPE_CHARM);
    const chargeTiers = tiers.filter((t) => t.type === TYPE_CHARGE);

    type ExpRow = {
      user_id: string; exp: number;
      sender_exp: number | null; receiver_exp: number | null; charge_exp: number | null;
    };
    const expRows: ExpRow[] = [];
    for (const part of chunks(ids)) {
      const placeholders = part.map(() => "?").join(",");
      try {
        const rows = await db.prepare(
          "SELECT user_id, exp, sender_exp, receiver_exp, charge_exp FROM user_levels WHERE user_id IN (" + placeholders + ")"
        ).bind(...part).all<ExpRow>();
        expRows.push(...(rows.results ?? []));
      } catch {
        // Migration 0077 not applied yet: legacy single exp is wealth.
        const rows = await db.prepare(
          "SELECT user_id, exp, charge_exp FROM user_levels WHERE user_id IN (" + placeholders + ")"
        ).bind(...part).all<{ user_id: string; exp: number; charge_exp: number | null }>();
        for (const row of rows.results ?? []) {
          expRows.push({ ...row, sender_exp: null, receiver_exp: null });
        }
      }
    }
    for (const row of expRows) {
      const identity = identities.get(row.user_id);
      if (!identity) continue;
      const wealth = levelForExp(wealthTiers, row.sender_exp ?? row.exp ?? 0);
      const charm = levelForExp(charmTiers, row.receiver_exp ?? 0);
      const charge = levelForExp(chargeTiers, row.charge_exp ?? 0);
      identity.wealthLevel = wealth.level;
      identity.wealthBadgeUrl = wealth.badge;
      identity.charmLevel = charm.level;
      identity.charmBadgeUrl = charm.badge;
      identity.chargeLevel = charge.level;
    }
  } catch { /* levels not installed yet: level 0, empty badge */ }

  // mall_packs worn frame / bubble / profile card.
  try {
    const now = new Date().toISOString();
    for (const part of chunks(ids)) {
      const placeholders = part.map(() => "?").join(",");
      const rows = await db.prepare(
        "SELECT user_id, ware_type, image_url, svg_url FROM mall_packs " +
        "WHERE user_id IN (" + placeholders + ") AND ware_type IN (4, 5, 28) AND is_used = 1 " +
        "AND (expires_at IS NULL OR expires_at > ?) " +
        "ORDER BY COALESCE(worn_at, created_at) ASC, created_at ASC"
      ).bind(...part, now).all<{
        user_id: string; ware_type: number; image_url: string | null; svg_url: string | null;
      }>();
      // Ascending wear order: the last worn of a type wins if data ever
      // holds more than one (wearing normally unsets the previous one).
      for (const row of rows.results ?? []) {
        const identity = identities.get(row.user_id);
        if (!identity) continue;
        const url = row.image_url || row.svg_url || "";
        if (row.ware_type === WARE_FRAME) identity.frameUrl = url;
        else if (row.ware_type === WARE_BUBBLE) identity.bubbleUrl = url;
        else if (row.ware_type === WARE_PROFILE_FRAME) identity.profileFrameUrl = url;
      }
    }
  } catch { /* mall not installed yet: no worn items */ }

  return identities;
}

export function roomUserIdentity(
  identities: Map<string, RoomUserIdentity>,
  userId: string
): RoomUserIdentity {
  return identities.get(userId) ?? EMPTY_ROOM_USER_IDENTITY;
}

/**
 * Room-level badge from the voice_room_levels catalogue for the room's
 * experienceLevel: the highest catalogue level the room has reached.
 * Empty when the catalogue has no such row (or no badge picture).
 */
export async function loadRoomLevelBadgeUrl(
  db: D1Database,
  experienceLevel: number
): Promise<string> {
  try {
    const row = await db.prepare(
      "SELECT badge_url FROM voice_room_levels WHERE level <= ? ORDER BY level DESC LIMIT 1"
    ).bind(experienceLevel).first<{ badge_url: string | null }>();
    return row?.badge_url ?? "";
  } catch {
    return "";
  }
}
