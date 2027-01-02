# Families

A user buys a family with coins, others ask to join it, and what its members receive in gifts raises its level and its place in the ranking.

Slug `families` · server `Modules/Family` · app `lib/src/features/family` · needs `wallet` · works better with `gift`, `milestones`, `levels`

## What it does
- A user creates a family for the price you set. A user has one family.
- Others ask to join. The owner or an admin of the family accepts or refuses.
- Three roles: **owner**, **admin**, **member**. Only the owner changes roles. An admin removes members; the owner removes anyone but himself.
- The gifts the members receive raise the level of the family. The level decides how many members and admins it holds, and the picture behind its card.
- A ranking for today, the week (Sunday to Saturday) and the month. A family's total is shown to its own members only.
- A user reports a family that is not his, with a reason.
- The owner can edit the family or delete it. He cannot leave it.

## Settings
**Open or close it:** panel > App Features > Families, or `php artisan feature:open families` / `feature:close families`. While it is closed its routes answer 403 and its pages disappear from the app. The families stay.

| Panel page | Address | Permission | What you do there |
|---|---|---|---|
| Families > Families | `families` | `browse-families` (`create-`, `edit-`, `delete-`, `show-`) | every family, its members, its admins |
| Families > Family Levels | `family_levels` | `browse-families-level` (and the four others) | name, picture, background, experience, number of members and admins |
| Families > Family Users | `family-users` | `browse-users-family` | who is in which family, and taking him out |
| Families > Family Reports | `family-reports` | `families.browse-reports` | what users reported. Read only |
| Families > Family Settings | `families-settings` | `browse-families` | the price of a new family |

| Setting | What it is |
|---|---|
| `family_price` | the coins a new family costs. **Empty or 0 closes the creating of families; it never makes it free** |

**After you install it:** set the price, then add the levels. With no levels a family cannot grow.

## Server
**API** (under `api/`, for a signed-in user)

| Route | What it does |
|---|---|
| `GET families/all`, `GET families/show/{id}` | the families, and one of them |
| `POST families/create`, `POST families/edit/{id}`, `GET families/delete/{id}` | the owner's family |
| `POST families/join`, `POST families/exitFamily` | asking to join, and leaving |
| `POST families/req_list`, `POST families/take_action` | the requests, and accepting or refusing one |
| `POST families/getMembersList`, `change_user_type`, `remove_user` | the members, their roles, and taking one out |
| `POST families/ranking` | the ranking of today, the week or the month |
| `POST families/report` | reports a family (10 a minute) |

**Tables:** `families`, `family_user` (who is in it, and the requests), `family_levels`, `family_ranks` (a line for each family and day), `f_families__reports`. `users.family_id` repeats the family of a user.
**Queues:** `heavyProcessing` (the gifts added to a family) and `notification_heavy` (the message of a new level). A worker must listen to both.
**Schedules:** none. **Command:** `php artisan family:letter-avatar-backfill` draws a picture for a family that has none.
**Notifications:** `families.created`, `families.join_request`, `families.request_accepted`, `families.request_refused`, `families.made_admin`, `families.member_removed`, `families.deleted` (when the owner deletes it in the app, to every member but the owner; a delete from the panel sends none), `families.level_up`. Edit their words in panel > Notification templates.

## App
| Screen | Route | File (under `presentation/`) |
|---|---|---|
| Ranking and the list of families | `/family_rank_screen` | `family_rank/view/family_rank_page.dart` |
| A family | `/family_screen` (its id as a text) | `family_screen/view/family_screen.dart` |
| Before creating, creating, editing | `/create_family_intro`, `/create_family_screen` | `create_family/`, `manger_family/view/manger_family_page.dart` |
| Requests, members | `/family_requests`, `/family_members` | `family_request/view/family_requests_page.dart`, `family_member/view/family_member_page.dart` |
| Deleting it | `/deleteScreen` | `family_screen/view/components/delete_family.dart` |

**Shows inside other screens:** the row "Family" of the profile menu (order 6), the family card in a profile (`userProfileSections`, order 29) and in the small profile (`identityCards`), and the place `family.ranking`: opens the ranking, and gives the first three of today for a card.
**Places others can fill:** none. It draws `vip.badge` and `levels.badge` when those features are there.
**Pictures and icons:** `assets/icons/`, `assets/images/`. The icon of the profile menu is changed from the panel as `families.menu.icon` (192 px, webp or png, 64 KB at most).
**Words:** `family_strings.dart`. The English text is the key; translations come from the server.

## Change the look
Files under `Modules/Family` are signed: if you edit one, the server stops loading the feature. You do not need to edit them.

| You want | Do this |
|---|---|
| Colours | Settings > App colors |
| The picture behind the family card | Families > Family Levels, "background" of each level |
| The picture of a level | Families > Family Levels |
| The icon in the profile menu | Settings > App icons, `families.menu.icon` |
| Words, any language | panel > Translations. Your edits survive updates |
| A page of your own | a `FeatureModule` in your own folder that answers the same route with an `order` lower than 370 in its `feature.yaml`. The first module that answers a route wins |

Keep your code in a folder of your own (`lib/src/features/<yours>/`), never inside this feature's folder: an update replaces it.

## Common problems
| What you see | Why, and what to do |
|---|---|
| "Not available now" when creating a family | the price is not set: Families > Family Settings |
| "already have one" | the user owns a family, or is in one |
| "family is full members" | the level of the family holds no more. It grows with gifts, or raise the number in Family Levels |
| The owner cannot leave | he deletes the family instead |
| Gifts do not raise the family | no worker runs the queue, the gift feature is closed, or the member who received is not accepted yet |
| A family never gets a new level | there are no levels above it: Families > Family Levels |
| "You do not have permission to take action" | only the owner and the admins answer requests, and an admin removes members only |
| A name or an introduction is refused | it has a word of the Word Filter list |
| The number of a family is missing from the ranking | it is shown to its own members only |

## For developers
| Call through `FeatureCalls` | What it answers |
|---|---|
| `family.card` (`$userId`) | `id`, `name`, `image`, `owner_id`, `members`, `level` of the user's family, or `null` |
| `family.owners` | the users who own a family |
| `family.gifts_received` | a gift was received: adds it to the receiver's family |

```php
$family = \App\Support\FeatureCalls::call('family.card', null, $user->id); // null: no family, or not installed
```

- It asks other features through `milestones.grant` and `milestones.revoke` (the "family-owner" milestone), `gifts.family_supporters`, `vip.card` and `levels.card`. A feature that is not there leaves its part empty.
- The charge goes through the wallet, in the same transaction as the new family.
- Read the tables if you need to, never write them: the places are counted under a lock.

**Events:** it sends none. It cleans its rows when a user is deleted for good.

## Install, update, remove
- Install: take a database backup, then `php artisan feature:install families` shows the plan, and `--apply --backup-done` installs it closed. Then `feature:open families`. Set the price and the levels after that.
- Update: replace the module and the app folder, then `php artisan feature:upgrade families` (shows the plan) and again with `--apply`.
- Remove: let the queues finish first, then `php artisan feature:remove families --apply`. The pages and the routes go; the tables and the families stay.
- App: run `python3 tools/apply_features.py` after adding or removing the app folder, then build a new version.
