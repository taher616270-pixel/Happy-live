# Profile: what it reads from other features

The profile imports no component. It holds three folders that used to be features of their own: `personal_data/` (birthday and country),
`uid/` (the public number) and `social/` (follow, friends, visitors, block). It calls them directly; the places other features read
(`social.*`, `country.picker`, `user.flag`, `user.country`, `add_info.fields`,
the base's public-id place) are filled by the profile under `feature: 'profile'`.

Everything another feature owns is read through a
place (`Places`), as plain values (Map / String / num). The feature that owns the thing fills the place from
its own module and turns its own type into the Map. Nobody fills a place: that line, picture or button is not drawn.
The readers are in `profile_reads.dart`.

| Place | Filler | Data keys | Values |
|---|---|---|---|
| `profile.tiers` | levels | `read`: `Map<String, Object?>? Function(UserExtras)` | `senderPlate`, `receiverPlate` (picture URLs) |
| `profile.name_look` | whoever dresses names: bag (`nameColor`), vip (`emblem`, `grade`); values merge, each key from the first filler that has it | `read`: `Map? Function(UserExtras)` | `emblem` (URL), `nameColor` (`#RRGGBB` or ''), `grade` (int) |
| `profile.avatar_overlay` | bag (frames) | `read`: `Map? Function(UserExtras)` | `url`, `type` ('' = still image, else the animation kind) |
| `profile.id_look` | special ID | `read`: `Map? Function(UserExtras)`; `line`: `Widget? Function(Map<String, Object?>)` | read: `color` (`#RRGGBB`), `animation`; line args: `value`, `color`, `animation`, `animate`, `lineStyle`, `plainColor`, `surface` |
| `profile.avatar_mark` | cp (partner face) | `builder`: `Widget? Function(BuildContext, Map<String, Object?>)` (map: `id`, `name`, `image`), `extraWidth`: num | one entry per mark, ordered by `order` |
| `user.capability` | whoever limits uploads (vip) | `key`: String, `allows`: `bool Function(UserExtras)` | key `image.upload_animated` |
| `chats.open`, `chats.presence` | chats | see `chats_opener.dart`, `chat_user_presence.dart` | |

## Friend requests (the one place a request lives)

`social/friend_requests/` holds the page (requests to me, requests I sent) and `FriendRequestsService`. A friendship is its own relation (request and acceptance), never two follows: accepting writes no follow and unfriending removes no follow. The chat's old message requests are gone: a conversation with a stranger shows an add-friend button that calls `social.friendship`.

| Place | Data keys | Ops (`call`, all take `userId` except `open`) |
|---|---|---|
| `social.friendship` | `relation`: `ValueListenable<Map> Function(String userId)` with `{state: none/friends/sent/received/self, requestId: int?}`; `unseen`: `ValueListenable<int> Function()` (requests to me not seen yet) | `send`, `accept`, `decline`, `cancel` answer `{ok, error}`; `refresh`; `open` (`context`) opens the requests page |

Push types `friend-request` (opens the page) and `friend-request-accepted` (opens the friends list).

## Assets and licences
- `assets/images/profile_default_cover.jpg` is the cover of a person with no cover photo, until the server sends its own link (`profile_default_cover` in `/config/settings`, set by the admin; the app keeps this picture for the first start and for a server that sends none). Source: Pexels 29516360 (illuminated city bridge at night), photographer Hao Liang, [Pexels License](https://www.pexels.com/license/) (free for commercial use, no attribution required). Cropped to 1080x760, lightly graded, one small road sign blurred.
