# Spending confirmation — inventory (#108)

Every action that takes the user's coins goes through one gate,
`SpendGuard` (`lib/src/features/wallet/spend/`):

- **Before the request:** `SpendGuard.confirm(...)` shows the price, the
  **live** balance (read from `POST config/keys-values` with
  `enable-special=1` → `user_coins`) and the balance after purchase, then
  Confirm / Cancel. If the balance does not cover the price, the same dialog
  shows how much is missing and a **Recharge** button (→ `Routes.coinsPage`)
  instead of Confirm, and the request is never sent.
- **After a refused request:** `SpendGuard.reportFailure(price:, message:)`
  re-reads the balance. If it no longer covers the confirmed price (spent
  elsewhere between the confirm and the charge) the user gets the same
  shortfall dialog; any other refusal is shown as the server worded it.
  It does not match message text or HTTP codes: the backend answers "not
  enough coins" with 407, 422 or 400 depending on the endpoint, translates
  the message, and also uses 407 for unrelated refusals ("Not available now").
- Prices are never written in the app. A catalog price is passed in; a price
  the server charges from a `configs` row is read by key in the same
  `keys-values` round trip as the balance (falling back to the copy the app
  already holds, e.g. `my-data.family_price`). A genuine 0 reads "Free"; an
  unknown price is shown as "—" with "The price is confirmed by the server"
  — never as free.

## Inventory

Backend references are `backend/` on `main`. "Status" is the error the server
returns when the balance is short.

| # | Screen / action | Endpoint | Price before purchase (source) | Status on short balance | UX before #108 | Now |
|---|---|---|---|---|---|---|
| 1 | Family → New family → Create (`ManagerFamilyPage`) | `POST families/create` | config `family_price` — read live via `config/keys-values` (also in `my-data.family_price`) | 407 "Insufficient balance, please go to recharge!" | Button label "Create (N Coins)"; no confirm; refusal = toast | confirm (price from `family_price`, falling back to `my-data.family_price`; that copy's 0 means "no row" and reads as unknown, not Free) + shortfall on refusal |
| 2 | Mall → Purchase (bubbles, frames, entrance cars, profile frames) (`_MallTabBarView`) | `POST mall/buy` | `mall/wares?type=` → `price` | 407 | Generic "you will buy X price N" dialog, no balance; refusal = toast | confirm + shortfall |
| 3 | Mall → Special ID tab → Purchase | `POST buy-special-id` | `mall/wares?type=25` → `price` | 407 | same generic dialog | confirm + shortfall |
| 4 | Mall → Send (buy as a present) (`SendBottomSheet`, isMall) | `POST mall/send` | `mall/wares` → `price` | 407 | **No confirm at all** — one tap on a user spent coins | confirm + shortfall |
| 5 | VIP → Become VIP (`VipBottomBar`) | `POST vips/buyVip` | `vips/list` → `price`, `expire` | 400 "You not have enough coins" | Badge dialog with Buy, no price/balance; refusal = toast | confirm (price + days) + shortfall |
| 6 | Profile (grid look) → CP → expand the set | `POST buy-sets` | `cp-profile` → `wares.price` | 422 `insufficient_di` | **No confirm**; refusal = toast | confirm + shortfall |
| 7 | CP store → relation → friend → Give (`AllFriendsView`) | `POST make-cp-request` | `cp-relations` → `price`; free while `user_count` > 0 (a held credit) | 422 "You do not have enough coins, please recharge!" | **No confirm**; refusal = toast | confirm on **every** Give + shortfall. The credit count is only a snapshot from when the sheet opened; once a Give spends the last credit the server charges coins, so the count never decides whether to ask. When credits were listed the dialog adds "a relation card is used first if you still hold one" |
| 8 | Gift sheet → Send (normal) (`GiftBottomBar`) | `POST gifts/send` | `gifts` → `price` × count × recipients | 422 | Price on the gift + balance in the sheet; short → toast "No enough coins go recharge" | short → shortfall dialog with Recharge (no per-send confirm, see below) |
| 9 | Gift sheet → Lucky gift | `POST gifts/v2/send-lucky-gift-combo` | `gifts` → `price` | 422 | same toast | short → shortfall dialog |

Not coin spends (checked, no confirm): `vips/send-to-user` (hands over a VIP
already owned), bag sends (`bag/send`, gifts from the bag), store backgrounds
(`change: app`), games (`all-games1/*`, spent inside the provider's web
view), diamond → coin exchange and the dollar wallet (conversions/transfers
with their own confirm).

Backend endpoints that spend coins but are **not called by this app**:
`group-chat/send` (`group_chat`), `upload-special-id`
(`upload_special_id_price`), `vips/buy-vip-percentage`.

## Deliberate scope decision — gifts

Gifts (#12, #13, and the moment/reel gift sheets) keep sending on tap: they
are combo micro-spends, the price is on every gift and the balance is on the
sheet, and a modal per tap would break combos. What changed is the short
balance case, which now opens the same shortfall dialog with Recharge
instead of a toast. A server refusal of a gift is still a toast: the gift
failure state does not carry the priced request today.

## Backend gaps (for a backend card)

1. ~~`config/keys-values` reads any `configs` row~~ — **closed** by backend
   #276 (`ef6d1549`): the endpoint now answers only `PUBLIC_CONFIG_KEYS`
   (`special_bar_coin`, `family_price`) and still returns `user_coins` with
   `enable-special`. Any new config-priced spend must add its key there.
2. **Inconsistent "not enough coins" contract**: 407 / 422 / 400 by endpoint,
   different wording (`insufficient_di` is translated as "quiz points" in
   `en.json`), and a gift refused mid-request returns an empty message.
   A single shape (`code: insufficient_balance`, `required`, `available`)
   would let the app show the exact shortfall without a second read.
3. `vips/buy-vip-percentage` debits with an unguarded `decrement('di')`
   (balance can go negative) — not used by the app, but live.
