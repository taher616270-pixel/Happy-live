# Unit Target

How hosts, their agencies and the BD are paid for the diamonds hosts receive: by levels, or by units. An add-on of Agencies.

Slug `targets` · server `Modules/Targets` · app `lib/src/features/targets` · needs `agencies@^1.7.96`, `wallet@^1`, and the users and boundaries of the base

## What it does
- The admin chooses one system for the whole app: **levels** or **units**.
- **Levels:** each level is a number of diamonds. A host who reaches it gets his share of the level's value, and his agency and the BD get theirs.
- **Units:** every time a host receives a fixed number of diamonds, the unit pays, again and again.
- The value in dollars is worked out at the coin price. The admin splits it in percentages between the host, the agency, the BD and the app, 100% together.
- The admin chooses how the target is measured: the period, the hours of an achieved day, the weights, and what happens to the diamonds above the last level.
- A switch between the two systems loses no diamonds, and never changes what is already in a wallet.
- The host sees his unit card in the host centre of the app: what he made, and what is left to the next unit.

Without this add-on an agency has hosts and diamonds, but nobody gets a salary.

## Settings
**Open or close it:** panel > App Features > Unit Target, or `php artisan feature:open targets` / `feature:close targets`. Agencies must be open too. While it is closed its route answers 404, its menu rows and its card in the app disappear, and its data stays.

| Panel page | Address | Permission | What you do there |
|---|---|---|---|
| Agencies > Target System | `/admin/agency-target-system` | `agencies.browse-target-settings` | choose levels or units, with a confirmation |
| Agencies > Target Levels | `/admin/agency-target-levels` | the same | the levels and the percentages of each, and the export to PDF or Excel |
| Agencies > Target Units | `/admin/agency-target-units` | the same | the diamonds of one unit and the percentages |
| Agencies > Target Settings | `/admin/agency-target-settings` | the same | the period, the achieved day, the weights, the excess diamonds |

Saving on any of the four pages also needs `agencies.edit-target-settings`, and only an account of the whole platform can open them. `delete-target` is the permission to delete a level.

**What is kept when you save**
- Saving the levels starts a new version of the table. The old version stays, so an old payment can always be explained.
- Saving the unit writes a new version too. Units already completed keep the price they were completed at.
- The coin price must be set before the percentages have a value in dollars.

**The switch** works at once, for all hosts. The running period closes and everyone keeps his share. From levels to units, the diamonds that did not reach a level move to the unit counter. From units to levels, the rest of an unfinished unit moves to the open period. The switch is refused when the new system has no levels or no unit price.

**Diamonds above the last level** go to the app's profit, become coins of the host, or move to the next period.

## Server
**API**

| Route | What it does |
|---|---|
| `GET agencies/unit-target` | the signed-in host's own unit counter |

**Tables:** `unit_target_policies`, `unit_target_counters`, `unit_target_accruals`, `unit_target_payouts`, `unit_target_system_changes`, `unit_target_returned_carries`, `unit_target_diamond_offsets`, `f_targets__switch_hosts`. The levels are in `targets` and `target_generations`, which belong to Agencies. The versions of the unit price and of the levels cannot be edited, the database refuses it.

**Schedules and queues:** the jobs that count gifts and settle a switch need a queue worker that takes the queues `increment-diamond` and `wallet`. `unit-target:prune-accruals` runs every day at 04:20 and removes the old receipts of counted gifts (7 days).

**Commands**

| Command | What it does |
|---|---|
| `unit-target:prune-accruals` | the daily cleaning above. It stops when it cannot read a failed job, so that no gift is paid twice |
| `appgo:backfill-target-app-share` | checks that the percentages of every level make 100%. It only reads |
| `appgo:backfill-target-generation` | gives a version to old levels that have none. `--apply` writes |
| `appgo:targets-usd-amounts` | works out the dollar amounts of old levels that hold percentages only. `--apply` writes |

**Notifications:** None of its own. Units are paid into the host's earnings row of the month in Agencies, and Agencies sends its "target achieved" notification (`agencies.target_achieved`) each time that row grows: one notification for a gift, however many units it completes.

## App
The add-on has one card and no screens of its own.

| Part | File |
|---|---|
| The unit card in the host centre | `view/unit_target_stats_card.dart` |

**Shows inside other screens:** the host centre of Agencies, in the slot `agencyHostTargetCardSlot`. With levels in force the host sees the card of Agencies.
**Places others can fill:** None.
**Pictures and icons:** None.
**Words:** `targets_strings.dart`. The English text is the key; translations come from the server (`Modules/Targets/Resources/i18n/app/ar.json`).

## Change the look
Files under `Modules/Targets` are signed: if you edit one, the server stops loading the add-on. You do not need to edit them.

| You want | Do this |
|---|---|
| Colours | Settings > App colors. The card uses colour roles, so it follows |
| Words, any language | panel > Translations. Your edits survive updates |
| Another look for the card | register your own widget in `agencyHostTargetCardSlot`, from your own app feature folder |

Keep your code in a folder of your own (`lib/src/features/<yours>/`), never inside this add-on's folder: an update replaces it.

## Common problems
| What you see | Why, and what to do |
|---|---|
| The four pages are not in the menu | the add-on or Agencies is closed, or the role has no `agencies.browse-target-settings` |
| A page answers that you are not allowed | the account belongs to a country or a region, not to the whole platform |
| The switch to units is refused | save a unit price on Target Units first |
| The switch to levels is refused | add the levels on Target Levels first |
| The percentages cannot be saved | they must make exactly 100% |
| The level pays $0.00 | raise its diamonds or the host's percentage, or check the coin price |
| Hosts get no units after gifts | no queue worker takes `increment-diamond`, or levels are the system in force |

## For developers
Ask through `Modules\Targets\Ports\UnitTargets`, or by name through `FeatureCalls`. Without the add-on the answers are: levels in force, nothing counted.

| `FeatureCalls` name | What it answers |
|---|---|
| `unit_targets.is_unit`, `unit_targets.current` | the system in force: `unit` or `tiered` (levels) |
| `unit_targets.returned_carry`, `unit_targets.paid_as_units` | (userId, agencyId, start, end): the diamonds the levels must add or leave out |
| `unit_targets.host_stats` | (User): the numbers of the unit card, or `null` when levels are in force |
| `unit_targets.accrue_gift` | (User, coins, sentAt): counts a gift for the host who received it, after its transaction |

A new kind of gift counts for hosts with one line:

```php
app(\Modules\Targets\Ports\UnitTargets::class)->accrueGift($receiver, $coins, $sentAt);
```

It sends no events.

## Install, update, remove
- Install: `php artisan feature:install targets` shows the plan, `--apply` installs it closed, then `feature:open targets`. Install Agencies first.
- Update: replace the module and the app folder, then `php artisan feature:upgrade targets` (shows the plan) and again with `--apply`.
- Remove: `php artisan feature:remove targets --apply`. The system goes back to levels, and the tables and the rows stay. Let the queues `increment-diamond` and `wallet` finish first.
- App: run `python3 tools/apply_features.py` after adding or removing the app folder, then build a new version.
