# games_utd: API inventory

## Calls of the first studio
The provider calls the server; the app does not call these routes. They are declared once in `Routes/leader-cc-game.php` and answer on two paths, under `/api` and on the bare path. They have no rate limit. The gate is `verify.game.signature`: the app key over the request fields. For `get-user-info` and `change-balance` the user token must also belong to `uid` (else 10003).

| Method and path | Fields (signed in this order, then the app key) | Answer |
|---|---|---|
| POST `leader-cc-game/get-user-info` | gameId, uid, token, session reference, sign | `errorCode` 0 and `data` (uid, nickname, avatar, coin, vipLevel, water); 4005 a missing field or the provider is not active; 10003 the token and uid differ, or the user is unknown |
| POST `leader-cc-game/change-balance` | orderId, gameId, roundId, uid, coin, type (1 bet, 2 win), rewardType, token, winId, session reference, sign | 0 with `data.coins`; an order already processed answers 0 with the current balance and moves nothing; 4005 a bad type or a missing field; 4004 the balance does not cover the bet, or the games are closed |
| POST `leader-cc-game/make-up-orders` | orderId, gameId, roundId, uid, coin, rewardType, winId, session reference, sign | the same, once for each order. With no bet behind it, or above the alert limit, the admins are told |
| ANY `leader-cc-game/{any}` (bare path only) | none | 4005 `unknown path`, never a success |

The wire name of the session reference is in `Support/ProviderFields.php`. A wrong signature answers 10004. A call that fails inside the server answers `500` with the text `Server error`; the cause goes to the log only.

Tests: `LeaderCcProviderApiTest`, `LeaderCcOrderIdempotencyTest`, `LeaderCcCallbackThrottleTest`, `LeaderCcFailureAnswerTest`, `LeaderCcGameRouteContractTest`.

## Calls of the second studio
Declared in the same file and answering on the same two paths. The gate is `VerifyWaveToken`: the bearer token this server made at launch says which player, and the source check (`WaveSourceGuard`: the studio's addresses, a signature of the body, or both) says the call is the studio's. With no source check set every call is refused.

| Method and path | Answer |
|---|---|
| GET `wave/game/userInfo` | `{success, message, data{id, balance, name, profilePicture}}`; 401 no header; 233 the token is not valid any more (ended, replaced, logged out, banned user, studio closed); 403 the source check refused the call, or none is set; 404 the user is not found |
| POST `wave/game/submitFlow` `{betAmount, type}` (1 bet, 2 win) | the same data; 422 refused (bad body, short balance, a win with no bet); 429 too many calls of one user; a held win answers 200 with the current balance. The provider sends no transaction id, so an equal win with no new bet behind it is held for an admin |

Tests: `Tests/Feature/Wave/`.

## App API
Under `/api`, with `auth:sanctum`, `checkLatestToken` and `generalBan`. A route closed with the switch answers 403.

| Method and path | Closed with the `games` switch | Parameters | Answer the app reads |
|---|---|---|---|
| GET `all-games1/v2/catalogue` | yes | none | `data.full[]` (id, custom_id, name, image, url, high, screen_mode, mini_url, type) |
| POST `all-games1/update-game` | yes | `game_id` | `success`, `message`, `data` (200 or 404) |
| GET `users/play` | yes | `page` | `data[]` of users (`id`, `profile.image`), `paginates.meta.current_page` and `last_page` |
| GET `users/stop-play` | no | none | `message` |
| GET `games-utd/studios` | yes | none | `data.studios[]` (number, title, launch, game_ids) |
| POST `games-utd/studios/launch` | yes | `game_id`, `embed` (`full` or `half`) | `data.url`, `data.embed`, `data.expires_at` |
| GET `games-utd/studios/held` | yes | none | `data.total`, `data.count`, `data.wins[]` (coins, at, reason: `limit` or `review`) |

Tests: `GamesAppApiTest`, `WaveStudiosTest`, `WaveHeldScreenTest`.

## Panel routes
Under `/admin`, with the `admin` middleware.

| Method and path | Screen |
|---|---|
| GET `all-games`, `/create`, `/{id}`, `/{id}/edit`; POST `all-games`; PUT, PATCH and DELETE `all-games/{id}`; POST `all-games/import-json` | the games catalogue |
| GET and POST `games-access-settings` | the visibility rules |
| GET and POST `game-settings` | the games settings |
| GET `coin-game-users-reports`, and the `coin-game-users/*` reads it uses | the player reports |
| GET `unmatched-game-wins` | wins with no matching bet |
| GET `game-studio-held`; POST `game-studio-held/release`, `/decline` (`id`, `note`), `/lift` | the held wins and the full hold |
| POST `game-provider-setting`, POST `game-studio-setting` | the two studio cards of Third Party Settings |
| POST `users/{id}/toggle-can-play` | the can-play switch of a user |

`GET /coin-game-archive-report` (outside `/admin`, with the `admin` middleware) is the archive report.
