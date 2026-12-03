# Changelog

## [1.4.3] - 2026-11-26
- Docs only: the market listing is complete in all 12 languages (it had Arabic and English only) and no longer names medals. `FEATURE.md`: the coins kind is the wallet's (not `Kinds/CoinsKind`), the kinds registered today, and a `## للمطورين` section (surfaces, kinds, reporters, the engine's calls, the wallet, requires). No change in what is paid

## [1.4.2] - 2026-11-13
- Tests only: the engine refuses to give on a surface nobody registered (fail-closed), and a surface that excludes coins pays none (RewardsTest).

## [1.4.1] - 2026-11-12
- The coins kind moved to the wallet (it registers it from its own provider): this feature no longer registers it and no longer has the `Kinds` folder. The surfaces that never held coins (admin package, agency positions, country and region) are offered coins now, with a ledger record.

## [1.4.0] - 2026-11-12
- The reward engine moved to the base (`App\Rewards\*`): the registry of kinds (`RewardKinds`), the contracts (`Contracts\RewardKind`, `LocalizedRewardKind`, and the new optional `RevocableKind` and `CostedKind`), `Rewards`, `RewardUsage`, `KeyedOrigin`, `LegacyKind`, and `NullRewardKind` (was `UnservedKind`). The old names in this feature (`Modules\Rewards\Support\Rewards`, `RewardKinds`, `RewardUsage`, `KeyedOrigin`, `LegacyKind`, `UnservedKind`, `Contracts\RewardKind`, `Contracts\LocalizedRewardKind`) are DEPRECATED aliases of the moved classes (`Support\MovedClasses`, made at the first line of the boot, whether the feature is switched on or not), so every feature that still says them works unchanged; they are removed when the last caller has moved. Nothing a caller relies on changed, so this is a minor version
- `CoinsKind` stays here until the wallet registers it; it reads the key of a payment from `App\Rewards\KeyedOrigin`, and it says what a coin prize costs (`CostedKind`: the engine writes it to the ledger)
- The provider no longer binds the classes (the base binds them once); it registers the coins kind, `rewards.used_by` and the store's ware-usage report, and maps the old class names to the base's instances

## [1.3.0] - 2026-11-10
- `Rewards::label()` takes the language of the page (`?string $lang = null`). A kind that can name its items in it implements the new `Contracts\LocalizedRewardKind` (`labelsIn($targets, $lang)`) and is asked for that language; a kind that does not is asked as before, so no other feature's kind has to change. No language is the owner's own answer. `RewardKind::labels()` keeps its signature: a second argument there would stop every kind of every other feature from loading

## [1.2.1] - 2026-11-05
- A reward that is refused because its kind is not offered on the surface, or because no feature serves the kind, is written at the level `error` (it was `warning`, which a client at LOG_LEVEL=error writes to nothing, so the support had no line to explain why a winner was given nothing). The reward is refused exactly as before

## [1.2.0] - 2026-11-04
- A kind says whether a prize of its items lasts some days the admin gives: the picker a kind returns from `selectable()` takes an optional `days` key (absent means true; `false` means the item carries its own duration). `pickers()` answers it for every kind as a bool, so a reward form draws no days field, asks for no days and stores none for a kind that says false
- A kind that says `days => false` is asked and handed no day count by `payable` and `grant`, whatever day count the paying feature's stored row still holds: it is given with its item's own duration, and a negative count is not a refusal for it

## [1.1.0] - 2026-11-04
- A kind whose owner the admin switched off is not offered, not payable and not given: the kinds still registered in the older base ports (the store, the VIP, the badges, the medals) never asked their owner's switch, and Rewards now does
- Every question names the surface it is asked for (`options`, `pickers`, `payable` and `grant` take it first): a kind decides where it is offered, and that now holds when a stored reward is paid, not only in the form's list (coins stay off the admin package, the agency positions and the country/region rewards, whoever wrote the row)
- `grant` takes the name of the payment (`$key`): the coins kind sends it to the wallet, which credits one name once; a wallet that gives no answer is not a payment
- A negative day count is "no duration", not the item's own duration (which for a badge is for ever)

## [1.0.0] - 2026-11-04
- First version: one registry of reward kinds (`RewardKinds`) that any feature registers into, the coins kind (paid through the wallet call, never offered on the admin package, agency positions or country/region rewards), the old base ports listed through a wrapper while their owners move over, `Rewards` (options, payable, grant, label) for the features that pay prizes, and `RewardUsage` ("where is this item used as a reward") answered to the store before it deletes a ware.
